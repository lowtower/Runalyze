#!/usr/bin/env bash
# Builds ttbincnv, which converts the *.ttbin files of TomTom watches to TCX, from a fixed revision of its source.
# Needs git, gcc and the headers of libc, libcurl, libprotobuf-c and libusb. The libusb library itself is not used.
set -euo pipefail

if [[ $# != 1 ]]; then
    echo "Usage: $0 OUTPUT_FILE" >&2
    exit 2
fi

repository=https://github.com/ryanbinns/ttwatch.git
revision=f449ce60818454415a4a667b39654f0e5446a6b3

notice="$(dirname "$(realpath "$0")")/LICENSE-ttwatch.txt"
output="$(realpath "$1")"
source="$(mktemp -d)"
trap 'rm -rf "$source"' EXIT

git init --quiet "$source"
git -C "$source" fetch --quiet --depth 1 "$repository" "$revision"
git -C "$source" checkout --quiet FETCH_HEAD
cmp "$notice" "$source/LICENSE.txt"

cd "$source/src"
# The program reads uploaded files, so the usual protections against memory errors are enabled.
gcc -O2 -w -D_FORTIFY_SOURCE=3 -fstack-protector-strong -fPIE -pie -Wl,-z,relro,-z,now \
    -DTT_LITTLE_ENDIAN -I../include -I. -Iprotobuf -I/usr/include/libusb-1.0 \
    ttbincnv.c ttbin.c log.c export*.c protobuf.c cycling_cadence.c protobuf/activity_tracking.pb-c.c \
    -lcurl -lprotobuf-c -lm -o ttbincnv
install -m 755 ttbincnv "$output"
