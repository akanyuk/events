<?php
require_once __DIR__ . '/../../src/helpers/zip_security.inc.php';
class ReleaseFallback extends RuntimeException {}

$binary = getenv('SEVEN_ZIP') ?: (is_executable('/usr/local/bin/7zz') ? '/usr/local/bin/7zz' : '/usr/bin/7z');
if (!is_executable($binary)) {
    echo "SKIP: set SEVEN_ZIP to the 7zz executable.\n";
    exit;
}

function seven_check($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function seven_fixture(...$args) {
    global $binary;
    $process = proc_open(array_merge([$binary], $args), [
        0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'],
    ], $pipes);
    seven_check(proc_close($process) === 0, 'Cannot create test archive.');
}

function seven_expect_error($binary, $first, $dir, $expected) {
    try {
        release_seven_entries($binary, $first, $dir);
    } catch (RuntimeException $e) {
        seven_check(get_class($e) === $expected, basename($first) . ': ' . $e->getMessage());
        seven_check(substr($e->getMessage(), -1) === '.', 'Expected a complete message.');
        return;
    }
    throw new RuntimeException('Unexpected success: ' . $first);
}

$helper = __DIR__ . '/../../src/helpers/release_seven.inc.php';
seven_check(is_file($helper), 'Missing release archive reader.');
require_once $helper;
$cwd = getcwd();
$root = sys_get_temp_dir() . '/release seven ' . bin2hex(random_bytes(6));
mkdir($root, 0700);
chdir($root);
try {
    $start = microtime(true);
    try {
        iterator_to_array(release_seven_stdout([PHP_BINARY, '-r', 'sleep(10);'], $start + 0.1));
        throw new RuntimeException('Timeout not enforced.');
    } catch (ReleaseFallback $error) {
        seven_check(strpos($error->getMessage(), 'timed out') !== false && microtime(true) - $start < 3, 'Timeout must stop the child.');
    }
    $dir = $root . '/out';
    mkdir($dir);
    mkdir('data');
    $expected = ['data/a' => "abc\0", 'data/b.7z' => random_bytes(17001), 'data/empty' => ''];
    foreach ($expected as $name => $contents) {
        file_put_contents($name, $contents);
    }
    seven_fixture('a', 'input.7z', 'data');
    seven_fixture('a', '-v8k', 'split.7z', 'data');
    // Stored RAR 4, one file a.txt containing abc.
    file_put_contents('input.rar', base64_decode('UmFyIRoHAM+QcwAADQAAAAAAAACKfnQAgCUAAwAAAAMAAAACwkEkNQAAAAAUMAUAIAAAAGEudHh0YWJjxD17AEAHAA=='));
    foreach (['input.7z' => $expected, 'split.7z.001' => $expected, 'input.rar' => ['a.txt' => 'abc']] as $archive => $want) {
        $entries = release_seven_entries($binary, "$root/$archive", $dir);
        seven_check(count($entries) === count($want), 'Unexpected entry count: ' . $archive);
        foreach ($entries as [$name, $path]) {
            seven_check(dirname($path) === $dir && !is_link($path), 'Not a flat temporary file.');
            seven_check(isset($want[$name]) && file_get_contents($path) === $want[$name], 'Wrong contents: ' . $name);
            unset($want[$name]);
        }
    }
    unlink('split.7z.002');
    seven_fixture('a', '-psecret', 'encrypted.7z', 'data');
    file_put_contents('broken.7z', 'not an archive');
    foreach (['broken.7z', 'split.7z.001', 'encrypted.7z'] as $archive) {
        seven_expect_error($binary, "$root/$archive", $dir, ReleaseFallback::class);
    }
    seven_expect_error('/missing/7zz', "$root/input.7z", $dir, ReleaseFallback::class);
    symlink('data/a', 'link');
    seven_fixture('a', '-snl', 'link.7z', 'link');
    seven_expect_error($binary, "$root/link.7z", $dir, RuntimeException::class);
    // RAR5 hard link to a file named "0" (a falsey string in PHP).
    file_put_contents('hard.rar', base64_decode('UmFyIRoHAQDFGjMyAwEAABKVnjYRAgMGAAAAIAAAAWEFBQQAATAZsjo1AwUAAA=='));
    seven_expect_error($binary, "$root/hard.rar", $dir, RuntimeException::class);
    // RAR5 entry declaring 256 MiB + 1 byte.
    file_put_contents('large.rar', base64_decode('UmFyIRoHAQDFGjMyAwEAAFMpOisPAgMAAACBgICAASAAAAFhGbI6NQMFAAA='));
    seven_expect_error($binary, "$root/large.rar", $dir, ReleaseFallback::class);
    seven_expect_error($binary, "$root/input.7z", "$root/missing", RuntimeException::class);
    copy('input.7z', 'wrong.rar');
    seven_expect_error($binary, "$root/wrong.rar", $dir, ReleaseFallback::class);
    seven_fixture('rn', 'input.7z', 'data/a', '../bad');
    seven_expect_error($binary, "$root/input.7z", $dir, RuntimeException::class);
    mkdir('many');
    for ($i = 0; $i < 2000; ++$i) {
        touch("many/$i");
    }
    seven_fixture('a', 'many.7z', 'many');
    seven_expect_error($binary, "$root/many.7z", $dir, ReleaseFallback::class);
    echo "OK\n";
} finally {
    chdir($cwd);
    $iterator = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
    foreach (new RecursiveIteratorIterator($iterator, RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        $item->isLink() || !$item->isDir() ? unlink($item) : rmdir($item);
    }
    rmdir($root);
}
