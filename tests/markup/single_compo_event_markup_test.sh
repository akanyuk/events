#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
MAIN="$ROOT/src/controlers/main.php"
EVENT_TPL="$ROOT/src/templates/events/main/record.tpl"
COMPO_TPL="$ROOT/src/templates/competitions/admin/update.tpl"
HELPER="$ROOT/src/helpers/event_display.inc.php"

fail() {
    echo "not ok - $1"
    exit 1
}

has() {
    grep -q "$2" "$1" || fail "$3"
}

has "$MAIN" 'event_display.inc.php' 'main controller does not load event display helpers'
has "$EVENT_TPL" 'compo_schedule_rows' 'event page does not build the competition schedule'
has "$EVENT_TPL" 'singleCompoSchedule' 'event page does not render the single competition schedule'
has "$EVENT_TPL" "count(\$competitions) === 1" 'competition list is not skipped for a single competition'

[ "$(grep -c "singleCompoSchedule" "$EVENT_TPL")" -ge 3 ] || fail 'single competition schedule is not used in both layouts'
[ "$(grep -c '<div class="mb-3">.*singleCompoSchedule' "$EVENT_TPL")" -eq 2 ] || fail 'schedule is not placed in both layouts'
[ "$(grep -c "<div class=\"mb-3\">' . \$event\['content_column'\]" "$EVENT_TPL")" -eq 2 ] || fail 'content_column is missing in a layout'
SCHE_X=$(grep -n "singleCompoSchedule" "$EVENT_TPL" | head -1 | cut -d: -f1)
COL_X=$(grep -n "event\['content_column'\]" "$EVENT_TPL" | head -1 | cut -d: -f1)
[ "$SCHE_X" -lt "$COL_X" ] || fail 'schedule is not placed before content_column'

has "$COMPO_TPL" 'Competition title is not displayed on the event page' 'title admin warning is missing'
has "$COMPO_TPL" 'Competition announcement is not displayed on the event page' 'announcement admin warning is missing'
has "$COMPO_TPL" 'isOnlyEventCompetition' 'admin form does not detect a single competition'

for f in "$MAIN" "$EVENT_TPL" "$COMPO_TPL" "$HELPER"; do
    php -d short_open_tag=1 -l "$f" >/dev/null || fail "syntax error in $f"
done

echo 'ok - single competition event markup present'
