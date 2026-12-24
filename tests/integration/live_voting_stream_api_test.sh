#!/usr/bin/env bash
# Smoke test for the server-to-server `POST /api/stream/live-voting` endpoint.
#
# Needs the local application and its database: the test starts `php -S` in the
# events repo only when `config.local.php` exists and the app answers `/`.
# Otherwise it prints `skip` and exits 0, so it can run on a machine without
# Docker. Point `EVENTS_API_TEST_URL` at an already running stand to reuse it.
set -u

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
PORT="${EVENTS_API_TEST_PORT:-8171}"
BASE="${EVENTS_API_TEST_URL:-http://127.0.0.1:$PORT}"
SRV=""
cleanup() {
    if [ -n "$SRV" ]; then
        kill "$SRV" 2>/dev/null
        wait "$SRV" 2>/dev/null
    fi
    return 0
}
trap cleanup EXIT

skip() {
    echo "skip - $*"
    exit 77
}

if [ ! -f "$ROOT/config.local.php" ]; then
    skip "config.local.php is missing"
fi

# The application is usable only when `/` is a real page. A PHP build without
# mysqli (or a database that cannot be reached) still answers 200 with a plain
# text error, so the body is checked as well; anything else is skipped.
app_ready() {
    local status body
    status="$(curl -s -o /dev/null -w '%{http_code}' --max-time 5 "$BASE/" 2>/dev/null)"
    [ "$status" = "200" ] || return 1
    body="$(curl -fsS --max-time 5 "$BASE/" 2>/dev/null)" || return 1
    case "$body" in
        *"Improved MySQL"*|*"Fatal error"*) return 1 ;;
    esac
    printf '%s' "$body" | grep -qiE '<!doctype|<html'
}

# Start a throwaway PHP server unless the caller supplied a running stand.
if [ -z "${EVENTS_API_TEST_URL:-}" ]; then
    # index.php resolves its `../vendor/autoload.php` include against the
    # current working directory, so the server must start inside public_html.
    OLD_PWD="$PWD"
    cd "$ROOT/public_html" || skip "public_html is missing"
    php -S "127.0.0.1:$PORT" -t . index.php >/dev/null 2>&1 &
    SRV=$!
    cd "$OLD_PWD" || true

    READY=0
    for _ in $(seq 1 25); do
        if app_ready; then
            READY=1
            break
        fi
        sleep 0.2
    done
    [ "$READY" = "1" ] || skip "the events app is not available at $BASE"
fi

app_ready || skip "the events app is not available at $BASE"

SECRET="$(cd "$ROOT" && php -r '$c = include "config.local.php"; echo isset($c["sso"]["chat_secret"]) ? $c["sso"]["chat_secret"] : "";' 2>/dev/null)"
[ -n "$SECRET" ] || skip "sso.chat_secret is not configured"

fail() {
    echo "not ok - $*"
    exit 1
}
ok() {
    echo "ok - $*"
}

BODY='{"action":"state","alias":"the_event","ts":'"$(date +%s)"'}'
SIG="$(SECRET="$SECRET" BODY="$BODY" php -r 'echo hash_hmac("sha256", "stream-live-voting\n" . getenv("BODY"), getenv("SECRET"));')"

# Unsigned requests are rejected before any signature work.
STATUS="$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/stream/live-voting" \
    -H 'Content-Type: application/json' --data "$BODY")"
[ "$STATUS" = "403" ] || fail "unsigned request is rejected (got $STATUS)"
ok "unsigned request is rejected"

# A browser-style Origin is rejected even with a valid signature.
STATUS="$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/stream/live-voting" \
    -H 'Origin: https://evil.example' -H "X-Stream-Signature: $SIG" --data "$BODY")"
[ "$STATUS" = "403" ] || fail "browser Origin is rejected (got $STATUS)"
ok "browser Origin is rejected"

# A correctly signed state request is accepted. The demo event may be absent
# from a partially loaded database, so that specific case is a skip.
STATUS="$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/stream/live-voting" \
    -H 'Content-Type: application/json' -H "X-Stream-Signature: $SIG" --data "$BODY")"
if [ "$STATUS" = "404" ]; then
    skip "event 'the_event' is not present in the database"
fi
[ "$STATUS" = "200" ] || fail "signed state request is accepted (got $STATUS)"
ok "signed state request is accepted"
