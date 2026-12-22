<?php
/**
 * Regression tests for the Medium-severity security fixes (M1, M2, M3, M9, M10).
 *
 * Run: php tests/security_medium_test.php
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

// M1: comments require an open phase and a visible work.
assert_source_contains(
    'comments module checks the competition phase',
    'private function commentsAvailable(',
    'src/modules/works_comments.php'
);
assert_source_contains(
    'workComments checks the phase before listing',
    'if (!$this->commentsAvailable($CWorks->record))',
    'src/modules/works_comments.php'
);
assert_source_not_contains(
    'permission branch no longer trusts an empty POST body',
    "empty(\$_POST) || !isset(\$_POST['work_id'])",
    'src/nfw_extended.php'
);

// M2: search uses display_title (author hidden during voting).
assert_source_contains(
    'search uses display_title',
    "\$work['display_title']",
    'src/templates/works/search.tpl'
);

// M3: release repacking validates entry names and limits.
$zipHelper = $root . '/src/helpers/zip_security.inc.php';
assert_same('zip security helper exists', true, file_exists($zipHelper));
if (file_exists($zipHelper)) {
    require_once $zipHelper;
    assert_same('accepts a nested file', 'demo/data/file.bin', zip_safe_entry_name('demo/data/file.bin'));
    assert_same('normalizes backslashes', 'demo/file.bin', zip_safe_entry_name('demo\\file.bin'));
    assert_same('rejects traversal', null, zip_safe_entry_name('../../shell.php'));
    assert_same('rejects traversal after backslash normalization', null, zip_safe_entry_name('a\\..\\shell.php'));
    assert_same('rejects absolute path', null, zip_safe_entry_name('/etc/passwd'));
    assert_same('rejects a drive letter', null, zip_safe_entry_name('C:\\windows\\x'));
    assert_same('rejects an empty name', null, zip_safe_entry_name(''));
    assert_same('allows a small archive', false, zip_archive_exceeds_limits(10, 1024));
    assert_same('rejects too many entries', true, zip_archive_exceeds_limits(5000, 1024));
    assert_same('rejects too much uncompressed data', true, zip_archive_exceeds_limits(10, 1024 * 1024 * 1024));

    // M3: release repacking streams entries through temporary files instead of
    // loading the whole entry into memory.
    $sourceZip = tempnam(sys_get_temp_dir(), 'zip_src_');
    $destTmp = tempnam(sys_get_temp_dir(), 'zip_dst_');
    $bigEntry = str_repeat('0123456789abcdef', 12500); // 200000 bytes, several chunks
    $zipFixture = new ZipArchive();
    $zipFixture->open($sourceZip, ZipArchive::OVERWRITE | ZipArchive::CREATE);
    $zipFixture->addFromString('data/big.bin', $bigEntry);
    $zipFixture->addFromString('empty.txt', '');
    $zipFixture->close();

    $readEntry = function ($entryName, $declaredSize, $onChunk = null, $outPath = null) use ($sourceZip) {
        $handle = zip_open($sourceZip);
        if (!$handle) {
            return false;
        }
        $result = false;
        while ($entry = zip_read($handle)) {
            if (zip_entry_name($entry) !== $entryName) {
                continue;
            }
            if (zip_entry_open($handle, $entry, 'r')) {
                $result = zip_stream_entry_to_file($handle, $entry, $outPath, $declaredSize, $onChunk);
                zip_entry_close($entry);
            }
            break;
        }
        zip_close($handle);
        return $result;
    };

    $written = $readEntry('data/big.bin', strlen($bigEntry), null, $destTmp);
    assert_same('streams a multi-chunk entry', strlen($bigEntry), $written);
    assert_same('streamed entry content matches', $bigEntry, file_get_contents($destTmp));
    assert_same('streams an empty entry', 0, $readEntry('empty.txt', 0, null, $destTmp));
    assert_same('fails when entry is shorter than declared', false, $readEntry('data/big.bin', strlen($bigEntry) + 1, null, $destTmp));
    $abortedByCallback = $readEntry('data/big.bin', strlen($bigEntry), function ($bytes) {
        return $bytes < 65536;
    }, $destTmp);
    assert_same('stops streaming when the limit callback aborts', false, $abortedByCallback);

    @unlink($sourceZip);
    @unlink($destTmp);
}
assert_source_contains(
    'release repack sanitizes entry names',
    'zip_safe_entry_name(',
    'src/modules/works_media.php'
);
assert_source_contains(
    'release repack enforces size limits',
    'zip_archive_exceeds_limits(',
    'src/modules/works_media.php'
);
assert_source_contains(
    'release repack streams zip entries through temp files',
    'zip_stream_entry_to_file(',
    'src/modules/works_media.php'
);
assert_source_not_contains(
    'release repack does not load zip entries into memory',
    'zip_entry_read($zip_entry, $entrySize)',
    'src/modules/works_media.php'
);

// M9: competitions update must not accept event_id from the request.
assert_source_contains(
    'competition update excludes event_id',
    "unset(\$attributes['event_id'])",
    'src/modules/competitions.php'
);

// M10: no reflected credentialed CORS on public API.
assert_source_not_contains(
    'public API does not reflect Origin',
    "header('Access-Control-Allow-Origin: ' . \$_SERVER['HTTP_ORIGIN'])",
    'src/controlers/api.php'
);

echo "\n1..$assertions\n";
if ($failures) {
    echo "not ok - $failures of $assertions assertions failed\n";
    exit(1);
}

echo "ok - all $assertions assertions passed\n";
exit(0);
