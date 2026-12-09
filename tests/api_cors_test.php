<?php
/**
 * Tests for the 53c CORS helpers.
 *
 * Run: php tests/api_cors_test.php
 */

$root = dirname(__DIR__);

$failures = 0;
$assertions = 0;

function assert_same(string $name, $expected, $actual): void {
    global $failures, $assertions;
    $assertions++;
    if ($expected === $actual) {
        echo "ok - $name\n";
    } else {
        $failures++;
        echo "not ok - $name\n";
        echo "    expected: " . var_export($expected, true) . "\n";
        echo "    actual:   " . var_export($actual, true) . "\n";
    }
}

require_once $root . '/src/helpers/api_cors.inc.php';

$allowed = array('https://53c.retroscene.org');

// Only the two 53c endpoints get CORS.
assert_same('get53c is a CORS endpoint', true, api_cors_endpoint('/api/competitions/get53c'));
assert_same('upload53c is a CORS endpoint', true, api_cors_endpoint('/api/competitions/upload53c'));
assert_same('other competition paths are not CORS endpoints', false, api_cors_endpoint('/api/competitions/list'));
assert_same('other API paths are not CORS endpoints', false, api_cors_endpoint('/api/events/upcoming-current'));
assert_same('main page is not a CORS endpoint', false, api_cors_endpoint('/'));

// Exact origin matching.
assert_same('exact origin is allowed', true, api_cors_origin_allowed('https://53c.retroscene.org', $allowed));
assert_same('trailing slash in request is ignored', true, api_cors_origin_allowed('https://53c.retroscene.org/', $allowed));
assert_same('trailing slash in config is ignored', true, api_cors_origin_allowed('https://53c.retroscene.org', array('https://53c.retroscene.org/')));
assert_same('foreign origin is rejected', false, api_cors_origin_allowed('https://evil.example', $allowed));
assert_same('plain http origin is rejected', false, api_cors_origin_allowed('http://53c.retroscene.org', $allowed));
assert_same('lookalike origin is rejected', false, api_cors_origin_allowed('https://53c.retroscene.org.evil.example', $allowed));
assert_same('empty origin is rejected', false, api_cors_origin_allowed('', $allowed));
assert_same('non-string entries are ignored', false, api_cors_origin_allowed('https://53c.retroscene.org', array(null, 42)));

// Headers.
$headers = api_cors_headers('https://53c.retroscene.org', $allowed);
assert_same('allowed origin gets ACAO', 'https://53c.retroscene.org', $headers['Access-Control-Allow-Origin'] ?? null);
assert_same('credentials are allowed', 'true', $headers['Access-Control-Allow-Credentials'] ?? null);
assert_same('wildcard is never sent', false, in_array('*', $headers, true));
assert_same('preflight methods include POST', true, strpos($headers['Access-Control-Allow-Methods'] ?? '', 'POST') !== false);
assert_same('preflight headers include Content-Type', true, strpos($headers['Access-Control-Allow-Headers'] ?? '', 'Content-Type') !== false);
assert_same('vary is set', 'Origin', $headers['Vary'] ?? null);

$headers = api_cors_headers('https://evil.example', $allowed);
assert_same('foreign origin gets no CORS headers', array(), $headers);

$headers = api_cors_headers('', $allowed);
assert_same('missing origin gets no CORS headers', array(), $headers);

$headers = api_cors_headers('https://staging.retroscene.org', array('https://53c.retroscene.org', 'https://staging.retroscene.org'));
assert_same('matched origin from a list is echoed', 'https://staging.retroscene.org', $headers['Access-Control-Allow-Origin'] ?? null);

echo "\n1..$assertions\n";
if ($failures) {
    echo "not ok - $failures of $assertions assertions failed\n";
    exit(1);
}

echo "ok - all $assertions assertions passed\n";
exit(0);
