<?php
/**
 * Tests for the admin users list managed-events helpers.
 *
 * Run: php tests/users_admin_events_test.php
 */

$root = dirname(dirname(__DIR__));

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

require_once $root . '/src/helpers/users_admin_events.inc.php';

// Grouping: total count, first five events in the given order, hidden flag.
$rows = array(
    array('user_id' => '1', 'title' => 'Event 6', 'is_hidden' => '0'),
    array('user_id' => '1', 'title' => 'Event 5', 'is_hidden' => '1'),
    array('user_id' => '1', 'title' => 'Event 4', 'is_hidden' => '0'),
    array('user_id' => '1', 'title' => 'Event 3', 'is_hidden' => '0'),
    array('user_id' => '1', 'title' => 'Event 2', 'is_hidden' => '0'),
    array('user_id' => '1', 'title' => 'Event 1', 'is_hidden' => '0'),
    array('user_id' => '2', 'title' => 'Only event', 'is_hidden' => '0'),
    array('user_id' => '0', 'title' => 'Orphan', 'is_hidden' => '0'),
);

$grouped = users_admin_managed_events_group($rows);
assert_same('only real user ids are grouped', array(1, 2), array_keys($grouped));
assert_same('total count includes events beyond the limit', 6, $grouped[1]['count']);
assert_same('at most five events are kept per user', 5, count($grouped[1]['events']));
assert_same('events keep the passed order', array('Event 6', 'Event 5', 'Event 4', 'Event 3', 'Event 2'), array_column($grouped[1]['events'], 'title'));
assert_same('hidden flag is normalized to bool', true, $grouped[1]['events'][1]['is_hidden']);
assert_same('visible event is not hidden', false, $grouped[1]['events'][0]['is_hidden']);
assert_same('single event user count', 1, $grouped[2]['count']);
assert_same('single event user list', array('Only event'), array_column($grouped[2]['events'], 'title'));

// Empty input.
assert_same('no rows produce no users', array(), users_admin_managed_events_group(array()));

// Tooltip: titles joined with <br>, hidden suffix.
$tooltip = users_admin_managed_events_tooltip(array(
    'count' => 2,
    'events' => array(
        array('title' => 'First event', 'is_hidden' => false),
        array('title' => 'Secret event', 'is_hidden' => true),
    ),
));
assert_same('tooltip joins titles with br', 'First event<br>Secret event (hidden)', $tooltip);

// Tooltip: exactly five events has no overflow line.
$five = array('count' => 5, 'events' => array());
for ($i = 1; $i <= 5; $i++) {
    $five['events'][] = array('title' => 'Event ' . $i, 'is_hidden' => false);
}
assert_same('five events have no overflow line', 'Event 1<br>Event 2<br>Event 3<br>Event 4<br>Event 5', users_admin_managed_events_tooltip($five));

// Tooltip: more than five events adds an English overflow line.
$eight = $five;
$eight['count'] = 8;
assert_same('overflow line reports the remaining count', 'Event 1<br>Event 2<br>Event 3<br>Event 4<br>Event 5<br>…and 3 more', users_admin_managed_events_tooltip($eight));

// Tooltip: titles are escaped for both the attribute and the html tooltip body.
$escaped = users_admin_managed_events_tooltip(array(
    'count' => 1,
    'events' => array(
        array('title' => '<b>"x" & \'y\'</b>', 'is_hidden' => false),
    ),
));
assert_same(
    'title is double-escaped',
    '&amp;lt;b&amp;gt;&amp;quot;x&amp;quot; &amp;amp; &amp;#039;y&amp;#039;&amp;lt;/b&amp;gt;',
    $escaped
);

// Tooltip: empty managed data produces an empty string.
assert_same('empty managed data produces empty tooltip', '', users_admin_managed_events_tooltip(array()));

echo "\n1..$assertions\n";
if ($failures) {
    echo "not ok - $failures of $assertions assertions failed\n";
    exit(1);
}

echo "ok - all $assertions assertions passed\n";
exit(0);
