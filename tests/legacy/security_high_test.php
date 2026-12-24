<?php
/**
 * Regression tests for the High-severity application security fixes.
 *
 * Run: php tests/security_high_test.php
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

function assert_source_not_contains(string $name, string $needle, string $file): void {
    global $root;
    $source = file_exists($root . '/' . $file) ? file_get_contents($root . '/' . $file) : '';
    assert_same($name, false, strpos($source, $needle) !== false);
}

// H1: upload_work must whitelist author fields and force the initial status.
assert_source_contains(
    'upload_work whitelists author fields',
    "array('competition_id', 'title', 'author', 'platform', 'format', 'author_note')",
    'src/controlers/cabinet.php'
);
assert_source_contains(
    'upload_work forces the unchecked status',
    'WORKS_STATUS_UNCHECKED',
    'src/controlers/cabinet.php'
);
assert_source_contains(
    'status_reason is escaped in the admin work form',
    'htmlspecialchars($Module->record[\'status_reason\'])',
    'src/templates/works/admin/update.tpl'
);

// H2: page titles and breadcrumbs are escaped.
assert_source_contains(
    'public layout escapes the page title',
    'htmlspecialchars($page_title ?? $page[\'title\'])',
    'src/templates/main.tpl'
);
assert_source_contains(
    'admin layout escapes the page title',
    'htmlspecialchars($page_title ?? $page[\'title\'])',
    'src/templates/admin.tpl'
);
assert_source_contains(
    'admin breadcrumbs are escaped',
    'htmlspecialchars($b[\'desc\'])',
    'src/templates/admin.tpl'
);

// H3: uploaded_by names are escaped in the admin media list.
assert_source_contains(
    'media list template escapes posted_username',
    'htmlspecialchars($record[\'posted_username\'])',
    'src/templates/media/_admin_works_media.tpl'
);
assert_source_contains(
    'media list JS escapes posted_username',
    'escapeHtml(data[\'posted_username\'])',
    'src/templates/media/_admin_works_media.js.tpl'
);

// H4/H5: admin event/timeline templates.
assert_source_contains(
    'events admin list escapes alias',
    'htmlspecialchars($e[\'alias\'])',
    'src/templates/events/admin/admin.tpl'
);
assert_source_contains(
    'events admin form escapes option values',
    'htmlspecialchars($v[$key])',
    'src/templates/events/admin/update.tpl'
);
assert_source_contains(
    'events results textarea escapes work titles',
    'htmlspecialchars($desc)',
    'src/templates/events/admin/update.results.txt.tpl'
);
assert_source_contains(
    'votelist escapes request header',
    'htmlspecialchars($request[\'header\'])',
    'src/templates/events/admin/update.votelist.tpl'
);
assert_source_contains(
    'force-render is whitelisted',
    "array('votelist', 'results.txt')",
    'src/templates/events/admin/update.tpl'
);
assert_source_contains(
    'timeline admin escapes description',
    'escapeHtml(description)',
    'src/templates/timeline/admin/admin.tpl'
);

// H6: search page escaping.
assert_source_contains(
    'search input value is escaped',
    'htmlspecialchars($searchString',
    'src/templates/works/search.tpl'
);
assert_source_contains(
    'search url is escaped',
    'htmlspecialchars($url',
    'src/templates/works/search.tpl'
);
assert_source_contains(
    'search paging encodes the query',
    'urlencode($searchString)',
    'src/controlers/works.php'
);

// H7: login redirect is JSON encoded and constrained to a local path.
assert_source_contains(
    'login redirect is JSON encoded',
    'json_encode($redirect)',
    'vendor/akanyuk/nfw/templates/login.tpl'
);
assert_source_contains(
    'login redirect is validated as a local path',
    'nfw_safe_local_path(',
    'vendor/akanyuk/nfw/templates/login.tpl'
);

// H9: SceneID TLS verification is enabled.
assert_source_not_contains(
    'SceneID stream context verifies peers',
    "'verify_peer' => false",
    'src/helpers/sceneid3.inc.php'
);
assert_source_not_contains(
    'SceneID curl verifies the peer',
    'CURLOPT_SSL_VERIFYPEER, false',
    'src/helpers/sceneid3.inc.php'
);

// H10: configured site URL is used instead of the Host header.
assert_source_contains(
    'application config defines site_url',
    "'site_url' => 'https://events.retroscene.org'",
    'src/configs/config.php'
);

// H12: timeline positions are generated, not taken from array keys.
assert_source_contains(
    'timeline uses a generated position',
    '$pos',
    'src/modules/timeline.php'
);
assert_source_not_contains(
    'timeline does not insert the request array key',
    '$key,',
    'src/modules/timeline.php'
);

// H13: managers no longer get the global users/logs modules.
assert_source_not_contains(
    'manager allowlist no longer includes users',
    "'users' => array('admin', 'ip2geo')",
    'src/nfw_extended.php'
);
assert_source_not_contains(
    'manager allowlist no longer includes view_logs',
    "'view_logs' => array('admin', 'export')",
    'src/nfw_extended.php'
);

// H14: centralized same-origin checks exist.
assert_source_contains(
    'CSRF guard is wired into NFWX',
    'enforceCsrfRequest',
    'src/nfw_extended.php'
);

// H15: platform options are JSON encoded in the cabinet form.
assert_source_contains(
    'cabinet platform JS uses json_encode',
    "json_encode(array('title' => \$platform))",
    'src/templates/works/cabinet/add.tpl'
);

// H16: cabinet JSON actions are blocked for guests and checked for ownership.
assert_source_contains(
    'cabinet checks ownership of work activity',
    "check_manage_event",
    'src/controlers/cabinet.php'
);

echo "\n1..$assertions\n";
if ($failures) {
    echo "not ok - $failures of $assertions assertions failed\n";
    exit(1);
}

echo "ok - all $assertions assertions passed\n";
exit(0);
