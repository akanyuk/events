#!/usr/bin/env bash
# Smoke test for CORS on the 53c endpoints:
#   GET  /api/competitions/get53c
#   POST /api/competitions/upload53c
#   OPTIONS /api/competitions/upload53c
#
# Needs the local application and its database: the test starts `php -S` in the
# events repo only when the app answers `/`. Otherwise it prints `skip` and
# exits 0. Point `EVENTS_API_TEST_URL` at an already running stand to reuse it.
set -u

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
PORT="${EVENTS_API_TEST_PORT:-8173}"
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

ORIGIN='https://53c.retroscene.org'
FOREIGN='https://evil.example'
HEADERS="$(mktemp)"
trap 'rm -f "$HEADERS"; cleanup' EXIT

fail() {
    echo "not ok - $*"
    exit 1
}
ok() {
    echo "ok - $*"
}
header_value() {
    grep -im1 "^$1:" "$HEADERS" 2>/dev/null | sed -E 's/^[^:]+:[[:space:]]*//; s/[[:space:]]+$//' || true
}

# GET with the 53c origin gets an exact origin and credentials.
curl -sS -D "$HEADERS" -o /dev/null -H "Origin: $ORIGIN" \
    "$BASE/api/competitions/get53c?ResponseType=json"
[ "$(header_value 'Access-Control-Allow-Origin')" = "$ORIGIN" ] || fail "get53c sends the exact ACAO"
[ "$(header_value 'Access-Control-Allow-Credentials')" = "true" ] || fail "get53c allows credentials"
ok "get53c CORS headers for the 53c origin"

# A foreign origin is processed but gets no CORS headers.
curl -sS -D "$HEADERS" -o /dev/null -H "Origin: $FOREIGN" \
    "$BASE/api/competitions/get53c?ResponseType=json"
[ -z "$(header_value 'Access-Control-Allow-Origin')" ] || fail "get53c reflects a foreign origin"
[ -z "$(header_value 'Access-Control-Allow-Credentials')" ] || fail "get53c allows credentials to a foreign origin"
ok "get53c gives no CORS headers to a foreign origin"

# Preflight is answered before the upload handler runs.
STATUS="$(curl -sS -D "$HEADERS" -o /dev/null -w '%{http_code}' -X OPTIONS \
    -H "Origin: $ORIGIN" -H 'Access-Control-Request-Method: POST' \
    "$BASE/api/competitions/upload53c")"
[ "$STATUS" = "204" ] || fail "upload53c preflight answers 204 (got $STATUS)"
[ "$(header_value 'Access-Control-Allow-Origin')" = "$ORIGIN" ] || fail "upload53c preflight sends the exact ACAO"
case "$(header_value 'Access-Control-Allow-Methods')" in
    *POST*) ;;
    *) fail "upload53c preflight allows POST" ;;
esac
ok "upload53c preflight"

# OPTIONS for a foreign origin is answered without CORS headers.
STATUS="$(curl -sS -D "$HEADERS" -o /dev/null -w '%{http_code}' -X OPTIONS \
    -H "Origin: $FOREIGN" -H 'Access-Control-Request-Method: POST' \
    "$BASE/api/competitions/upload53c")"
[ "$STATUS" = "204" ] || fail "foreign preflight answers 204 (got $STATUS)"
[ -z "$(header_value 'Access-Control-Allow-Origin')" ] || fail "foreign preflight reflects the origin"
ok "upload53c preflight for a foreign origin"

echo "ok - all CORS smoke checks passed"
exit 0
