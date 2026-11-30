#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
source bin/download-data-common.sh

download_atomically data/email/disposable-domains.txt \
    'https://raw.githubusercontent.com/disposable/disposable-email-domains/master/domains.txt' \
    validate_domain_list
