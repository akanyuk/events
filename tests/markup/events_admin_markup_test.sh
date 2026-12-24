#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TPL="$ROOT/src/templates/events/admin/admin.tpl"
MOD="$ROOT/src/modules/events.php"

# Column headers must be in the agreed order
HEADERS="$(sed -n '/<thead>/,/<\/thead>/p' "$TPL" | grep -o '<th>[^<]*</th>' | sed 's/<[^>]*>//g' | paste -sd ',' -)"
if [ "$HEADERS" != "Title,From,To,Alias,Group,Managers" ]; then
    echo "not ok - column headers order: $HEADERS"
    exit 1
fi

# Managers is not sortable, but stays searchable
grep -Eq "\{ 'orderable': false \}[[:space:]]*// Managers" "$TPL" || { echo 'not ok - Managers must be non-sortable'; exit 1; }
if grep -Eq "'searchable': false.*// Managers" "$TPL"; then
    echo 'not ok - Managers must stay searchable'
    exit 1
fi

# Default sort stays From desc (index 1 after reordering)
grep -q "config.order = \[\[1,'desc'\]\];" "$TPL" || { echo 'not ok - default order is not From desc'; exit 1; }

# Alias group column and manager links
grep -q 'alias_group' "$TPL" || { echo 'not ok - alias_group column missing'; exit 1; }
grep -q 'admin/users?filter=' "$TPL" || { echo 'not ok - manager user link missing'; exit 1; }
grep -q "checkPermissions('users', 'admin')" "$TPL" || { echo 'not ok - manager links permission check missing'; exit 1; }

# Data loading
grep -q 'e.alias_group' "$MOD" || { echo 'not ok - alias_group not selected in getRecords'; exit 1; }
grep -q 'function getManagersForEvents' "$MOD" || { echo 'not ok - batch managers loader missing'; exit 1; }
grep -q 'events_managers AS em' "$MOD" || { echo 'not ok - managers query missing'; exit 1; }
grep -q "'INNER JOIN' => 'users AS u'" "$MOD" || { echo 'not ok - users join missing'; exit 1; }

php -l "$TPL" >/dev/null
php -l "$MOD" >/dev/null
echo 'ok - events admin group and managers columns present'
