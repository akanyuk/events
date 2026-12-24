#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TPL="$ROOT/src/templates/live_voting/admin/admin.tpl"
grep -q 'data-role="set-current"' "$TPL" || { echo 'not ok - star markup missing'; exit 1; }
grep -q 'currentWorkID' "$TPL" || { echo 'not ok - current state missing'; exit 1; }
grep -q 'clearCurrent' "$TPL" || { echo 'not ok - clear action missing'; exit 1; }
grep -q 'title="Current"' "$TPL" || { echo 'not ok - star title missing'; exit 1; }
grep -q 'live-voting-work-inner' "$TPL" || { echo 'not ok - tile inner wrapper missing'; exit 1; }
grep -q 'box-shadow: inset 0 0 0 2px #ffd166' "$TPL" || { echo 'not ok - gold current tile styling missing'; exit 1; }
if grep -q 'live-voting-current-label' "$TPL"; then
    echo 'not ok - CURRENT overlay must not be rendered'
    exit 1
fi
php -l "$TPL" >/dev/null
echo 'ok - admin current controls present'
