#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TPL="$ROOT/src/templates/live_voting/admin/admin.tpl"
grep -q 'data-role="set-current"' "$TPL" || { echo 'not ok - star markup missing'; exit 1; }
grep -q 'currentWorkID' "$TPL" || { echo 'not ok - current state missing'; exit 1; }
grep -q 'CURRENT' "$TPL" || { echo 'not ok - CURRENT caption missing'; exit 1; }
grep -q 'clearCurrent' "$TPL" || { echo 'not ok - clear action missing'; exit 1; }
php -l "$TPL" >/dev/null
echo 'ok - admin current controls present'
