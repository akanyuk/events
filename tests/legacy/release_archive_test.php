<?php
require_once __DIR__ . '/../../src/helpers/release_archive.inc.php';

$dir = sys_get_temp_dir() . '/release-test-' . bin2hex(random_bytes(6));
mkdir($dir, 0700);
$target = $dir . '/release.zip';
$binary = getenv('SEVEN_ZIP') ?: '/usr/local/bin/7zz';
$failures = 0;
function assert_same($name, $expected, $actual) {
    global $failures;
    if ($expected !== $actual) {
        echo 'not ok - ' . $name . ': ' . var_export($actual, true) . "\n";
        ++$failures;
    } else {
        echo "ok - $name\n";
    }
}
function attachment($name, $contents, $mime = 'application/octet-stream') {
    global $dir;
    $path = tempnam($dir, 'media');
    if (is_array($contents)) {
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($contents as $entry => $bytes) $zip->addFromString($entry, $bytes);
        $zip->close();
    } else {
        file_put_contents($path, $contents);
    }
    return ['basename' => $name, 'fullpath' => $path, 'mime_type' => $mime];
}
function contents($path) {
    $z = new ZipArchive();
    if ($z->open($path) !== true) throw new Exception('Invalid ZIP');
    $result = [];
    for ($i = 0; $i < $z->numFiles; ++$i) $result[$z->getNameIndex($i)] = $z->getFromIndex($i);
    $z->close();
    return $result;
}
function build_release($files, $bin = '/nonexistent/7zz') {
    global $target;
    return release_build($files, $target, $target, 'Comment', function () { return true; }, $bin);
}
try {
    $a = attachment('first.rar', ['readme.txt'=>'first', 'nested.7z'=>'unchanged']);
    $b = attachment('sources.zip', ['README.TXT'=>'second', 'src/main.c'=>'main']);
    assert_same('signature wins over extension', [], build_release([$a,$b]));
    assert_same('whole conflicting archive moves; nested archive stays intact', [
        'readme.txt'=>'first', 'nested.7z'=>'unchanged', 'sources/README.TXT'=>'second', 'sources/src/main.c'=>'main'
    ], contents($target));
    $old = file_get_contents($target);
    foreach ([attachment('bad.zip', ['../file'=>'bad']), ['basename'=>'missing','fullpath'=>$dir.'/missing']] as $invalid) {
        try {
            build_release([$a, $invalid]);
            assert_same('must fail', true, false);
        } catch (RuntimeException $e) {
            assert_same('previous ZIP survives fatal error', $old, file_get_contents($target));
        }
    }
    try {
        release_build([$a], $target, $target, '', function () { return false; });
        assert_same('stale work must not publish', true, false);
    } catch (RuntimeException $e) {
        assert_same('stale work cannot replace release', $old, file_get_contents($target));
    }
    $new = $dir . '/new.zip';
    try {
        release_build([$a], $new, $target, '', function () { return false; });
        assert_same('DB error must fail', true, false);
    } catch (RuntimeException $e) {
        assert_same('failed DB update rolls back new name', false, file_exists($new));
        assert_same('old file still available', $old, file_get_contents($target));
    }
    $warnings = build_release([attachment('file.rar','rar'),attachment('file.dat','zip','application/zip'),attachment('demo.7z.002','part')]);
    assert_same('missing binary, invalid MIME-detected ZIP and partial set', 3, count($warnings));
    assert_same('raw files replace previous archive on warning', ['file.rar'=>'rar','file.dat'=>'zip','demo.7z.002'=>'part'], contents($target));
    $collision = attachment('earlier.zip', ['demo.7z.001'=>'existing']);
    build_release([$collision, attachment('demo.7z.001','one'), attachment('demo.7z.002','two')]);
    assert_same('preserve volume names as a set', ['demo.7z.001'=>'existing','demo/demo.7z.001'=>'one','demo/demo.7z.002'=>'two'], contents($target));
    if (is_executable($binary)) {
        $rar = base64_decode('UmFyIRoHAM+QcwAADQAAAAAAAACKfnQAgCUAAwAAAAMAAAACwkEkNQAAAAAUMAUAIAAAAGEudHh0YWJjxD17AEAHAA==');
        $warnings = build_release([attachment('single.rar', $rar), attachment('single.r00', 'extra')], $binary);
        assert_same('extra volume warns', 1, count($warnings));
        assert_same('decoder must not silently skip a volume', ['single.rar'=>$rar, 'single.r00'=>'extra'], contents($target));
        $bytes = random_bytes(5000);
        file_put_contents($dir . '/demo.bin', $bytes);
        $proc = proc_open([$binary, 'a', '-v2k', 'test.7z', 'demo.bin'], [1=>['file','/dev/null','w']], $pipes, $dir);
        assert_same('create three volumes', 0, proc_close($proc));
        $parts = [];
        foreach (glob($dir.'/test.7z.*') as $path) $parts[] = attachment(basename($path),file_get_contents($path));
        assert_same('out-of-order volumes', [], build_release(array_reverse($parts), $binary));
        assert_same('multipart bytes', true, contents($target) === ['demo.bin'=>$bytes]);
        assert_same('unselected middle volume ignored', true, count(build_release([$parts[0],$parts[2]], $binary)) > 0);
        assert_same('only selected parts kept', ['test.7z.001','test.7z.003'], array_keys(contents($target)));
    } else echo "skip - set SEVEN_ZIP to test actual multipart extraction\n";
    release_build([$a], $new, $target, '', function () { return true; });
    assert_same('successful rename retires old path', false, file_exists($target));
    assert_same('new archive readable', 'first', contents($new)['readme.txt']);
} finally {
    foreach (glob($dir.'/*') as $file) unlink($file);
    rmdir($dir);
}
exit($failures ? 1 : 0);
