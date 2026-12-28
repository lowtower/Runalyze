#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
source bin/download-data-common.sh

tmp="$(mktemp -d)"
trap 'rm -rf -- "$tmp"' EXIT
status=0

# The SRTM4 tiles read by GeoTiffTest. Their license does not allow redistribution, so never commit them.
for tile in srtm_22_04 srtm_36_02 srtm_38_03 srtm_40_17 srtm_67_19; do
    tif="data/srtm/${tile}.tif"
    [[ -f "$tif" ]] && continue

    if download_atomically "$tmp/${tile}.zip" \
        "https://srtm.csi.cgiar.org/wp-content/uploads/files/srtm_5x5/TIFF/${tile}.zip" \
        validate_zip_archive \
        && unzip -q "$tmp/${tile}.zip" "${tile}.tif" -d "$tmp"; then
        mkdir -p data/srtm
        mv -- "$tmp/${tile}.tif" "$tif"
    else
        status=1
    fi
    rm -f -- "$tmp/${tile}.zip"
done

exit "$status"
