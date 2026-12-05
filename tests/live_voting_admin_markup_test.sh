#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TPL="$ROOT/src/templates/live_voting/admin/admin.tpl"
grep -q 'data-role="set-current"' "$TPL" || { echo 'not ok - star markup missing'; exit 1; }
grep -q 'currentWorkID' "$TPL" || { echo 'not ok - current state missing'; exit 1; }
grep -q 'CURRENT' "$TPL" || { echo 'not ok - CURRENT caption missing'; exit 1; }
grep -q 'clearCurrent' "$TPL" || { echo 'not ok - clear action missing'; exit 1; }
grep -q 'title="Current"' "$TPL" || { echo 'not ok - star title missing'; exit 1; }
grep -q 'live-voting-work-inner' "$TPL" || { echo 'not ok - tile inner wrapper missing'; exit 1; }
grep -q 'live-voting-current-label' "$TPL" || { echo 'not ok - CURRENT overlay missing'; exit 1; }
grep -A8 '\.live-voting-current-label {' "$TPL" | grep -q 'position: absolute' || { echo 'not ok - CURRENT overlay not absolute'; exit 1; }
php -l "$TPL" >/dev/null
echo 'ok - admin current controls present'
