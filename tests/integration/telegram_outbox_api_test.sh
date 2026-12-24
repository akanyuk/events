#!/usr/bin/env bash
# Smoke test for the signed server-to-server `POST /api/telegram/outbox`.
#
# Needs the local application (and its database only for the happy path). Set
# `EVENTS_API_TEST_URL` to reuse a running stand. Without
# `telegram.worker_secret` the signed part is skipped, but method/Origin checks
# still run.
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

fail() {
    echo "not ok - $*"
    exit 1
}

ok() {
    echo "ok - $*"
}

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

if [ ! -f "$ROOT/config.local.php" ]; then
    skip "config.local.php is missing"
fi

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

SECRET="$(cd "$ROOT" && php -r '$c = include "config.local.php"; echo isset($c["telegram"]["worker_secret"]) ? $c["telegram"]["worker_secret"] : "";' 2>/dev/null)"

# Non-POST is rejected before signature/secret work.
STATUS="$(curl -s -o /dev/null -w '%{http_code}' "$BASE/api/telegram/outbox")"
[ "$STATUS" = "405" ] || fail "GET is rejected (got $STATUS)"
ok "GET is rejected"

# Browser-style Origin is rejected even before any auth.
STATUS="$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/telegram/outbox" \
    -H 'Origin: https://evil.example' -H 'Content-Type: application/json' \
    --data '{"action":"pull","ts":1}')"
[ "$STATUS" = "403" ] || fail "browser Origin is rejected (got $STATUS)"
ok "browser Origin is rejected"

if [ -z "$SECRET" ]; then
    STATUS="$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/telegram/outbox" \
        -H 'Content-Type: application/json' --data '{"action":"pull","ts":1}')"
    [ "$STATUS" = "503" ] || fail "unconfigured endpoint fails closed (got $STATUS)"
    ok "unconfigured endpoint fails closed"
    skip "telegram.worker_secret is not configured"
fi

BODY='{"action":"pull","ts":'"$(date +%s)"',"limit":1}'
SIG="$(SECRET="$SECRET" BODY="$BODY" php -r 'echo hash_hmac("sha256", "telegram-outbox\n" . getenv("BODY"), getenv("SECRET"));')"

STATUS="$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/telegram/outbox" \
    -H 'Content-Type: application/json' --data "$BODY")"
[ "$STATUS" = "403" ] || fail "unsigned request is rejected (got $STATUS)"
ok "unsigned request is rejected"

STATUS="$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/telegram/outbox" \
    -H 'Content-Type: application/json' -H 'X-Telegram-Signature: deadbeef' --data "$BODY")"
[ "$STATUS" = "403" ] || fail "bad signature is rejected (got $STATUS)"
ok "bad signature is rejected"

RESPONSE="$(curl -fsS -X POST "$BASE/api/telegram/outbox" \
    -H 'Content-Type: application/json' -H "X-Telegram-Signature: $SIG" --data "$BODY")" \
    || fail "signed pull request failed"
case "$RESPONSE" in
    *'"ok":true'*'"posts"'*) ok "signed pull request is accepted" ;;
    *) fail "signed pull response is not the outbox shape: $RESPONSE" ;;
esac

ACK_BODY='{"action":"ack","ts":'"$(date +%s)"',"id":999999,"ok":true,"message_id":1}'
ACK_SIG="$(SECRET="$SECRET" BODY="$ACK_BODY" php -r 'echo hash_hmac("sha256", "telegram-outbox\n" . getenv("BODY"), getenv("SECRET"));')"
STATUS="$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/telegram/outbox" \
    -H 'Content-Type: application/json' -H "X-Telegram-Signature: $ACK_SIG" --data "$ACK_BODY")"
[ "$STATUS" = "200" ] || fail "signed ack request is accepted (got $STATUS)"
ok "signed ack request is accepted"

exit 0
