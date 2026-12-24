<?php
/**
 * Unit tests for the stream admin-access request helper.
 *
 * Run: php tests/stream_admin_access_test.php
 */

require_once dirname(dirname(__DIR__)) . '/src/helpers/stream_admin_access.inc.php';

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

$body = '{"action":"access","alias":"dh2027winter","uid":42,"ts":1760000000}';
assert_same('canonical prefix', "stream-admin-access\n".$body, stream_admin_access_canonical($body));
assert_same('known signature', 'd23070bec4ae712065709c842c9aa917b708aae3e57ab5e411d67838b28495d7',
    stream_admin_access_sign($body, 'test-secret'));
assert_same('verify ok', true, stream_admin_access_verify($body,
    stream_admin_access_sign($body, 'test-secret'), 'test-secret', 1760000000));
assert_same('verify ttl boundary inclusive', true, stream_admin_access_verify($body,
    stream_admin_access_sign($body, 'test-secret'), 'test-secret', 1760000300));
assert_same('verify expired', false, stream_admin_access_verify($body,
    stream_admin_access_sign($body, 'test-secret'), 'test-secret', 1760000301));
assert_same('verify wrong secret', false, stream_admin_access_verify($body,
    stream_admin_access_sign($body, 'other'), 'test-secret', 1760000000));
assert_same('verify empty signature', false, stream_admin_access_verify($body, '', 'test-secret', 1760000000));
assert_same('verify uppercase signature', false, stream_admin_access_verify($body,
    strtoupper(stream_admin_access_sign($body, 'test-secret')), 'test-secret', 1760000000));
assert_same('verify malformed body', false, stream_admin_access_verify('not-json',
    stream_admin_access_sign('not-json', 'test-secret'), 'test-secret', 1760000000));
assert_same('verify missing ts', false, stream_admin_access_verify('{"action":"access"}',
    stream_admin_access_sign('{"action":"access"}', 'test-secret'), 'test-secret', 1760000000));

assert_same('allows a listed manager', true, stream_admin_access_allows(array(), array(5, 7), 7));
assert_same('allows the global events/manage permission', true,
    stream_admin_access_allows(array(array('module' => 'events', 'action' => 'manage')), array(), 9));
assert_same('denies a user who is not a manager', false,
    stream_admin_access_allows(array(array('module' => 'works', 'action' => 'manage')), array(5), 9));
assert_same('does not confuse an event id with a manager id', false,
    stream_admin_access_allows(array(), array(2, 10, 42, 99), 73));
assert_same('denies an unknown permission row', false,
    stream_admin_access_allows(array(array('module' => 'events', 'action' => 'admin')), array(), 9));
assert_same('denies an empty uid', false, stream_admin_access_allows(array(), array(0), 0));

echo "\n" . ($failures === 0 ? "all $assertions assertions passed\n" : "$failures of $assertions assertions failed\n");
exit($failures === 0 ? 0 : 1);
