#!/usr/bin/env bash
# Run test groups and print a summary.
#
# Usage: tests/run.sh [unit|legacy|markup|integration|browser|all ...]
#
# Exit codes of individual scripts:
#   0  - passed
#   77 - skipped (missing environment, tool or fixture)
#   other - failed
#
# EVENTS_TEST_STRICT=1 makes skipped tests count as failures (for CI).

set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

STRICT="${EVENTS_TEST_STRICT:-0}"
TMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TMP_DIR"' EXIT

passed=0
failed=0
skipped=0
failed_names=()

record()
{
    local status="$1"
    local name="$2"
    local output="${3:-}"
    case "$status" in
        0)
            passed=$((passed + 1))
            echo "ok - $name"
            ;;
        77)
            skipped=$((skipped + 1))
            echo "skip - $name"
            ;;
        *)
            failed=$((failed + 1))
            failed_names+=("$name")
            echo "not ok - $name"
            if [ -n "$output" ] && [ -s "$output" ]; then
                sed 's/^/    /' "$output"
            fi
            ;;
    esac
}

run_script()
{
    local runner="$1"
    local file="$2"
    local out="$TMP_DIR/output"
    local rc=0
    "$runner" "$file" >"$out" 2>&1 || rc=$?
    record "$rc" "${file#$ROOT/}" "$out"
}

run_unit()
{
    local out="$TMP_DIR/phpunit.out"
    local xml="$TMP_DIR/phpunit.xml"
    local rc=0

    if [ ! -x "$ROOT/vendor/bin/phpunit" ]; then
        record 1 "unit (vendor/bin/phpunit is missing; run composer install)" "$out"
        return
    fi

    vendor/bin/phpunit --log-junit "$xml" >"$out" 2>&1 || rc=$?
    if [ "$rc" -ne 0 ] || [ ! -s "$xml" ]; then
        record 1 "unit" "$out"
        return
    fi

    local counts
    counts="$(php -r '
        $xml = simplexml_load_file($argv[1]);
        $suite = $xml->testsuite[0]; echo (int) $suite["tests"], " ", (int) $suite["failures"] + (int) $suite["errors"], " ", (int) $suite["skipped"];
    ' "$xml")"
    if [ -z "${counts:-}" ]; then
        record 1 "unit (unable to parse the JUnit report)" "$out"
        return
    fi
    read -r tests failures skipped_tests <<< "$counts"

    if [ "$failures" -gt 0 ] || [ "$tests" -eq 0 ]; then
        record 1 "unit ($tests tests, $failures failed)" "$out"
        return
    fi
    if [ "$skipped_tests" -gt 0 ] && [ "$STRICT" = "1" ]; then
        record 1 "unit ($tests tests, $skipped_tests skipped not allowed)" "$out"
        return
    fi

    passed=$((passed + 1))
    echo "ok - unit ($tests tests, $skipped_tests skipped)"
    skipped=$((skipped + skipped_tests))
}

run_markup()
{
    local file
    for file in "$ROOT"/tests/markup/*_test.sh; do
        [ -e "$file" ] || continue
        run_script bash "$file"
    done
}

run_integration()
{
    local file
    for file in "$ROOT"/tests/integration/*_test.sh; do
        [ -e "$file" ] || continue
        run_script bash "$file"
    done
}

run_browser()
{
    local file
    for file in "$ROOT"/tests/browser/*_test.sh; do
        [ -e "$file" ] || continue
        run_script bash "$file"
    done
    for file in "$ROOT"/tests/browser/*_test.php; do
        [ -e "$file" ] || continue
        run_script php "$file"
    done
}

run_legacy()
{
    local file
    for file in "$ROOT"/tests/legacy/*_test.php; do
        [ -e "$file" ] || continue
        run_script php "$file"
    done
}

[ "$#" -gt 0 ] || set -- unit

for group in "$@"; do
    case "$group" in
        unit) run_unit ;;
        legacy) run_legacy ;;
        markup) run_markup ;;
        integration) run_integration ;;
        browser) run_browser ;;
        all)
            run_unit
            run_legacy
            run_markup
            run_integration
            run_browser
            ;;
        *)
            echo "Unknown test group: $group" >&2
            exit 2
            ;;
    esac
done

echo
echo "Summary: passed $passed, failed $failed, skipped $skipped"
if [ "$failed" -gt 0 ]; then
    echo "Failed: ${failed_names[*]}"
    exit 1
fi
if [ "$STRICT" = "1" ] && [ "$skipped" -gt 0 ]; then
    echo "Skipped tests are not allowed in strict mode"
    exit 1
fi
exit 0
