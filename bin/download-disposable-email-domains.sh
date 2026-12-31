#!/bin/sh
exec php "$(dirname "$0")/download-data.php" disposable-domains
