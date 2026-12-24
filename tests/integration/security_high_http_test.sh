#!/usr/bin/env bash
# Regression checks for High-severity HTTP-facing fixes.
# Requires a running events stand; skips when it is unavailable.
set -euo pipefail

BASE="${EVENTS_API_TEST_URL:-http://localhost}"
BASE="${BASE%/}"

if ! curl -fsS -o /dev/null --max-time 5 "$BASE/" 2>/dev/null; then
    echo "skip - the events app is not available at $BASE"
    exit 77
fi

fail=0
tmp="$(mktemp)"
trap 'rm -f "$tmp"' EXIT

# H6: reflected XSS in /works/search
payload='%22%3E%3Csvg%2Fonload%3Dalert(1)%3E'
curl -sS "$BASE/works/search?q=$payload" -o "$tmp"
if grep -Fq '"><svg/onload=alert(1)>' "$tmp"; then
    echo "not ok - search query is reflected without escaping"
    fail=1
else
    echo "ok - search query is escaped"
fi

# H14: cross-origin POST must be rejected before processing
code=$(curl -sS -o "$tmp" -w '%{http_code}' -X POST \
    -H 'Origin: https://evil.example' \
    -H 'Content-Type: application/json' \
    --data '{"email":"probe@example.com"}' \
    "$BASE/users?action=restore_password")
if [ "$code" = "403" ]; then
    echo "ok - cross-origin JSON POST is rejected"
else
    echo "not ok - cross-origin JSON POST returned $code"
    fail=1
fi

# H16: guest cannot read work activity
code=$(curl -sS -o "$tmp" -w '%{http_code}' "$BASE/cabinet?action=work_activity&work_id=1")
if [ "$code" = "403" ]; then
    echo "ok - guest cannot read work activity"
else
    echo "not ok - guest work activity returned $code"
    fail=1
fi

# H10: forged Host must not leak into generated links
curl -sS -H 'Host: evil.example' "$BASE/" -o "$tmp"
if grep -Fq 'evil.example' "$tmp"; then
    echo "not ok - Host header is reflected into page links"
    fail=1
else
    echo "ok - Host header is not reflected into page links"
fi

exit "$fail"
