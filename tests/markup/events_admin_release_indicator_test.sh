#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TPL="$ROOT/src/templates/events/admin/admin.tpl"
MOD="$ROOT/src/modules/events.php"

grep -q 'e.is_release_disabled' "$MOD" || { echo 'not ok - is_release_disabled not selected in getRecords'; exit 1; }
grep -q "is_release_disabled" "$TPL" || { echo 'not ok - release flag not used in template'; exit 1; }
grep -q 'fas fa-lock' "$TPL" || { echo 'not ok - release lock icon missing'; exit 1; }
grep -q 'text-muted' "$TPL" || { echo 'not ok - release lock icon is not muted'; exit 1; }
grep -q 'font-size:' "$TPL" || { echo 'not ok - release lock size not reduced'; exit 1; }
grep -q 'opacity:' "$TPL" || { echo 'not ok - release lock not faded'; exit 1; }
grep -q 'title="Disable the creation of release archives"' "$TPL" || { echo 'not ok - release lock tooltip missing'; exit 1; }
if grep -q 'label label-warning' "$TPL"; then
    echo 'not ok - release badge must not be rendered'
    exit 1
fi
if grep -q 'Release off' "$TPL"; then
    echo 'not ok - release badge text must not be rendered'
    exit 1
fi

php -l "$TPL" >/dev/null
php -l "$MOD" >/dev/null
echo 'ok - events admin release lock indicator present'
