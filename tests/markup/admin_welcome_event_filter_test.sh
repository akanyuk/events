#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TPL="$ROOT/src/templates/_admin_welcome.tpl"
UPD="$ROOT/src/templates/works/admin/update.tpl"
MOD="$ROOT/src/modules/works_activity.php"

grep -q 'id="admin-current-event"' "$TPL" || { echo 'not ok - current event select missing'; exit 1; }
grep -q 'count(\$eventOptions) === 1 ? '"'"' style="display: none;"'"'"' : '"'"''"'"'' "$TPL" || { echo 'not ok - single event control must be hidden'; exit 1; }
if grep -q '>Current event</label>' "$TPL"; then
    echo 'not ok - Current event label must be removed'
    exit 1
fi
grep -q 'id="mark-event-read"' "$TPL" || { echo 'not ok - mark event read button missing'; exit 1; }
grep -q 'action=mark_event_read' "$TPL" || { echo 'not ok - mark event read action missing'; exit 1; }
grep -q 'admin.currentEvent' "$TPL" || { echo 'not ok - event filter storage key missing'; exit 1; }
grep -q 'Mark all activities as read for' "$TPL" || { echo 'not ok - reset confirmation missing'; exit 1; }
grep -q 'data-event-id=' "$TPL" || { echo 'not ok - event id row metadata missing'; exit 1; }
grep -q 'No new activities<?php echo $emptySuffix ?>' "$TPL" || { echo 'not ok - contextual empty state missing'; exit 1; }
grep -q 'Marked / Problems' "$TPL" && grep -q 'No marked or problematic prods' "$TPL" && grep -q 'id="attention-works"' "$TPL" || { echo 'not ok - combined marked/problems column missing'; exit 1; }
grep -q 'admin_work_review' "$TPL" && grep -q 'data-problem=' "$TPL" && grep -q 'No public content' "$TPL" || { echo 'not ok - shared problem review missing'; exit 1; }
if grep -q 'label-danger">Problem' "$TPL"; then
    echo 'not ok - generic Problem label must be removed'
    exit 1
fi
grep -q 'attention-problems' "$TPL" && grep -q 'label-default' "$TPL" && grep -q 'desc_full' "$TPL" || { echo 'not ok - concrete problem reasons missing'; exit 1; }
grep -q 'class="attention-note"' "$TPL" && grep -q 'class="attention-note-clear"' "$TPL" && grep -q 'attention-note-clear' "$TPL" || { echo 'not ok - note plate with clear control missing'; exit 1; }
grep -q "\$record\['date_from'\] = \$record\['event_from'\]" "$TPL" && grep -q "\$record\['date_to'\] = \$record\['event_to'\]" "$TPL" && grep -q "\$pastEvent = (int)\$record\['date_to'\] < NFWX::i()->actual_date" "$TPL" && grep -q "if (\$pastEvent && !\$record\['marked'\])" "$TPL" && grep -q "if (\$pastEvent) {" "$TPL" || { echo 'not ok - past event problem filtering missing'; exit 1; }
if grep -q 'class="lead"' "$TPL"; then
    echo 'not ok - note must be rendered as a plate'
    exit 1
fi
if grep -q 'Unchecked prods\|unchecked-works\|uncheckedProds\|no-unchecked-works' "$TPL"; then
    echo 'not ok - unchecked prods column must be removed'
    exit 1
fi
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
grep -q "'event_ids' => \$activeManagedEvents" "$TPL" && grep -q "'work_id' => \$markedPastIDs" "$TPL" && grep -q "'fetch_manager_note' => true" "$TPL" && grep -q "'load_attachments' => true" "$TPL" || { echo 'not ok - full work data must be loaded for review'; exit 1; }
grep -q "e.date_to < " "$TPL" && grep -q "wmi.comment <> ''" "$TPL" || { echo 'not ok - marked past works query missing'; exit 1; }
grep -q "\$filter\['event_ids'\]" "$ROOT/src/modules/works.php" || { echo 'not ok - works event_ids filter missing'; exit 1; }
if [ "$(grep -c "record\['platform'\] !== ''" "$TPL")" -lt 2 ]; then
    echo 'not ok - platform must be rendered in both lists'
    exit 1
fi
grep -q 'nl2br(htmlspecialchars($personalNote\['"'"'comment'"'"'\]))' "$UPD" || { echo 'not ok - work card personal note line breaks missing'; exit 1; }
grep -q 'htmlspecialchars($personalNote\['"'"'comment'"'"'\]) ?></textarea>' "$UPD" || { echo 'not ok - work card personal note textarea must be escaped'; exit 1; }
grep -q 'personalNoteToHtml' "$UPD" || { echo 'not ok - work card personal note JS line breaks missing'; exit 1; }
php -l "$TPL" >/dev/null
php -l "$UPD" >/dev/null
php -l "$MOD" >/dev/null
echo 'ok - admin welcome event filter present'
