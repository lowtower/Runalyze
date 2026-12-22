#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

file=docker/self-hosting/docker-compose.yaml
images=(RUNALYZE_APP_IMAGE=app:fixture RUNALYZE_BACKUP_IMAGE=worker:fixture RUNALYZE_POSTER_IMAGE=poster:fixture)

if env -u RUNALYZE_APP_IMAGE docker compose --env-file /dev/null -f "$file" config > /dev/null 2> "$tmp/error"; then
    echo 'Expected the template to require release images.' >&2
    exit 1
fi
grep -Fq 'Use the Compose file of a release' "$tmp/error"

env "${images[@]}" docker compose --env-file /dev/null -f "$file" config --format json > "$tmp/config.json"
docker compose --env-file .env.compose.prod.example -f docker-compose.prod.yaml config --no-interpolate --format json > "$tmp/production.json"

python3 - "$tmp/config.json" "$tmp/production.json" "$file" <<'PY'
import json
import re
import sys
from pathlib import Path

config, production = (json.loads(Path(path).read_text()) for path in sys.argv[1:3])
source = Path(sys.argv[3]).read_text()
services = config["services"]
providers = {
    "OPENWEATHERMAP_API_KEY", "METEOSTAT_API_KEY", "THUNDERFOREST_API_KEY", "MAPBOX_API_KEY",
    "NOKIA_HERE_APPID", "NOKIA_HERE_TOKEN", "GEONAMES_USERNAME", "OSM_OVERPASS_URL",
}

assert set(services) == {
    "secrets", "volumes", "database-setup", "app", "worker-backup", "worker-poster", "db", "redis",
}

# Only the images of the release are filled in later. Users never set variables.
assert set(re.findall(r"(?<!\$)\$\{(\w+)", source)) == {
    "RUNALYZE_APP_IMAGE", "RUNALYZE_BACKUP_IMAGE", "RUNALYZE_POSTER_IMAGE",
}

for name in ("db", "redis"):
    assert services[name]["image"] == production["services"][name]["image"], name
    assert services[name]["command"] == production["services"][name]["command"], name

for name, service in services.items():
    environment = service.get("environment", {})
    assert not ({"build", "env_file"} & set(service)), name
    assert all(volume["type"] == "volume" for volume in service["volumes"]), name
    assert (providers & set(environment)) == (providers if name == "app" else set()), name
    assert not any(environment.get(provider) for provider in providers), name
    assert not {"APP_SECRET", "DATABASE_PASSWORD", "MARIADB_PASSWORD", "MARIADB_ROOT_PASSWORD"} & set(environment), name
    if name != "app":
        assert "ports" not in service, name

assert [(port["host_ip"], port["published"]) for port in services["app"]["ports"]] == [("127.0.0.1", "8080")]
assert services["app"]["environment"]["MAIL_LOCALDOMAIN"] == "http://localhost:8080"
assert services["app"]["environment"]["USER_CAN_REGISTER"] == "false"

for name in ("app", "worker-backup", "worker-poster"):
    assert services[name]["depends_on"]["database-setup"]["condition"] == "service_completed_successfully", name
assert services["db"]["depends_on"]["secrets"]["condition"] == "service_completed_successfully"

for name in ("database-setup", "app", "worker-backup", "worker-poster", "db"):
    secrets = [volume for volume in services[name]["volumes"] if volume["source"] == "secrets"]
    assert len(secrets) == 1 and secrets[0]["read_only"], name
assert not any(volume["source"] == "secrets" for volume in services["redis"]["volumes"])

for name in ("secrets", "volumes", "database-setup", "worker-backup", "worker-poster"):
    assert services[name]["read_only"] and services[name]["cap_drop"] == ["ALL"], name
PY

echo 'Self-hosting Compose configuration checks passed.'
