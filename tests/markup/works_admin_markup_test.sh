#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
ADMIN="$ROOT/src/templates/works/admin/admin.tpl"
UPDATE="$ROOT/src/templates/works/admin/update.tpl"

PLATFORM_LINE="$(grep -n '<div class="platform-format">' "$ADMIN" | head -1 | cut -d: -f1)"
VIDEO_LINE="$(grep -n '<div class="video-indicators">' "$ADMIN" | head -1 | cut -d: -f1)"
[ -n "$PLATFORM_LINE" ] && [ -n "$VIDEO_LINE" ] || { echo 'not ok - platform/video columns missing'; exit 1; }
if [ "$PLATFORM_LINE" -ge "$VIDEO_LINE" ]; then
    echo 'not ok - platform/format column must go before video column'
    exit 1
fi
grep -q '\.works-list \.platform-format' "$ADMIN" || { echo 'not ok - platform-format styles missing'; exit 1; }
grep -q 'flex-direction: column' "$ADMIN" || { echo 'not ok - platform and format must be stacked'; exit 1; }
grep -q 'white-space: nowrap' "$ADMIN" || { echo 'not ok - platform labels must not break mid-word'; exit 1; }
grep -q '<p class="help-block">YouTube and RuTube links will be automatically converted to an iframe</p>' "$UPDATE" || { echo 'not ok - links hint must be a visible help-block'; exit 1; }
if grep -q 'collapseLinksHelp' "$UPDATE"; then
    echo 'not ok - links hint must not be collapsed'
    exit 1
fi
php -l "$ADMIN" >/dev/null
php -l "$UPDATE" >/dev/null
echo 'ok - works admin markup present'
