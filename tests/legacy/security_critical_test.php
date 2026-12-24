<?php
/**
 * Regression tests for the critical security fixes.
 *
 * Run: php tests/security_critical_test.php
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

function assert_source_contains(string $name, string $needle, string $file): void {
    global $root;
    $source = file_exists($root . '/' . $file) ? file_get_contents($root . '/' . $file) : '';
    assert_same($name, true, strpos($source, $needle) !== false);
}

// --- C1: workID from the URL must never reach SQL raw -----------------------
assert_source_contains(
    'main.php casts the work id segment to int',
    'intval($pathParts[3])',
    'src/controlers/main.php'
);
assert_source_contains(
    'works::getRecords casts work_id filter values to int',
    "implode(',', array_map('intval', \$filter['work_id']))",
    'src/modules/works.php'
);

// --- C2: admin add_vote: int keys and manager-only access ------------------
assert_source_contains(
    'vote::actionAdminAddVote casts the votes array key to int',
    '$workID = intval($workID);',
    'src/modules/vote.php'
);
assert_source_contains(
    'vote::actionAdminAddVote checks event management rights',
    "checkPermissions('check_manage_event'",
    'src/modules/vote.php'
);

// --- C3: results filename must reject path traversal ----------------------
$helperPath = $root . '/src/helpers/event_results_file.inc.php';
assert_same('results filename helper exists', true, file_exists($helperPath));
if (file_exists($helperPath)) {
    require_once $helperPath;

    assert_same('accepts a plain file name', 'results.txt', event_results_filename('results.txt'));
    assert_same('accepts dash underscore and dots', 'a-b_c.1.txt', event_results_filename('a-b_c.1.txt'));
    assert_same('rejects traversal with ..', null, event_results_filename('../../shell.php'));
    assert_same('rejects absolute path', null, event_results_filename('/etc/passwd'));
    assert_same('rejects backslash path', null, event_results_filename('..\\shell.php'));
    assert_same('rejects dot-dot', null, event_results_filename('..'));
    assert_same('rejects empty value', null, event_results_filename(''));
    assert_same('rejects overlong value', null, event_results_filename(str_repeat('a', 65)));
    assert_same('rejects html payload', null, event_results_filename('x"><script>.txt'));
}

assert_source_contains(
    'events.php uses the results filename helper',
    'event_results_filename(',
    'src/modules/events.php'
);
assert_source_contains(
    'events.php validates the alias used in the files path',
    "preg_match('/\\A[A-Za-z0-9_-]{1,32}\\z/'",
    'src/modules/events.php'
);

echo "\n1..$assertions\n";
if ($failures) {
    echo "not ok - $failures of $assertions assertions failed\n";
    exit(1);
}

echo "ok - all $assertions assertions passed\n";
exit(0);
