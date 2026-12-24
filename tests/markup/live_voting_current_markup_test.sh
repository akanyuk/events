#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
API="$ROOT/src/controlers/internal_api.php"
TPL="$ROOT/src/templates/live_voting/main/live_voting.tpl"
grep -q 'live_voting_stream_current_work' "$API" || { echo 'not ok - API does not use current helper'; exit 1; }
grep -q "state\['current'\]" "$TPL" || { echo 'not ok - template does not read current'; exit 1; }
grep -q 'live-voting-current' "$TPL" || { echo 'not ok - current badge missing'; exit 1; }
php -l "$API" >/dev/null
php -l "$TPL" >/dev/null
echo 'ok - events public page current markup present'
