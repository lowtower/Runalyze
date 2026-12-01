#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

# Check that the committed development defaults cannot satisfy production
# interpolation. Remove any inherited production credentials for this test.
unset PROD_APP_SECRET PROD_DATABASE_PASSWORD PROD_DB_ROOT_PASSWORD PROD_PUBLIC_URL PROD_TRUSTED_PROXIES
if docker compose --env-file .env -f docker-compose.prod.yaml config --quiet >"$tmp/error" 2>&1; then
    echo 'Production Compose accepted missing credentials.' >&2
    exit 1
fi
grep -Fq 'PROD_APP_SECRET' "$tmp/error" || grep -Fq 'PROD_DATABASE_PASSWORD' "$tmp/error" || grep -Fq 'PROD_DB_ROOT_PASSWORD' "$tmp/error" || grep -Fq 'PROD_PUBLIC_URL' "$tmp/error"

cat > "$tmp/prod.env" <<'EOF'
PROD_APP_SECRET=fixture-secret-not-for-real-use-0123456789
PROD_DATABASE_PASSWORD=fixture-database-password
PROD_DB_ROOT_PASSWORD=fixture-database-root-password
PROD_PUBLIC_URL=https://runalyze.example.invalid
EOF

compose=(docker compose --env-file "$tmp/prod.env" -f docker-compose.prod.yaml)
"${compose[@]}" config --quiet
"${compose[@]}" --profile garmin config --format json > "$tmp/config.json"

python3 - "$tmp/config.json" <<'PY'
import json
import sys

with open(sys.argv[1]) as file:
    config = json.load(file)

services = config["services"]
targets = {"app": "app", "worker-backup": "worker", "worker-poster": "worker-poster", "worker-garmin": "worker-garmin"}
assert set(services) == set(targets) | {"db", "redis", "volume-init", "database-check"}
for name, target in targets.items():
    service = services[name]
    environment = service["environment"]
    assert service["depends_on"]["volume-init"]["condition"] == "service_completed_successfully"
    assert service["depends_on"]["database-check"]["condition"] == "service_completed_successfully"
    assert service["build"]["target"] == target
    assert service["build"]["args"]["APP_ENV"] == "prod"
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
assert initializer["build"]["target"] == "app"
assert initializer["environment"] == {"APP_ENV": "prod", "REFRESH_PACKAGED_DATA": "false"}
assert {v["target"] for v in initializer["volumes"]} == {"/mnt/runalyze-volumes/" + name for name in ("data", "app-var", "backup-var", "poster-var", "garmin-var")}
assert all(v["type"] == "volume" and v["volume"]["nocopy"] for v in initializer["volumes"])
database_check = services["database-check"]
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

echo 'Standalone production Compose configuration checks passed.'
