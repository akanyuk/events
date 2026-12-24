#!/usr/bin/env bash
# Smoke test for the server-to-server `POST /api/stream/admin-access` endpoint.
#
# Needs the local application and its database: the test starts `php -S` in the
# events repo only when `config.local.php` exists and the app answers `/`.
# Otherwise it prints `skip` and exits 0. Point `EVENTS_API_TEST_URL` at an
# already running stand to reuse it.
set -u

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
PORT="${EVENTS_API_TEST_PORT:-8172}"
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

if [ -z "${EVENTS_API_TEST_URL:-}" ]; then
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

status() {
    curl -s -o /dev/null -w '%{http_code}' "$@"
}

sign() {
    SECRET="$SECRET" BODY="$1" php -r 'echo hash_hmac("sha256", "stream-admin-access\n" . getenv("BODY"), getenv("SECRET"));'
}

NOW="$(date +%s)"
CHECK_ALIAS="${EVENTS_API_TEST_ALIAS:-the_event}"
BODY='{"action":"access","alias":"the_event","uid":42,"ts":'"$NOW"'}'
SIG="$(sign "$BODY")"

STATUS="$(status "$BASE/api/stream/admin-access")"
[ "$STATUS" = "405" ] || fail "GET is rejected (got $STATUS)"
ok "GET is rejected"

STATUS="$(status -X POST "$BASE/api/stream/admin-access" -H 'Content-Type: application/json' --data "$BODY")"
[ "$STATUS" = "403" ] || fail "unsigned request is rejected (got $STATUS)"
ok "unsigned request is rejected"

STATUS="$(status -X POST "$BASE/api/stream/admin-access" -H 'Origin: https://evil.example' -H "X-Stream-Signature: $SIG" --data "$BODY")"
[ "$STATUS" = "403" ] || fail "browser Origin is rejected (got $STATUS)"
ok "browser Origin is rejected"

STATUS="$(status -X POST "$BASE/api/stream/admin-access" -H "X-Stream-Signature: deadbeef" --data "$BODY")"
[ "$STATUS" = "403" ] || fail "a bad signature is rejected (got $STATUS)"
ok "a bad signature is rejected"

BAD_ALIAS='{"action":"access","alias":"Bad Alias!","uid":42,"ts":'"$NOW"'}'
STATUS="$(status -X POST "$BASE/api/stream/admin-access" -H "X-Stream-Signature: $(sign "$BAD_ALIAS")" --data "$BAD_ALIAS")"
[ "$STATUS" = "400" ] || fail "an invalid alias is rejected (got $STATUS)"
ok "an invalid alias is rejected"

MISSING='{"action":"access","alias":"no-such-event-xyz","uid":42,"ts":'"$NOW"'}'
STATUS="$(status -X POST "$BASE/api/stream/admin-access" -H "X-Stream-Signature: $(sign "$MISSING")" --data "$MISSING")"
[ "$STATUS" = "404" ] || fail "an unknown alias is rejected (got $STATUS)"
ok "an unknown alias is rejected"

OLD='{"action":"access","alias":"the_event","uid":42,"ts":'"$((NOW - 301))"'}'
STATUS="$(status -X POST "$BASE/api/stream/admin-access" -H "X-Stream-Signature: $(sign "$OLD")" --data "$OLD")"
[ "$STATUS" = "403" ] || fail "a stale timestamp is rejected (got $STATUS)"
ok "a stale timestamp is rejected"

ZERO='{"action":"access","alias":"'"$CHECK_ALIAS"'","uid":0,"ts":'"$NOW"'}'
STATUS="$(status -X POST "$BASE/api/stream/admin-access" -H "Content-Type: application/json" -H "X-Stream-Signature: $(sign "$ZERO")" --data "$ZERO")"
if [ "$STATUS" = "404" ]; then
    echo "skip - event 'the_event' is not present in the database"
else
    [ "$STATUS" = "401" ] || fail "a zero uid is rejected (got $STATUS)"
    ok "a zero uid is rejected"
fi

NOUID='{"action":"access","alias":"'"$CHECK_ALIAS"'","ts":'"$NOW"'}'
STATUS="$(status -X POST "$BASE/api/stream/admin-access" -H "X-Stream-Signature: $(sign "$NOUID")" --data "$NOUID")"
if [ "$STATUS" = "404" ]; then
    echo "skip - the check alias is not present in the database"
else
    [ "$STATUS" = "401" ] || fail "a missing uid is rejected (got $STATUS)"
    ok "a missing uid is rejected"
fi

# Optional positive case: a real alias and a uid that manages it (or holds the
# global events/manage permission). Set EVENTS_API_TEST_ALIAS and
# EVENTS_API_TEST_UID against a seeded stand to cover the access decision.
POS_ALIAS="${EVENTS_API_TEST_ALIAS:-}"
POS_UID="${EVENTS_API_TEST_UID:-}"
if [ -n "$POS_ALIAS" ] && [ -n "$POS_UID" ]; then
    POS='{"action":"access","alias":"'"$POS_ALIAS"'","uid":'"$POS_UID"',"ts":'"$NOW"'}'
    RESPONSE="$(curl -s -w '\n%{http_code}' -X POST "$BASE/api/stream/admin-access" \
        -H "X-Stream-Signature: $(sign "$POS")" --data "$POS")"
    STATUS="${RESPONSE##*$'\n'}"
    BODY_RESPONSE="${RESPONSE%$'\n'*}"
    [ "$STATUS" = "200" ] || fail "a valid access request is accepted (got $STATUS)"
    case "$BODY_RESPONSE" in
        *'"operator":true'*) ok "a manager is reported as an operator" ;;
        *) fail "a manager is reported as an operator (got $BODY_RESPONSE)" ;;
    esac
    POS_VIEWER="${EVENTS_API_TEST_VIEWER_UID:-}"
    if [ -n "$POS_VIEWER" ]; then
        VIEWER='{"action":"access","alias":"'"$POS_ALIAS"'","uid":'"$POS_VIEWER"',"ts":'"$NOW"'}'
        BODY_RESPONSE="$(curl -s -X POST "$BASE/api/stream/admin-access" \
            -H "X-Stream-Signature: $(sign "$VIEWER")" --data "$VIEWER")"
        case "$BODY_RESPONSE" in
            *'"operator":false'*) ok "a non-manager is not an operator" ;;
            *) fail "a non-manager is not an operator (got $BODY_RESPONSE)" ;;
        esac
    fi
else
    echo "skip - set EVENTS_API_TEST_ALIAS and EVENTS_API_TEST_UID for the positive case"
fi
