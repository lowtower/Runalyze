#!/usr/bin/env bash
set -euo pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

for environment in dev prod; do
    cp "$project_dir/docker/php/runalyze-$environment.ini" "$tmp/99-runalyze-environment.ini"

    PHP_INI_SCAN_DIR="$tmp" php -c "$project_dir/docker/php/runalyze.ini" -r '
        $development = $argv[1] === "dev";
        $expected = [
            "display_errors" => $development,
            "display_startup_errors" => $development,
            "log_errors" => true,
        ];

        if (!$development) {
            $expected["expose_php"] = false;
        }

        foreach ($expected as $setting => $value) {
            if ((bool) ini_get($setting) !== $value) {
                fwrite(STDERR, "Unexpected $setting for $argv[1]\n");
                exit(1);
            }
        }

        if (ini_get("memory_limit") !== "4G" || ini_get("upload_max_filesize") !== "64M" || ini_get("post_max_size") !== "64M") {
            fwrite(STDERR, "Shared PHP configuration was not loaded\n");
            exit(1);
        }

        if ((bool) get_cfg_var("opcache.validate_timestamps") !== $development) {
            fwrite(STDERR, "Unexpected OPcache timestamp policy for $argv[1]\n");
            exit(1);
        }
    ' "$environment"
done

echo 'PHP environment configuration tests passed.'
