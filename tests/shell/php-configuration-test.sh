#!/usr/bin/env bash
set -euo pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"

PHP_INI_SCAN_DIR='' php -c "$project_dir/deploy/docker/php/runalyze.ini" -r '
    $expected = [
        "display_errors" => "1",
        "display_startup_errors" => "1",
        "log_errors" => "1",
        "memory_limit" => "4G",
        "upload_max_filesize" => "64M",
        "post_max_size" => "64M",
        "opcache.validate_timestamps" => "1",
    ];

    foreach ($expected as $setting => $value) {
        if (get_cfg_var($setting) !== $value) {
            fwrite(STDERR, "Unexpected $setting\n");
            exit(1);
        }
    }
'

echo 'PHP configuration tests passed.'
