#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
temporary="$(mktemp -d)"
trap 'rm -rf -- "$temporary"' EXIT
export DEPLOY_TEST_ROOT="$temporary"
export RUNALYZE_CONTAINER_ENGINE=docker
mkdir -p "$temporary/bin" "$temporary/old" "$temporary/new"
mkdir -m 700 "$temporary/backups"
export PATH="$temporary/bin:$PATH"
touch "$temporary/private.env"
# Exercise the real backup helper's lock validation before any engine call.
mkdir -m 700 "$temporary/other"
(
    exec 9<"$temporary/backups"
    flock -n 9
    if RUNALYZE_MAINTENANCE_LOCK_FD=9 bash "$root/docker/release/backup.sh" "$temporary/private.env" runalyze-test "$temporary/other" > "$temporary/output" 2> "$temporary/error"; then
        exit 1
    fi
    grep -F 'Inherited maintenance lock points to another directory' "$temporary/error"
    # The helper must pass lock validation and reach its Compose wrapper.
    mkdir "$temporary/lock-fixture"
    printf '#!/usr/bin/env bash\necho LOCK_VALIDATED >&2\nexit 42\n' > "$temporary/lock-fixture/compose.sh"
    status=0
    RUNALYZE_MAINTENANCE_LOCK_FD=9 RUNALYZE_BACKUP_RELEASE="$temporary/lock-fixture" bash "$root/docker/release/backup.sh" "$temporary/private.env" runalyze-test "$temporary/backups" > "$temporary/output" 2> "$temporary/error" || status=$?
    [[ "$status" == 42 ]]
    grep -Fx LOCK_VALIDATED "$temporary/error"
)

cp "$root/docker/release/deploy.sh" "$temporary/new/"
for release in old new; do
    cp "$root/docker-compose.prod.yaml" "$temporary/$release/"
    python3 - "$temporary/$release" "$release" <<'PY'
import json
import sys
from pathlib import Path
root = Path(sys.argv[1])
digit = "a" if sys.argv[2] == "old" else "b"
targets = {"app": "APP", "worker": "BACKUP", "worker-poster": "POSTER", "worker-garmin": "GARMIN"}
images = {}
lines = []
for target, variable in targets.items():
    ref = f"ghcr.io/example/runalyze-{target}@sha256:{digit * 64}"
    images[target] = {"reference": ref, "image_id": "sha256:" + digit * 64}
    lines.append(f"PROD_{variable}_IMAGE={ref}\n")
(root / "images.json").write_text(json.dumps({"schema_version": 1, "platform": "linux/amd64", "repository": "example/Runalyze", "commit": digit * 40, "images": images}))
(root / "release.env").write_text("".join(lines))
PY
    cat > "$temporary/$release/compose.sh" <<'SH'
#!/usr/bin/env bash
set -euo pipefail
shift 5
echo "compose $*" >> "$DEPLOY_TEST_ROOT/calls"
case "$1" in
    config)
        if [[ "$*" == *json* ]]; then
            echo '{"services":{"db":{"image":"mariadb:12.3"},"redis":{"image":"redis:6.2-alpine"}}}'
        fi
        ;;
    ps)
        case "${*: -1}" in
            app) printf '1%.0s' {1..64};;
            worker-backup) printf '2%.0s' {1..64};;
            worker-poster) printf '3%.0s' {1..64};;
            worker-garmin) exit 0;;
            db) printf '4%.0s' {1..64};;
            redis) printf '5%.0s' {1..64};;
            volume-init) printf '6%.0s' {1..64};;
            database-check) printf '7%.0s' {1..64};;
        esac
        echo
        ;;
    run)
        if [[ "$*" == *' migrate' && "${FAIL_STAGE:-}" == migration ]]; then exit 23; fi
        ;;
    up)
        if [[ "$*" == *'--wait-timeout'* && "${FAIL_STAGE:-}" == startup ]]; then exit 24; fi
        ;;
esac
SH
done
cat > "$temporary/new/backup.sh" <<'SH'
#!/usr/bin/env bash
set -euo pipefail
echo backup >> "$DEPLOY_TEST_ROOT/calls"
[[ "${RUNALYZE_MAINTENANCE_LOCK_FD:-}" == 9 ]]
[[ /proc/$$/fd/9 -ef "$3" ]]
[[ "$RUNALYZE_BACKUP_RELEASE" == "$DEPLOY_TEST_ROOT/old" ]]
flock -n 9
[[ "${FAIL_STAGE:-}" != backup ]] || exit 22
mkdir "$3/completed"
echo data > "$3/completed/fixture"
(cd "$3/completed"; sha256sum fixture > SHA256SUMS)
echo "$3/completed"
SH
cat > "$temporary/bin/docker" <<'SH'
#!/usr/bin/env bash
set -euo pipefail
echo "engine $*" >> "$DEPLOY_TEST_ROOT/calls"
last="${*: -1}"
case "$1" in
    pull) [[ "${FAIL_STAGE:-}" != pull ]];;
    image)
        case "$last" in
            *@sha256:*) echo "${last##*@}";;
            mariadb:12.3) printf 'sha256:'; printf 'c%.0s' {1..64}; echo;;
            redis:6.2-alpine) printf 'sha256:'; printf 'd%.0s' {1..64}; echo;;
            *) exit 2;;
        esac
        ;;
    inspect)
        case "$3" in
            '{{.State.Status}} {{.State.ExitCode}}')
                if [[ "${FAIL_STAGE:-}" == shutdown && "$last" == 2* ]]; then echo 'exited 137'; else echo 'exited 0'; fi;;
            '{{.State.Status}}')
                [[ "$last" == 6* || "$last" == 7* ]]
                echo exited
                ;;
            '{{.State.Running}}') echo true;;
            '{{.State.Health.Status}}')
                if [[ "${FAIL_STAGE:-}" == readiness && "$last" == 2* ]]; then
                    echo unhealthy
                elif [[ "${FAIL_STAGE:-}" == delayed-readiness && "$last" == 2* && ! -e "$DEPLOY_TEST_ROOT/worker-ready" ]]; then
                    touch "$DEPLOY_TEST_ROOT/worker-ready"
                    echo starting
                else
                    echo healthy
                fi;;
            '{{.Config.Image}}')
                if [[ "$last" == 4* ]]; then echo mariadb:12.3; else echo redis:6.2-alpine; fi;;
            '{{.Image}}')
                case "$last" in
                    4*) digit=c;;
                    5*) digit=d;;
                    *) digit=a;;
                esac
                printf 'sha256:'; printf '%s' "$(printf '%*s' 64 '' | tr ' ' "$digit")"; echo;;
            *) exit 2;;
        esac
        ;;
    wait)
        [[ "$last" == 6* || "$last" == 7* ]]
        if [[ "$last" == 7* && "${FAIL_STAGE:-}" == dependency-gate ]]; then
            echo 37
        else
            echo 0
        fi
        ;;
    *) exit 2;;
esac
SH
chmod +x "$temporary/bin/docker"
deploy=(bash "$temporary/new/deploy.sh" "$temporary/old" "$temporary/private.env" runalyze-test "$temporary/backups" --confirm-upgrade)

run_case() {
    local failure="$1"
    rm -rf "$temporary/backups/completed"
    : > "$temporary/calls"
    rm -f "$temporary/worker-ready"
    if FAIL_STAGE="$failure" "${deploy[@]}" > "$temporary/output" 2> "$temporary/error"; then
        [[ "$failure" == success || "$failure" == delayed-readiness ]] || { cat "$temporary/error"; exit 1; }
    else
        [[ "$failure" != success && "$failure" != delayed-readiness ]] || { cat "$temporary/error"; exit 1; }
    fi
    case "$failure" in
        pull)
            if grep -q '^compose stop' "$temporary/calls"; then
                echo 'Unexpected operation in deployment test.' >&2
                exit 1
            fi
            if grep -qx backup "$temporary/calls"; then
                echo 'Unexpected operation in deployment test.' >&2
                exit 1
            fi
            ;;
        shutdown)
            grep -F 'Unclean shutdown for worker-backup: exited 137' "$temporary/error"
            if grep -q '^compose stop .* db redis' "$temporary/calls"; then
                echo 'Unexpected operation in deployment test.' >&2
                exit 1
            fi
            if grep -qx backup "$temporary/calls"; then
                echo 'Unexpected operation in deployment test.' >&2
                exit 1
            fi
            if grep -q ' migrate$' "$temporary/calls"; then
                echo 'Unexpected operation in deployment test.' >&2
                exit 1
            fi
            ;;
        backup)
            grep -qx backup "$temporary/calls"
            if grep -q '^compose start' "$temporary/calls"; then
                echo 'Unexpected operation in deployment test.' >&2
                exit 1
            fi
            if grep -q ' migrate$' "$temporary/calls"; then
                echo 'Unexpected operation in deployment test.' >&2
                exit 1
            fi
            ;;
        migration)
            grep -q ' migrate$' "$temporary/calls"
            if grep -q '^compose up ' "$temporary/calls"; then
                echo 'Unexpected operation in deployment test.' >&2
                exit 1
            fi
            ;;
        dependency-gate)
            grep -F 'Dependency gate database-check did not exit successfully (state exited, exit 37).' "$temporary/error"
            grep -qx 'compose logs --no-color --tail 100 database-check' "$temporary/calls"
            grep -qx 'compose stop -t 10 database-check' "$temporary/calls"
            if grep -q '^compose up .*--wait-timeout' "$temporary/calls"; then
                echo 'Deployment started the application after a failed dependency gate.' >&2
                exit 1
            fi
            ;;
        startup)
            grep -q ' migrate$' "$temporary/calls"
            grep -q '^compose up .*--wait-timeout' "$temporary/calls"
            tail -1 "$temporary/calls" | grep -q '^compose stop'
            ;;
        readiness)
            grep -F 'Application service not healthy: worker-backup.' "$temporary/error"
            grep -q ' migrate$' "$temporary/calls"
            grep -q '^compose up .*--wait-timeout' "$temporary/calls"
            tail -1 "$temporary/calls" | grep -q '^compose stop'
            if grep -q 'Deployment complete' "$temporary/output"; then exit 1; fi
            ;;
        success|delayed-readiness)
            if [[ "$failure" == delayed-readiness ]]; then
                [[ -f "$temporary/worker-ready" ]]
                [[ "$(grep -c "^engine inspect --format {{.State.Health.Status}} 222" "$temporary/calls")" == 2 ]]
            fi
            grep -q 'Deployment complete' "$temporary/output"
            grep -Eq '^engine wait 6{64}$' "$temporary/calls"
            grep -Eq '^engine wait 7{64}$' "$temporary/calls"
            grep -q '^compose up .*--no-deps.*--wait-timeout' "$temporary/calls"
            grep -q '^compose exec ' "$temporary/calls"
            if grep -q '^compose down' "$temporary/calls"; then
                echo 'Unexpected operation in deployment test.' >&2
                exit 1
            fi
            ;;
    esac
}
for failure in pull shutdown backup migration dependency-gate startup readiness delayed-readiness success; do
    run_case "$failure"
done
(
    flock -n 9
    if "${deploy[@]}" > "$temporary/output" 2> "$temporary/error"; then exit 1; fi
    grep -F 'holds the backup directory lock' "$temporary/error"
) 9<"$temporary/backups"
echo 'Production deployment orchestration and failure gates passed.'
