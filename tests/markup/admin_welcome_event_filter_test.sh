#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TPL="$ROOT/src/templates/_admin_welcome.tpl"
UPD="$ROOT/src/templates/works/admin/update.tpl"
MOD="$ROOT/src/modules/works_activity.php"

grep -q 'id="admin-current-event"' "$TPL" || { echo 'not ok - current event select missing'; exit 1; }
grep -q 'id="mark-event-read"' "$TPL" || { echo 'not ok - mark event read button missing'; exit 1; }
grep -q 'action=mark_event_read' "$TPL" || { echo 'not ok - mark event read action missing'; exit 1; }
grep -q 'admin.currentEvent' "$TPL" || { echo 'not ok - event filter storage key missing'; exit 1; }
grep -q 'Mark all activities as read for' "$TPL" || { echo 'not ok - reset confirmation missing'; exit 1; }
grep -q 'data-event-id=' "$TPL" || { echo 'not ok - event id row metadata missing'; exit 1; }
grep -q 'No new activities<?php echo $emptySuffix ?>' "$TPL" || { echo 'not ok - contextual empty state missing'; exit 1; }
grep -q 'markEventRead' "$MOD" || { echo 'not ok - markEventRead method missing'; exit 1; }
grep -q 'works_activity_last_read' "$MOD" || { echo 'not ok - last read update missing'; exit 1; }
if grep -q 'All events' "$TPL"; then
    echo 'not ok - All events option must not be rendered'
    exit 1
fi
if grep -q 'htmlspecialchars(nl2br' "$TPL"; then
    echo 'not ok - personal note must not double-escape nl2br'
    exit 1
fi
grep -q 'nl2br(htmlspecialchars($record\['"'"'managers_notes_comment'"'"'\]))' "$TPL" || { echo 'not ok - personal note line breaks missing'; exit 1; }
if [ "$(grep -c 'w\.platform' "$TPL")" -lt 3 ]; then
    echo 'not ok - platform must be selected in all three lists'
    exit 1
fi
if [ "$(grep -c "record\['platform'\] !== ''" "$TPL")" -lt 3 ]; then
    echo 'not ok - platform must be rendered in all three lists'
    exit 1
fi
grep -q 'nl2br(htmlspecialchars($personalNote\['"'"'comment'"'"'\]))' "$UPD" || { echo 'not ok - work card personal note line breaks missing'; exit 1; }
grep -q 'htmlspecialchars($personalNote\['"'"'comment'"'"'\]) ?></textarea>' "$UPD" || { echo 'not ok - work card personal note textarea must be escaped'; exit 1; }
grep -q 'personalNoteToHtml' "$UPD" || { echo 'not ok - work card personal note JS line breaks missing'; exit 1; }
php -l "$TPL" >/dev/null
php -l "$UPD" >/dev/null
php -l "$MOD" >/dev/null
echo 'ok - admin welcome event filter present'
