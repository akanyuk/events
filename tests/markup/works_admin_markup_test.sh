#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
ADMIN="$ROOT/src/templates/works/admin/admin.tpl"
LIST="$ROOT/src/templates/works/admin/_list.tpl"
CSS="$ROOT/src/resources/works-admin/list.css"
UPDATE="$ROOT/src/templates/works/admin/update.tpl"
PREVIEW="$ROOT/src/resources/works-preview"
PREVIEW_CSS="$PREVIEW/preview.css"
PREVIEW_JS="$PREVIEW/preview.js"
MODAL="$ROOT/src/templates/works/admin/_preview_modal.tpl"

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
grep -q 'data-competition-preview=' "$LIST" && grep -q 'class="wa-preview"' "$LIST" && grep -q 'fa-eye' "$LIST" && grep -q '>Preview<' "$LIST" || { echo 'not ok - competition preview button missing'; exit 1; }
grep -q 'class="wa-sort pull-right" aria-label="Sort"' "$LIST" || { echo 'not ok - sort button needs accessible label for mobile icons'; exit 1; }
python3 - "$LIST" <<'PYCODE' || exit 1
import sys
s = open(sys.argv[1]).read()
if s.index('data-competition-preview=') > s.index('class="wa-sort'):
    raise SystemExit('not ok - competition preview button must appear before Sort')
PYCODE
grep -q 'wa-preview' "$CSS" && grep -q 'wa-btn-label' "$CSS" || { echo 'not ok - competition preview button styles missing'; exit 1; }
test -f "$ROOT/src/templates/works/admin/competition_preview.tpl" || { echo 'not ok - competition preview template missing'; exit 1; }
grep -q 'Votes are not saved' "$ROOT/src/templates/works/admin/competition_preview.tpl" && grep -q 'worksBlock' "$ROOT/src/templates/works/admin/competition_preview.tpl" || { echo 'not ok - competition preview template incomplete'; exit 1; }
grep -q 'data-competition-preview' "$ROOT/src/resources/works-admin/list.js" && grep -q 'competitionPreviewUrl' "$ROOT/src/resources/works-admin/list.js" "$ADMIN" || { echo 'not ok - competition preview launcher missing'; exit 1; }
test -f "$MODAL" && test -f "$PREVIEW_CSS" && test -f "$PREVIEW_JS" || { echo 'not ok - shared preview component missing'; exit 1; }
grep -q '_preview_modal.tpl' "$LIST" && grep -q '_preview_modal.tpl' "$UPDATE" || { echo 'not ok - shared preview modal must be included by list and card'; exit 1; }
if grep -q 'id="works-preview-dialog"' "$LIST" "$UPDATE"; then
    echo 'not ok - preview modal markup must live only in _preview_modal.tpl'
    exit 1
fi
grep -q 'works-preview-dialog' "$MODAL" && grep -q 'wa-preview-state' "$MODAL" && grep -q 'wa-preview-message' "$MODAL" && grep -q 'wa-preview-retry' "$MODAL" && grep -q 'Loading preview…' "$MODAL" || { echo 'not ok - shared preview modal markup incomplete'; exit 1; }
grep -q '#works-preview-dialog' "$PREVIEW_CSS" && grep -q 'works-preview-dialog' "$PREVIEW_JS" || { echo 'not ok - preview styles or behavior missing'; exit 1; }
grep -q 'width: 100%;' "$PREVIEW_CSS" && grep -q 'height: 100dvh;' "$PREVIEW_CSS" && grep -q 'margin: 0;' "$PREVIEW_CSS" && grep -q 'padding: 8px;' "$PREVIEW_CSS" && grep -q 'border: 0;' "$PREVIEW_CSS" && grep -q 'box-shadow: none;' "$PREVIEW_CSS" || { echo 'not ok - mobile preview styles missing'; exit 1; }
if grep -q '#works-preview-dialog' "$CSS" "$ROOT/src/resources/admin/events-admin.css"; then
    echo 'not ok - preview styles must live in works-preview/preview.css'
    exit 1
fi
grep -q "registerResource('works-preview')" "$ROOT/src/templates/works/admin/admin.tpl" && grep -q "registerResource('works-preview')" "$UPDATE" || { echo 'not ok - works-preview resource not registered in list and card'; exit 1; }
grep -q 'previewUrl' "$ROOT/src/templates/works/admin/admin.tpl" && grep -q 'initWorkPreview' "$ROOT/src/resources/works-admin/list.js" && grep -q 'initWorkPreview' "$UPDATE" || { echo 'not ok - preview URL or shared initializer missing'; exit 1; }
grep -q 'wa-preview-retry' "$PREVIEW_JS" && grep -q 'Could not load preview' "$PREVIEW_JS" && grep -q 'AbortController' "$PREVIEW_JS" || { echo 'not ok - preview retry, error or abort behavior missing'; exit 1; }
if grep -q 'admin_work_has_preview_media' "$ROOT/src/modules/works.php" || grep -q "'empty' => true" "$ROOT/src/modules/works.php"; then
    echo 'not ok - preview must render content even without media'
    exit 1
fi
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
php -l "$MODAL" >/dev/null
php -l "$ROOT/src/templates/works/admin/competition_preview.tpl" >/dev/null
echo 'ok - works admin markup present'
