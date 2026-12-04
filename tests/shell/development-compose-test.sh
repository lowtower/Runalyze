#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

export APP_ENV=dev
unset COMPOSE_PROFILES
docker compose config --format json > "$tmp/default.json"
docker compose --profile garmin config --format json > "$tmp/garmin.json"

python3 - "$tmp/default.json" "$tmp/garmin.json" <<'PY'
import json
import re
import sys

for path, garmin_enabled in zip(sys.argv[1:], (False, True)):
    with open(path) as file:
        services = json.load(file)["services"]

    assert ("worker-garmin" in services) == garmin_enabled
    assert {name for name, service in services.items() if service.get("build")} == {"app"}
    frontend = services["frontend"]
    assert frontend["working_dir"] == "/var/www/html"
    assert re.fullmatch(r"docker\.io/library/node:\d+\.\d+\.\d+@sha256:[0-9a-f]{64}", frontend["image"])
    assert frontend["command"] == [
        "bash", "-lc",
        "set -e && npm ci --no-audit --no-fund && npm run build && echo 'Build complete'",
    ]
    mounts = {mount["target"]: mount for mount in frontend["volumes"]}
    assert mounts["/var/www/html"]["type"] == "bind"
    assert mounts["/var/www/html/node_modules"]["type"] == "volume"
    assert mounts["/var/www/html/node_modules"]["source"] == "node-modules"

    app = services["app"]
    assert app["build"]["target"] == "full"
    assert app["build"]["args"]["APP_ENV"] == "dev"
    assert app["image"] == "localhost/runalyze43-full:dev"
    assert app["environment"]["ENTRYPOINT_ROLE"] == "app"

    queues = ["backup", "poster"] + (["garmin"] if garmin_enabled else [])
    for queue in queues:
        worker = services["worker-" + queue]
        assert worker["image"] == app["image"], queue
        assert worker["pull_policy"] == "never", queue
        assert worker["environment"]["ENTRYPOINT_ROLE"] == "worker", queue
        assert worker["command"][:4] == ["php", "bin/console", "messenger:consume", queue]
    assert app["pull_policy"] == "never"
    assert services["worker-poster"]["environment"]["PYTHON3_PATH"] == "/opt/venv/bin/python3"
PY

echo 'Development Compose shared image configuration checks passed.'
