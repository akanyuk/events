#!/usr/bin/env bash
# Regression checks for Medium-severity HTTP-facing fixes.
set -euo pipefail

BASE="${EVENTS_API_TEST_URL:-http://localhost}"
BASE="${BASE%/}"

if ! curl -fsS -o /dev/null --max-time 5 "$BASE/" 2>/dev/null; then
    echo "skip - the events app is not available at $BASE"
    exit 77
fi

headers="$(mktemp)"
trap 'rm -f "$headers"' EXIT

# M10: public API must not reflect an arbitrary Origin with credentials.
curl -sS -D "$headers" -o /dev/null -H 'Origin: https://evil.example' \
    "$BASE/api/events/upcoming-current"

if grep -qi '^Access-Control-Allow-Origin: https://evil.example' "$headers"; then
    echo "not ok - public API reflects a foreign Origin"
    exit 1
fi
if grep -qi '^Access-Control-Allow-Credentials: true' "$headers"; then
    echo "not ok - public API allows credentialed CORS"
    exit 1
fi
echo "ok - public API does not reflect a foreign Origin"
