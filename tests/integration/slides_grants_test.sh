#!/usr/bin/env bash
set -eu
if ! php -r 'exit(extension_loaded("pdo_sqlite") ? 0 : 1);'; then
    echo 'skip - slides grant test requires pdo_sqlite'
    exit 77
fi
php "$(dirname "$0")/slides_grants.php"
