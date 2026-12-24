#!/usr/bin/env bash
# Static checks for the COMING UP / COMPO END Telegram announcements.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TPL="$ROOT/src/templates/live_voting/admin/admin.tpl"
LIVE="$ROOT/src/modules/live_voting.php"
TELEGRAM="$ROOT/src/modules/telegram.php"

fail() {
    echo "not ok - $*"
    exit 1
}

[ "$(grep -c 'data-competition-id' "$TPL")" -ge 2 ] || fail 'COMING UP / COMPO END tiles do not expose competition_id'
[ "$(grep -c "data('competition-id')" "$TPL")" -ge 2 ] || fail 'announce payloads do not send competition_id'
grep -q "announce\['competition_id'\]" "$TELEGRAM" || fail 'telegram enqueue does not store competition_id'
grep -q "comingAnnounce'\]\['competition_id'\]" "$LIVE" || fail 'comingAnnounce does not capture competition_id'
grep -q "endAnnounce'\]\['competition_id'\]" "$LIVE" || fail 'endAnnounce does not capture competition_id'

php -l "$TPL" >/dev/null
php -l "$LIVE" >/dev/null
php -l "$TELEGRAM" >/dev/null

echo 'ok - announce posts carry competition_id'
