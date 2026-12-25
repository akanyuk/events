#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
ADMIN="$ROOT/src/templates/works/admin/admin.tpl"
LIST="$ROOT/src/templates/works/admin/_list.tpl"
CSS="$ROOT/src/resources/works-admin/list.css"
UPDATE="$ROOT/src/templates/works/admin/update.tpl"

grep -q 'wa-group' "$LIST" && grep -q 'platform-format' "$LIST" && grep -q 'video-indicators' "$LIST" || { echo 'not ok - shared group columns missing'; exit 1; }
grep -q 'grid-template-columns' "$CSS" || { echo 'not ok - shared column grid missing'; exit 1; }
grep -q "registerResource('works-admin')" "$ADMIN" || { echo 'not ok - works-admin resource directory not registered'; exit 1; }
if grep -q 'breadcrumb' "$ADMIN"; then
    echo 'not ok - works page must not render a breadcrumb block'
    exit 1
fi
grep -q 'wa-event-link' "$LIST" && grep -q 'wa-event-sep' "$LIST" || { echo 'not ok - event title link or mobile separator missing'; exit 1; }
grep -q '\.wa-event-sep { display: none; }' "$CSS" || { echo 'not ok - event separator must be hidden on mobile'; exit 1; }
if [ -e "$ROOT/src/lang/English/admin_works.php" ] || [ -e "$ROOT/src/lang/Russian/admin_works.php" ]; then
    echo 'not ok - works list must not use a language file'
    exit 1
fi
if grep -q 'lang_admin_works\|lang/English/admin_works' "$ADMIN" "$LIST" "$ROOT/src/templates/works/admin/_insert.tpl"; then
    echo 'not ok - works list texts must be defined directly in templates and code'
    exit 1
fi
grep -q 'Create releases' "$LIST" && grep -q 'Save changes' "$ROOT/src/templates/works/admin/_insert.tpl" || { echo 'not ok - direct English labels missing'; exit 1; }
grep -q 'class="wa-bottom"' "$LIST" && grep -q '\.wa-bottom' "$CSS" && grep -q 'wa-report' "$LIST" || { echo 'not ok - bottom actions or report missing'; exit 1; }
if grep -q 'wa-total\|Create ZIP' "$LIST" "$CSS" "$ROOT/src/resources/works-admin/list.js"; then
    echo 'not ok - bottom total counter and mobile batch label must be removed'
    exit 1
fi
grep -q 'wa-status-cell' "$LIST" && grep -q 'wa-note-preview' "$LIST" || { echo 'not ok - personal note must be rendered in status column'; exit 1; }
grep -q 'class="wa-compo-filter"' "$LIST" && grep -q 'class="wa-compo-clear" title="All competitions" aria-label="All competitions"' "$LIST" && grep -q 'fa-times' "$LIST" || { echo 'not ok - competition clear control missing'; exit 1; }
grep -q '\.wa-compo-filter' "$CSS" && grep -q '\.wa-compo-clear' "$CSS" && grep -q 'appearance: none' "$CSS" && grep -q 'border-radius: 50%' "$CSS" || { echo 'not ok - competition clear styles missing'; exit 1; }
grep -q 'wa-type' "$LIST" && grep -q 'wa-compo-meta' "$LIST" && grep -q 'wa-transition' "$LIST" && grep -q 'admin_work_status_change' "$LIST" || { echo 'not ok - compo type or transition missing'; exit 1; }
if grep -q 'wa-ratio\|wa-ratio-word' "$LIST" "$CSS" "$ROOT/src/resources/works-admin/list.js"; then
    echo 'not ok - verified/shown ratio must be removed'
    exit 1
fi
grep -q 'wa-transition-urgent' "$LIST" "$CSS" || { echo 'not ok - urgent transition highlight missing'; exit 1; }
grep -q 'data-preview=' "$LIST" && grep -q 'wa-thumb-overlay' "$LIST" "$CSS" || { echo 'not ok - preview thumbnail trigger or overlay missing'; exit 1; }
grep -q 'works-preview-dialog' "$LIST" "$CSS" && grep -q 'wa-preview-state' "$LIST" "$CSS" || { echo 'not ok - preview modal missing'; exit 1; }
grep -q 'previewUrl' "$ROOT/src/templates/works/admin/admin.tpl" && grep -q "Loading preview…" "$LIST" || { echo 'not ok - preview URL or loading state missing'; exit 1; }
if grep -q 'wa-dialog\|wa-note-view\|wa-note-delete\|Add personal note\|Edit personal note\|<textarea' "$LIST"; then
    echo 'not ok - personal notes must use confirm and must not be added or edited'
    exit 1
fi
grep -q "Delete personal note?" "$ROOT/src/resources/works-admin/list.js" && grep -q 'window.confirm' "$ROOT/src/resources/works-admin/list.js" || { echo 'not ok - native delete confirmation missing'; exit 1; }
grep -q 'Create releases for' "$ROOT/src/resources/works-admin/releases.js" && grep -q 'window.confirm' "$ROOT/src/resources/works-admin/releases.js" || { echo 'not ok - bulk release confirmation missing'; exit 1; }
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
