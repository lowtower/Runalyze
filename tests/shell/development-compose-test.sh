#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

unset COMPOSE_PROFILES
docker compose -f docker-compose.yml config --format json > "$tmp/default.json"
docker compose -f docker-compose.yml --profile '*' config --format json > "$tmp/all.json"

python3 - "$tmp/default.json" "$tmp/all.json" <<'PY'
import json
import re
import sys
from pathlib import Path

default, services = (json.loads(Path(path).read_text())["services"] for path in sys.argv[1:])

assert set(default) == {"app", "worker", "db", "db-test", "mailpit"}
assert set(services) - set(default) == {"frontend", "phpmyadmin"}
assert {name for name, service in services.items() if service.get("build")} == {"app"}

app = services["app"]
assert app["build"]["target"] == "full"
assert app["environment"]["APP_ENV"] == "dev"
assert app["image"] == "localhost/runalyze-full:dev"
assert app["environment"]["ENTRYPOINT_ROLE"] == "app"
assert app["entrypoint"] == ["bash", "/var/www/html/deploy/docker/runalyze-entrypoint.sh"]
assert app["command"] == ["apache2-foreground"]

worker = services["worker"]
assert worker["image"] == app["image"]
assert worker["environment"]["ENTRYPOINT_ROLE"] == "worker"
assert worker["entrypoint"] == app["entrypoint"]
assert worker["depends_on"]["app"]["condition"] == "service_healthy"
assert worker["command"][:5] == ["php", "bin/console", "messenger:consume", "backup", "poster"]
assert app["pull_policy"] == worker["pull_policy"] == "never"

for name, service in services.items():
    assert all(port["host_ip"] == "127.0.0.1" for port in service.get("ports", [])), name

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
PY

echo 'Development Compose checks passed.'
