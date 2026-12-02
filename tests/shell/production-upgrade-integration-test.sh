#!/usr/bin/env bash
set -euo pipefail

# Invoked only after the disposable Docker or rootless Podman backup/restore test.
project="${1:?Specify the disposable Compose project}"
fixture="${2:?Specify its synthetic environment file}"
tag="${3:?Specify its local image tag}"
engine="${4:-docker}"
case "$engine" in
    docker)
        [[ "$project" =~ ^runalyze-startup-ci-[0-9]+-[a-z0-9]+$ && "$project" == "$tag" ]]
        image_prefix=runalyze-
        ;;
    podman)
        [[ "$project" =~ ^runalyze-podman-ci-[0-9]+-[a-z0-9]+$ && "$tag" == prod ]]
        [[ "$(id -u)" != 0 && "$(podman info --format '{{.Host.Security.Rootless}}')" == true ]]
        image_prefix=localhost/runalyze-ci-
        ;;
    *) exit 2 ;;
esac
export UPGRADE_TEST_IMAGE_PREFIX="$image_prefix"
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
temporary="$(mktemp -d)"
old="$temporary/old"
new="$temporary/new"
broken="$temporary/broken"
backup_root="$temporary/backups"
mkdir -p "$old" "$new" "$broken" "$temporary/bin" "$temporary/build"
mkdir -m 700 "$backup_root"
export UPGRADE_REAL_ENGINE
UPGRADE_REAL_ENGINE="$(command -v "$engine")"
export UPGRADE_TEST_TAG="$tag" UPGRADE_TEST_ROOT="$temporary"
export RUNALYZE_CONTAINER_ENGINE="$engine"
recovery="$project-recovery-upgrade"
compose=("$UPGRADE_REAL_ENGINE" compose --project-name "$project" --env-file "$fixture" -f "$root/docker-compose.prod.yaml" --profile garmin)
recovery_compose=("$UPGRADE_REAL_ENGINE" compose --project-name "$recovery" --env-file "$fixture" -f "$root/docker-compose.prod.yaml" --profile garmin)

cleanup() {
    local status=$?
    if [[ "$status" != 0 ]]; then
        "${compose[@]}" ps -a >&2 || true
        "${compose[@]}" logs --no-color volume-init database-check app >&2 || true
        "${recovery_compose[@]}" logs --no-color volume-init database-check app db redis >&2 || true
    fi
    "${recovery_compose[@]}" down --volumes --remove-orphans >&2 || true
    for key in app-data app-var backup-var poster-var garmin-var database-data redis-data; do
        "$UPGRADE_REAL_ENGINE" volume rm "${recovery}_$key" >/dev/null 2>&1 || true
    done
    # The source project is still owned by the outer disposable test.
    for target in app worker worker-poster worker-garmin; do
        "$UPGRADE_REAL_ENGINE" image rm "${image_prefix}$target:$tag-upgrade" "${image_prefix}$target:$tag-broken" >/dev/null 2>&1 || true
    done
    rm -rf "$temporary"
}
trap cleanup EXIT

# Create distinct derived image identities without rebuilding application
# dependencies. The fixture migrations exist only in these test images.
cat > "$temporary/build/Version20990101000000.php" <<'PHP'
<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20990101000000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE upgrade_ci_fixture (id INT NOT NULL PRIMARY KEY, value VARCHAR(32) NOT NULL)');
        $this->addSql("INSERT INTO upgrade_ci_fixture (id, value) VALUES (1, 'migrated')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE upgrade_ci_fixture');
    }
}
PHP
cat > "$temporary/build/Version20990101000001.php" <<'PHP'
<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20990101000001 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE upgrade_ci_partial (id INT NOT NULL PRIMARY KEY)');
        $this->addSql('INSERT INTO upgrade_ci_nonexistent_table (id) VALUES (1)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE upgrade_ci_partial');
    }
}
PHP

build_options=(--network none --pull=false)
if [[ "$engine" == podman ]]; then
    # OCI image configuration cannot represent Docker HEALTHCHECK metadata.
    build_options+=(--format docker)
fi

for target in app worker worker-poster worker-garmin; do
    printf 'FROM %s%s:%s\nLABEL org.runalyze.test.release=upgrade\nCOPY Version20990101000000.php /var/www/html/migrations/\n' "$image_prefix" "$target" "$tag" > "$temporary/build/Dockerfile"
    "$UPGRADE_REAL_ENGINE" build "${build_options[@]}" -t "${image_prefix}$target:$tag-upgrade" "$temporary/build"
    printf 'FROM %s%s:%s-upgrade\nLABEL org.runalyze.test.release=broken\nCOPY Version20990101000001.php /var/www/html/migrations/\n' "$image_prefix" "$target" "$tag" > "$temporary/build/Dockerfile"
    "$UPGRADE_REAL_ENGINE" build "${build_options[@]}" -t "${image_prefix}$target:$tag-broken" "$temporary/build"
    # Fail before deployment if deriving the fixtures discarded health metadata.
    if [[ "$target" != app ]]; then
        for suffix in '' -upgrade -broken; do
            reference="${image_prefix}$target:$tag$suffix"
            "$UPGRADE_REAL_ENGINE" image inspect "$reference" | python3 -c '
import json
import sys

image = json.load(sys.stdin)[0]
config = image.get("Config") or {}
# Docker exposes Config.Healthcheck; Podman can expose HealthCheck at image level.
health = config.get("Healthcheck") or config.get("HealthCheck") or image.get("HealthCheck") or image.get("Healthcheck")
expected = ["CMD", "php", "/usr/local/bin/runalyze-worker-healthcheck.php"]
if not isinstance(health, dict) or health.get("Test") != expected:
    print("Image keys:", sorted(image), file=sys.stderr)
    print("Config keys:", sorted(config), file=sys.stderr)
    print("Healthcheck metadata:", json.dumps(health), file=sys.stderr)
    raise SystemExit("Missing or changed worker healthcheck: " + sys.argv[1])
' "$reference"
        done
        echo "Worker healthcheck preserved in all releases for $target."
    fi
done

grep -vE '^PROD_(APP|BACKUP|POSTER|GARMIN)_IMAGE=' "$fixture" > "$temporary/private.env"
for release in old new broken; do
    directory="$temporary/$release"
    cp "$root/docker/release/"{compose,backup,restore,deploy}.sh "$directory/"
    cp "$root/docker-compose.prod.yaml" "$directory/"
    python3 - "$directory" "$release" "$tag" <<'PY'
import json
import os
import subprocess
import sys
from pathlib import Path

directory = Path(sys.argv[1])
release, tag = sys.argv[2:]
digit, suffix = {"old": ("a", ""), "new": ("b", "-upgrade"), "broken": ("c", "-broken")}[release]
targets = {"app": "APP", "worker": "BACKUP", "worker-poster": "POSTER", "worker-garmin": "GARMIN"}
images = {}
lines = []
for target, variable in targets.items():
    ref = f"ghcr.io/example/runalyze-{target}@sha256:{digit * 64}"
    local = f"{os.environ['UPGRADE_TEST_IMAGE_PREFIX']}{target}:{tag}{suffix}"
    identity = subprocess.check_output([os.environ["UPGRADE_REAL_ENGINE"], "image", "inspect", "--format", "{{.Id}}", local], text=True).strip()
    images[target] = {"reference": ref, "image_id": "sha256:" + identity.removeprefix("sha256:")}
    lines.append(f"PROD_{variable}_IMAGE={ref}\n")
(directory / "images.json").write_text(json.dumps({"schema_version": 1, "platform": "linux/amd64", "repository": "example/Runalyze", "commit": digit * 40, "images": images}))
(directory / "release.env").write_text("".join(lines))
PY
    (cd "$directory"; sha256sum compose.sh backup.sh restore.sh deploy.sh docker-compose.prod.yaml images.json release.env > SHA256SUMS)
done

# Translate only synthetic registry lookups and interpolation references.
# The actual Compose commands, cold backup, migration, restore, containers
# and health checks all execute against the selected real container engine.
cat > "$temporary/bin/$engine" <<'SH'
#!/usr/bin/env bash
set -euo pipefail
translate() {
    local reference="$1" suffix digit target
    if [[ "$reference" =~ ^ghcr\.io/example/runalyze-(app|worker|worker-poster|worker-garmin)@sha256:([abc])[abc]{63}$ ]]; then
        target="${BASH_REMATCH[1]}"
        digit="${BASH_REMATCH[2]}"
        case "$digit" in a) suffix=;; b) suffix=-upgrade;; c) suffix=-broken;; esac
        printf '%s%s:%s%s\n' "$UPGRADE_TEST_IMAGE_PREFIX" "$target" "$UPGRADE_TEST_TAG" "$suffix"
    else
        printf '%s\n' "$reference"
    fi
}
args=("$@")
if [[ "${1:-}" == pull ]]; then
    local_ref="$(translate "${args[-1]}")"
    [[ "$local_ref" != "${args[-1]}" ]]
    exec "$UPGRADE_REAL_ENGINE" image inspect "$local_ref"
fi
if [[ "${1:-}" == image && "${2:-}" == inspect ]]; then
    args[-1]="$(translate "${args[-1]}")"
fi
if [[ "${1:-}" == compose ]]; then
    for ((i=1; i<${#args[@]}; i++)); do
        if [[ "${args[$i]}" == --env-file && "${args[$((i+1))]}" == */release.env ]]; then
            source_file="${args[$((i+1))]}"
            translated="$UPGRADE_TEST_ROOT/$(basename "$(dirname "$source_file")").env"
            while IFS='=' read -r variable reference; do
                printf '%s=%s\n' "$variable" "$(translate "$reference")"
            done < "$source_file" > "$translated"
            args[$((i+1))]="$translated"
        fi
    done
fi
exec "$UPGRADE_REAL_ENGINE" "${args[@]}"
SH
chmod 700 "$temporary/bin/$engine"
export PATH="$temporary/bin:$PATH"

# The previous backup/restore test left the source project stopped.
"${compose[@]}" up -d --no-build --pull never --wait --wait-timeout 180 app worker-backup worker-poster worker-garmin
db_id="$("${compose[@]}" ps -q db)"
redis_id="$("${compose[@]}" ps -q redis)"
query() {
    "${compose[@]}" exec -T db bash -euc 'MYSQL_PWD="$MARIADB_PASSWORD" mariadb --batch --skip-column-names --user="$MARIADB_USER" --database="$MARIADB_DATABASE" --execute="$1"' _ "$1"
}
[[ "$(query "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='upgrade_ci_fixture'")" == 0 ]]
"${compose[@]}" exec -T redis redis-cli SET runalyze:upgrade-fixture preserved | grep -Fx OK

bash "$new/deploy.sh" "$old" "$temporary/private.env" "$project" "$backup_root" --confirm-upgrade
[[ "$(query 'SELECT value FROM upgrade_ci_fixture WHERE id=1')" == migrated ]]
[[ "$(query "SELECT COUNT(*) FROM runalyze_migration_versions WHERE version LIKE '%Version20990101000000'")" == 1 ]]
[[ "$(query "SELECT COUNT(*) FROM runalyze_account WHERE username='smoke_user'")" == 1 ]]
"${compose[@]}" exec -T redis redis-cli GET runalyze:upgrade-fixture | grep -Fx preserved
[[ "$("${compose[@]}" ps -q db)" == "$db_id" && "$("${compose[@]}" ps -q redis)" == "$redis_id" ]]
for service in app worker-backup worker-poster worker-garmin; do
    target="$service"
    [[ "$service" != worker-backup ]] || target=worker
    id="$("${compose[@]}" ps -q "$service")"
    actual="$("$engine" inspect --format '{{.Image}}' "$id")"
    expected="$("$engine" image inspect --format '{{.Id}}' "${image_prefix}$target:$tag-upgrade")"
    [[ "${actual#sha256:}" == "${expected#sha256:}" ]]
done
echo 'Actual production upgrade and Doctrine fixture migration passed.'

if bash "$broken/deploy.sh" "$new" "$temporary/private.env" "$project" "$backup_root" --confirm-upgrade; then
    echo 'Expected fixture migration failure.' >&2
    exit 1
fi
for service in app worker-backup worker-poster worker-garmin; do
    [[ -z "$("${compose[@]}" ps -q "$service")" ]]
done
journal="$(grep -l '^failed_stage=migrating$' "$backup_root/"*.log)"
backup="$(sed -n 's/^backup=//p' "$journal")"
[[ -d "$backup" ]]
[[ "$(query "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='upgrade_ci_partial'")" == 1 ]]
bash "$new/restore.sh" "$temporary/private.env" "$backup" "$recovery" --confirm-new-volumes
# Start recovered services with the successful candidate release, not the
# original pre-upgrade images or the failed migration images.
recovered=(bash "$new/compose.sh" "$temporary/private.env" --project-name "$recovery" --profile garmin)
"${recovered[@]}" up -d --no-build --pull never --wait --wait-timeout 180 app worker-backup worker-poster worker-garmin
"${recovered[@]}" exec -T db bash -euc '
    export MYSQL_PWD="$MARIADB_PASSWORD"
    mariadb --batch --skip-column-names --user="$MARIADB_USER" --database="$MARIADB_DATABASE" --execute="SELECT value FROM upgrade_ci_fixture WHERE id=1"
' | grep -Fx migrated
"${recovered[@]}" exec -T db bash -euc '
    export MYSQL_PWD="$MARIADB_PASSWORD"
    mariadb --batch --skip-column-names --user="$MARIADB_USER" --database="$MARIADB_DATABASE" --execute="$1"
' _ "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='upgrade_ci_partial'" | grep -Fx 0
"${recovered[@]}" exec -T redis redis-cli GET runalyze:upgrade-fixture | grep -Fx preserved
endpoint="$("${recovered[@]}" port app 80)"
[[ "$endpoint" =~ ^127\.0\.0\.1:[0-9]+$ ]]
curl --noproxy '*' -fsS --max-time 20 -H 'Host: runalyze.example.invalid' "http://$endpoint/en/login" > "$temporary/login"
grep -Fq 'name="_csrf_token"' "$temporary/login"
echo 'Actual failed migration, fail-closed startup and isolated recovery passed.'
