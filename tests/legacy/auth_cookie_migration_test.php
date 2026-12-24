<?php
/**
 * Unit tests for the legacy auth cookie migration helpers.
 *
 * Run: php tests/auth_cookie_migration_test.php
 */

require_once dirname(dirname(__DIR__)) . '/src/helpers/auth_cookie_migration.inc.php';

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

// No cookie at all.
assert_same('empty header values', array(), auth_cookie_values('', 'e1703'));
assert_same('empty header effective', null, auth_cookie_effective_value('', 'e1703'));
assert_same('empty header not pending', false, auth_cookie_migration_pending('', 'e1703'));

// A single cookie - nothing to migrate.
assert_same('single value list', array('USER'), auth_cookie_values('e1703=USER', 'e1703'));
assert_same('single value effective', 'USER', auth_cookie_effective_value('e1703=USER', 'e1703'));
assert_same('single value not pending', false, auth_cookie_migration_pending('e1703=USER', 'e1703'));

// Legacy host-scoped cookie first, host-only cookie last: the latter wins.
$duplicate = 'e1703=LEGACY; e1703=HOSTONLY';
assert_same('duplicate values list', array('LEGACY', 'HOSTONLY'), auth_cookie_values($duplicate, 'e1703'));
assert_same('duplicate effective is last', 'HOSTONLY', auth_cookie_effective_value($duplicate, 'e1703'));
assert_same('duplicate pending', true, auth_cookie_migration_pending($duplicate, 'e1703'));
assert_same('three duplicates effective is last', 'C',
    auth_cookie_effective_value('e1703=A; e1703=B; e1703=C', 'e1703'));

// No whitespace after the separator.
assert_same('compact header effective', 'HOSTONLY',
    auth_cookie_effective_value('e1703=LEGACY;e1703=HOSTONLY', 'e1703'));

// The value is not confused with a similar name.
assert_same('suffix name ignored', array('USER'),
    auth_cookie_values('e1703_lang=English; e1703=USER', 'e1703'));
assert_same('prefix name ignored', array(), auth_cookie_values('xe1703=USER', 'e1703'));
assert_same('longer name ignored', array(), auth_cookie_values('e17030=USER', 'e1703'));

// Values are decoded like PHP decodes them: '%2B' -> '+', literal '+' stays.
assert_same('encoded plus decoded', 'a+b',
    auth_cookie_effective_value('e1703=a%2Bb', 'e1703'));
assert_same('literal plus kept', 'a+b',
    auth_cookie_effective_value('e1703=a+b', 'e1703'));
assert_same('base64 value decoded', 'dXNlcjI=|hash+/=',
    auth_cookie_effective_value('e1703=dXNlcjI%3D%7Chash%2B%2F%3D', 'e1703'));

// The empty guest value must still count as a cookie.
assert_same('empty value duplicate pending', true,
    auth_cookie_migration_pending('e1703=; e1703=HOSTONLY', 'e1703'));
assert_same('empty value duplicate effective', 'HOSTONLY',
    auth_cookie_effective_value('e1703=; e1703=HOSTONLY', 'e1703'));

// Other cookies around the auth cookie do not interfere.
assert_same('surrounding cookies', 'HOSTONLY', auth_cookie_effective_value(
    'e1703_lang=English; e1703=LEGACY; theme=dark; e1703=HOSTONLY; votekey-73=abc', 'e1703'));

$summary = $assertions . ' assertions, ' . $failures . ' failures';
echo "# $summary\n";
exit($failures ? 1 : 0);
