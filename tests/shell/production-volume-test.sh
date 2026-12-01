#!/usr/bin/env bash
set -euo pipefail

image="${1:?Specify the production app image}"
prefix="runalyze-volume-test-$$"
names=(data uploads app-var backup-var poster-var garmin-var)
mounts=()
tmp="$(mktemp -d)"
cleanup() {
    rm -rf "$tmp"
    for name in "${names[@]}"; do
        docker volume rm "$prefix-$name" >/dev/null 2>&1 || true
    done
}
trap cleanup EXIT

for name in "${names[@]}"; do
    docker volume create "$prefix-$name" >/dev/null
    mounts+=(--mount "type=volume,source=$prefix-$name,target=/mnt/runalyze-volumes/$name,volume-nocopy")
done

initialize() {
    docker run --rm --network none "${mounts[@]}" \
        --read-only --cap-drop ALL --cap-add CHOWN --cap-add DAC_OVERRIDE --cap-add FOWNER --cap-add SETUID --cap-add SETGID \
        --security-opt no-new-privileges:true --tmpfs /tmp:rw,nosuid,nodev,mode=1777 \
        -e APP_ENV=prod -e "REFRESH_PACKAGED_DATA=$1" \
        --entrypoint bash "$image" /var/www/html/docker/initialize-production-volumes.sh
}

inspect_volumes() {
    docker run --rm --network none --user www-data "${mounts[@]}" \
        --entrypoint bash "$image" -euc "$1"
}

initialize false
inspect_volumes '
    root=/mnt/runalyze-volumes
    cmp data/timezone.sqlite "$root/data/timezone.sqlite"
    cmp data/email/disposable-domains.txt "$root/data/email/disposable-domains.txt"
    printf "%s\n" session > "$root/data/sessions/fixture"
    printf "%s\n" upload > "$root/uploads/fixture"
    printf "%s\n" custom-snapshot > "$root/data/email/disposable-domains.txt"
    for name in app-var backup-var poster-var garmin-var; do
        printf "%s\n" "$name" > "$root/$name/log/fixture"
    done
'

initialize false
inspect_volumes '
    root=/mnt/runalyze-volumes
    grep -Fxq custom-snapshot "$root/data/email/disposable-domains.txt"
    rm "$root/data/timezone.sqlite"
'
initialize true
inspect_volumes '
    root=/mnt/runalyze-volumes
    cmp data/timezone.sqlite "$root/data/timezone.sqlite"
    cmp data/email/disposable-domains.txt "$root/data/email/disposable-domains.txt"
    grep -Fxq session "$root/data/sessions/fixture"
    grep -Fxq upload "$root/uploads/fixture"
    for name in app-var backup-var poster-var garmin-var; do
        grep -Fxq "$name" "$root/$name/log/fixture"
    done
'

docker run --rm --network none --user www-data \
    --read-only --cap-drop ALL --security-opt no-new-privileges:true --tmpfs /tmp:rw,nosuid,nodev,mode=1777 \
    -e APP_ENV=prod -e APP_DEBUG=0 -e UPDATE_DISABLED=yes -e MAIL_LOCALDOMAIN=https://runalyze.example.invalid \
    -e APP_SECRET=fixture-secret-not-for-real-use-0123456789 \
    -e DATABASE_PASSWORD=fixture-database-password \
    -e ENTRYPOINT_ROLE=worker \
    --mount "type=volume,source=$prefix-data,target=/var/www/html/data,volume-nocopy" \
    --mount "type=volume,source=$prefix-backup-var,target=/var/www/html/var,volume-nocopy" \
    --mount "type=volume,source=$prefix-uploads,target=/var/www/html/public/uploads,volume-nocopy" \
    "$image" true

# Refuse to repair or overwrite an unexpected symbolic link.
inspect_volumes '
    root=/mnt/runalyze-volumes
    rm "$root/data/email/disposable-domains.txt"
    ln -s "$root/uploads/fixture" "$root/data/email/disposable-domains.txt"
'
if initialize true > "$tmp/error" 2>&1; then
    rm -f "$tmp/error"
    echo 'Expected initialization to reject a symlink.' >&2
    exit 1
fi
grep -Fq 'Unexpected symlink' "$tmp/error"
rm -f "$tmp/error"
inspect_volumes 'grep -Fxq upload /mnt/runalyze-volumes/uploads/fixture'

echo 'Production named volume initialization tests passed.'
