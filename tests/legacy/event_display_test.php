<?php
/**
 * Unit tests for the public event page helpers.
 *
 * Run: php tests/event_display_test.php
 */

require_once dirname(dirname(__DIR__)) . '/src/helpers/event_display.inc.php';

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

$now = [
    'reception_status' => ['now' => true, 'future' => false, 'past' => false, 'desc' => 'Reception now'],
    'reception_from' => 100,
    'reception_to' => 200,
    'voting_status' => ['now' => false, 'future' => true, 'past' => false, 'desc' => '+2 days'],
    'voting_from' => 300,
    'voting_to' => 400,
];
assert_same('both phases have rows', [
    ['type' => 'reception', 'phase' => 'now', 'from' => 100, 'to' => 200, 'desc' => 'Reception now'],
    ['type' => 'voting', 'phase' => 'future', 'from' => 300, 'to' => 400, 'desc' => '+2 days'],
], compo_schedule_rows($now));

$past = [
    'reception_status' => ['now' => false, 'future' => false, 'past' => true, 'desc' => ''],
    'reception_from' => 10,
    'reception_to' => 20,
    'voting_status' => ['now' => false, 'future' => false, 'past' => false, 'newer' => true, 'desc' => '-'],
    'voting_from' => 0,
    'voting_to' => 0,
];
assert_same('past reception only', [
    ['type' => 'reception', 'phase' => 'past', 'from' => 10, 'to' => 20, 'desc' => ''],
], compo_schedule_rows($past));

$empty = [
    'reception_status' => ['now' => false, 'future' => false, 'past' => false, 'newer' => true, 'desc' => '-'],
    'reception_from' => 0,
    'reception_to' => 0,
    'voting_status' => ['now' => false, 'future' => false, 'past' => false, 'newer' => true, 'desc' => '-'],
    'voting_from' => 0,
    'voting_to' => 0,
];
assert_same('no dates gives no rows', [], compo_schedule_rows($empty));

echo "\n$assertions assertions, $failures failures\n";
exit($failures ? 1 : 0);
