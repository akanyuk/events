#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
ADMIN="$ROOT/src/templates/works/admin/admin.tpl"
LIST="$ROOT/src/templates/works/admin/_list.tpl"
CSS="$ROOT/src/resources/works-admin/list.css"
UPDATE="$ROOT/src/templates/works/admin/update.tpl"

grep -q 'wa-group' "$LIST" && grep -q 'platform-format' "$LIST" && grep -q 'video-indicators' "$LIST" || { echo 'not ok - shared group columns missing'; exit 1; }
grep -q 'grid-template-columns' "$CSS" || { echo 'not ok - shared column grid missing'; exit 1; }
grep -q 'works-admin/list.css' "$ADMIN" && grep -q 'works-admin/list.js' "$ADMIN" || { echo 'not ok - list resources not registered'; exit 1; }
if grep -q 'class="fa-youtube"' "$LIST" || grep -q '\.video-indicators \.fa-youtube' "$CSS"; then
    echo 'not ok - YouTube wrapper must not reuse the legacy Font Awesome icon class'
    exit 1
fi
grep -q 'class="wa-youtube"' "$LIST" && grep -q '\.video-indicators \.wa-youtube' "$CSS" || { echo 'not ok - YouTube indicator wrapper missing'; exit 1; }
if grep -q '<table' "$LIST" "$ADMIN"; then
    echo 'not ok - competitions must not be rendered as separate tables'
    exit 1
fi
grep -q '<p class="help-block">YouTube and RuTube links will be automatically converted to an iframe</p>' "$UPDATE" || { echo 'not ok - links hint must be a visible help-block'; exit 1; }
if grep -q 'collapseLinksHelp' "$UPDATE"; then
    echo 'not ok - links hint must not be collapsed'
    exit 1
fi
php -l "$ADMIN" >/dev/null
php -l "$UPDATE" >/dev/null
echo 'ok - works admin markup present'
