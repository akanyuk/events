#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
MAIN="$ROOT/src/controlers/main.php"
DISPLAY="$ROOT/src/functions/display_work_media.php"
VOTE="$ROOT/src/modules/vote.php"
EVENT_TPL="$ROOT/src/templates/events/main/record.tpl"
RU="$ROOT/src/lang/Russian/main.php"
EN="$ROOT/src/lang/English/main.php"

fail() {
    echo "not ok - $1"
    exit 1
}

has() {
    grep -q "$2" "$1" || fail "$3"
}

has "$MAIN" 'works_display.inc.php' 'main controller does not load works display helpers'
has "$MAIN" 'WORKS_STATUS_OUT_OF_COMPO' 'main controller does not filter out of compo works'
has "$MAIN" 'works_voting_display_items' 'voting list does not use the display helper'
has "$MAIN" 'works_release_display_items' 'release list does not use the display helper'

has "$DISPLAY" 'out_of_compo' 'work card does not accept the out of compo flag'
has "$DISPLAY" 'work out of compo' 'work card does not render the out of compo badge'

has "$VOTE" 'works_can_vote' 'public voting does not check the work voting status'
has "$VOTE" 'WORKS_STATUS_OUT_OF_COMPO' 'results do not exclude out of compo works'

has "$RU" "'work out of compo'" 'Russian badge text is missing'
has "$EN" "'work out of compo'" 'English badge text is missing'

for f in "$MAIN" "$DISPLAY" "$VOTE" "$EVENT_TPL" "$RU" "$EN" "$ROOT/src/helpers/works_display.inc.php"; do
    php -d short_open_tag=1 -l "$f" >/dev/null || fail "syntax error in $f"
done

echo 'ok - out of compo display markup present'
