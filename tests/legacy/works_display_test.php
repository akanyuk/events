<?php
/**
 * Unit tests for public works display helpers.
 *
 * Run: php tests/works_display_test.php
 */

require_once dirname(dirname(__DIR__)) . '/src/helpers/works_display.inc.php';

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

assert_same('out of compo status', true, works_is_out_of_compo(['status' => 4]));
assert_same('out of compo status as string', true, works_is_out_of_compo(['status' => '4']));
assert_same('voting work is not out of compo', false, works_is_out_of_compo(['status' => 1]));
assert_same('missing status is not out of compo', false, works_is_out_of_compo([]));

assert_same('voting status can vote', true, works_can_vote(['status_info' => ['voting' => true]]));
assert_same('out of compo cannot vote', false, works_can_vote(['status_info' => ['voting' => false]]));
assert_same('missing status info cannot vote', false, works_can_vote([]));

$items = works_voting_display_items(
    [['id' => 10, 'title' => 'A'], ['id' => 11, 'title' => 'B']],
    [['id' => 20, 'title' => 'X'], ['id' => 21, 'title' => 'Y']]
);
assert_same('voting items count', 4, count($items));
assert_same('voting item order', [10, 11, 20, 21], array_column(array_column($items, 'work'), 'id'));
assert_same('voting numbering', [1, 2, null, null], array_column($items, 'display_position'));
assert_same('out of compo flags', [false, false, true, true], array_column($items, 'out_of_compo'));

$onlyOut = works_voting_display_items([], [['id' => 30]]);
assert_same('out of compo without voting works', 1, count($onlyOut));
assert_same('out of compo without voting works has no number', null, $onlyOut[0]['display_position']);

$release = works_release_display_items([
    ['id' => 1, 'status' => 1, 'place' => 1],
    ['id' => 2, 'status' => 4, 'place' => 2],
    ['id' => 3, 'status' => 1, 'place' => 3],
    ['id' => 4, 'status' => 4, 'place' => 0],
]);
assert_same('release order puts out of compo last', [1, 3, 2, 4], array_column($release, 'id'));

$alreadyLast = works_release_display_items([
    ['id' => 1, 'status' => 1],
    ['id' => 2, 'status' => 4],
]);
assert_same('release partition is stable', [1, 2], array_column($alreadyLast, 'id'));

echo "\n$assertions assertions, $failures failures\n";
exit($failures ? 1 : 0);
