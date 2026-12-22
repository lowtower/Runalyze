#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

# Check that the committed development defaults cannot satisfy production
# interpolation. Remove any inherited production credentials for this test.
while IFS='=' read -r name value; do
    if [[ "$name" =~ ^PROD_[A-Z0-9_]+$ ]]; then
        unset "$name"
    fi
done < .env.compose.prod.example
if docker compose --env-file .env -f docker-compose.prod.yaml config --quiet >"$tmp/error" 2>&1; then
    echo 'Production Compose accepted missing credentials.' >&2
    exit 1
fi
# Compose may report a missing image reference before a missing credential.
# Verify the failure reason and test each required variable independently below.
if ! grep -Eq 'PROD_(APP_SECRET|DATABASE_PASSWORD|DB_ROOT_PASSWORD|PUBLIC_URL|APP_IMAGE|BACKUP_IMAGE|POSTER_IMAGE|GARMIN_IMAGE)' "$tmp/error"; then
    cat "$tmp/error" >&2
    echo 'Unexpected failure when validating missing production settings.' >&2
    exit 1
fi

cat > "$tmp/prod.env" <<'EOF'
PROD_APP_SECRET=fixture-secret-not-for-real-use-0123456789
PROD_DATABASE_PASSWORD=fixture-database-password
PROD_DB_ROOT_PASSWORD=fixture-database-root-password
PROD_PUBLIC_URL=https://runalyze.example.invalid
PROD_APP_IMAGE=ghcr.io/example/runalyze-app@sha256:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa
PROD_BACKUP_IMAGE=ghcr.io/example/runalyze-worker@sha256:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb
PROD_POSTER_IMAGE=ghcr.io/example/runalyze-worker-poster@sha256:cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc
PROD_GARMIN_IMAGE=ghcr.io/example/runalyze-worker-garmin@sha256:dddddddddddddddddddddddddddddddddddddddddddddddddddddddddddddddd
EOF

compose=(docker compose --env-file "$tmp/prod.env" -f docker-compose.prod.yaml)
"${compose[@]}" config --quiet
"${compose[@]}" --profile garmin config --format json > "$tmp/config.json"

python3 - "$tmp/config.json" <<'PY'
import json
import re
import sys

with open(sys.argv[1]) as file:
    config = json.load(file)

services = config["services"]
assert all("build" not in service for service in services.values())
expected_images = {
    name: f"ghcr.io/example/runalyze-{target}@sha256:{digit * 64}"
    for name, target, digit in [("app", "app", "a"), ("worker-backup", "worker", "b"),
                               ("worker-poster", "worker-poster", "c"), ("worker-garmin", "worker-garmin", "d")]
}
targets = {"app": "app", "worker-backup": "worker", "worker-poster": "worker-poster", "worker-garmin": "worker-garmin"}
assert set(services) == set(targets) | {"db", "redis", "volume-init", "database-check"}
for name, target in targets.items():
    service = services[name]
    environment = service["environment"]
    assert service["depends_on"]["volume-init"]["condition"] == "service_completed_successfully"
    assert service["depends_on"]["database-check"]["condition"] == "service_completed_successfully"
    assert service["image"] == expected_images[name]
    assert "build" not in service
    assert environment["APP_ENV"] == "prod"
    assert environment["APP_DEBUG"] == "0"
    assert environment["SYMFONY_TRUSTED_PROXIES"] == ""
    assert environment["MAIL_LOCALDOMAIN"] == "https://runalyze.example.invalid"
    assert environment["UPDATE_DISABLED"] == "yes"
    assert environment["USER_CAN_REGISTER"] == "false"
    assert environment["DATABASE_PASSWORD"] == services["db"]["environment"]["MARIADB_PASSWORD"]
    assert "MARIADB_ROOT_PASSWORD" not in environment
    assert all(v["type"] == "volume" and v["volume"]["nocopy"] for v in service["volumes"])
    assert {v["target"] for v in service["volumes"]} == {"/var/www/html/data", "/var/www/html/var"}
    assert "no-new-privileges:true" in service["security_opt"]
    if name != "app":
        assert service["read_only"] is True
        assert service["cap_drop"] == ["ALL"]
        assert service["tmpfs"] == ["/tmp:rw,nosuid,nodev,mode=1777"]
        assert service["user"] == "www-data"
        assert not service.get("ports")
initializer = services["volume-init"]
assert initializer["network_mode"] == "none"
assert initializer["user"] == "root"
assert initializer["read_only"] is True
assert initializer["cap_drop"] == ["ALL"]
assert set(initializer["cap_add"]) == {"CHOWN", "DAC_OVERRIDE", "FOWNER", "SETUID", "SETGID"}
assert "no-new-privileges:true" in initializer["security_opt"]
assert initializer["restart"] == "no"
assert initializer["image"] == services["app"]["image"]
assert initializer["environment"] == {"APP_ENV": "prod", "REFRESH_PACKAGED_DATA": "false"}
assert {v["target"] for v in initializer["volumes"]} == {"/mnt/runalyze-volumes/" + name for name in ("data", "app-var", "backup-var", "poster-var", "garmin-var")}
assert all(v["type"] == "volume" and v["volume"]["nocopy"] for v in initializer["volumes"])
database_check = services["database-check"]
assert database_check["image"] == services["app"]["image"]
assert database_check["user"] == "www-data"
assert database_check["read_only"] is True
assert database_check["cap_drop"] == ["ALL"]
assert "no-new-privileges:true" in database_check["security_opt"]
assert database_check["restart"] == "no"
assert all(v["type"] == "volume" and v["volume"]["nocopy"] for v in database_check["volumes"])
assert {v["target"] for v in database_check["volumes"]} == {"/var/www/html/data", "/var/www/html/var"}
assert set(config["volumes"]) == {"app-data", "app-var", "backup-var", "poster-var", "garmin-var", "database-data", "redis-data"}
assert database_check["command"] == ["bash", "docker/prepare-production-database.sh", "check"]
assert database_check["depends_on"]["volume-init"]["condition"] == "service_completed_successfully"
assert database_check["depends_on"]["db"]["condition"] == "service_healthy"
assert "MARIADB_ROOT_PASSWORD" not in database_check["environment"]
# Web and CLI installation share their lock directory through the app-var volume.
lock_dsn = "flock:///var/www/html/var"
for name in ("app", "database-check"):
    assert services[name]["environment"]["LOCK_DSN"] == lock_dsn, name
    assert any(v["source"] == "app-var" and v["target"] == "/var/www/html/var" for v in services[name]["volumes"]), name
for name, prefix in {"db": "docker.io/library/mariadb:12.3", "redis": "docker.io/library/redis:6.2-alpine"}.items():
    assert re.fullmatch(re.escape(prefix) + r"@sha256:[0-9a-f]{64}", services[name]["image"]), name
assert not services["db"].get("ports")
assert not services["redis"].get("ports")
assert services["app"]["ports"][0]["host_ip"] == "127.0.0.1"
assert services["app"]["healthcheck"]["test"][0] == "CMD-SHELL"
healthcheck = services["app"]["healthcheck"]["test"][1]
assert '${MAIL_LOCALDOMAIN#https://}' in healthcheck
assert '${host%/}' in healthcheck
assert 'Host: ' in healthcheck
assert services["worker-garmin"]["profiles"] == ["garmin"]
PY

# Every credential and application reference is mandatory, including the optional worker.
for variable in PROD_APP_SECRET PROD_DATABASE_PASSWORD PROD_DB_ROOT_PASSWORD PROD_PUBLIC_URL PROD_APP_IMAGE PROD_BACKUP_IMAGE PROD_POSTER_IMAGE PROD_GARMIN_IMAGE; do
    grep -v "^$variable=" "$tmp/prod.env" > "$tmp/missing.env"
    if docker compose --env-file "$tmp/missing.env" -f docker-compose.prod.yaml --profile garmin config --quiet >"$tmp/error" 2>&1; then
        echo "Production Compose accepted missing $variable." >&2
        exit 1
    fi
    if ! grep -Fq "$variable" "$tmp/error"; then
        cat "$tmp/error" >&2
        echo "Unexpected failure when validating missing $variable." >&2
        exit 1
    fi
done

# Local build configuration is explicit and builds each target only once.
sed -E 's#ghcr.io/example/(runalyze-[a-z-]+)@sha256:[a-f0-9]+#localhost/\1:local-prod#' "$tmp/prod.env" > "$tmp/local.env"
docker compose --env-file "$tmp/local.env" -f docker-compose.prod.yaml -f docker-compose.prod.build.yaml --profile garmin config --format json > "$tmp/local.json"
python3 - "$tmp/local.json" <<'PY'
import json
import sys

with open(sys.argv[1]) as file:
    services = json.load(file)["services"]
targets = {"app": "app", "worker-backup": "worker", "worker-poster": "worker-poster", "worker-garmin": "worker-garmin"}
assert {name for name, service in services.items() if "build" in service} == set(targets)
for name, target in targets.items():
    assert services[name]["build"]["target"] == target
    assert services[name]["build"]["args"]["APP_ENV"] == "prod"
    assert services[name]["image"] == f"localhost/runalyze-{target}:local-prod"
assert services["volume-init"]["image"] == services["database-check"]["image"] == services["app"]["image"]
PY

echo 'Standalone production Compose and local build override checks passed.'
