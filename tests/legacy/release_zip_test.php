<?php
require_once __DIR__ . '/../../src/helpers/zip_security.inc.php';
class ReleaseFallback extends RuntimeException {}

function check_zip(bool $condition, string $message): void {
    if (!$condition) {
        throw new LogicException($message);
    }
}

function make_zip(string $path, callable $fill): void {
    $zip = new ZipArchive();
    check_zip($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'Create ZIP');
    $fill($zip);
    check_zip($zip->close(), 'Close ZIP');
}

function expect_zip_error(string $case, string $path, string $dir, string $expected): void {
    try {
        release_zip_entries($path, $dir);
    } catch (RuntimeException $e) {
        check_zip(get_class($e) === $expected, $case . ': ' . $e);
        check_zip(substr($e->getMessage(), -1) === '.' && strpos($e->getMessage(), 'Included as-is') === false, $case);
        return;
    }
    throw new LogicException('Expected ' . $expected . ': ' . $case);
}

$dir = realpath(sys_get_temp_dir()) . '/release_zip_' . bin2hex(random_bytes(8));
check_zip(mkdir($dir, 0700), 'Create test directory');
$path = $dir . '/upload.zip';
try {
    make_zip($path, function (ZipArchive $zip) {
        $zip->addFromString('nested.txt', 'nested');
    });
    $nested = file_get_contents($path);
    $payload = str_repeat("binary\0", 30000);
    make_zip($path, function (ZipArchive $zip) use ($nested, $payload) {
        $zip->addEmptyDir('folder');
        $zip->addFromString('folder\\./file.bin', $payload);
        $zip->addFromString('folder/nested.zip', $nested);
        $zip->addFromString('empty', '');
    });
    $helper = __DIR__ . '/../../src/helpers/release_zip.inc.php';
    check_zip(is_file($helper), 'Missing release ZIP reader');
    require_once $helper;
    $entries = release_zip_entries($path, $dir);
    check_zip(array_column($entries, 0) === ['folder/file.bin', 'folder/nested.zip', 'empty'], 'Normalized file names only');
    foreach ([$payload, $nested, ''] as $i => $contents) {
        $tmp = $entries[$i][1];
        check_zip(dirname($tmp) === $dir && is_file($tmp) && file_get_contents($tmp) === $contents, 'Flat temporary files with exact contents');
    }
    expect_zip_error('Missing destination', $path, $dir . '/missing', RuntimeException::class);

    foreach (['../escape', '/absolute/'] as $name) {
        make_zip($path, function (ZipArchive $zip) use ($name) {
            $zip->addFromString($name, '');
        });
        expect_zip_error('Unsafe path', $path, $dir, RuntimeException::class);
    }
    make_zip($path, function (ZipArchive $zip) {
        $zip->addFromString('link', 'target');
        check_zip($zip->setExternalAttributesIndex(0, ZipArchive::OPSYS_UNIX, 0120777 << 16), 'Create symbolic link');
    });
    expect_zip_error('Symbolic link', $path, $dir, RuntimeException::class);

    make_zip($path, function (ZipArchive $zip) {
        $zip->addFromString('secret', 'password protected');
        check_zip($zip->setEncryptionIndex(0, ZipArchive::EM_AES_256, 'password'), 'Encrypt ZIP');
    });
    expect_zip_error('Encrypted file', $path, $dir, ReleaseFallback::class);
    make_zip($path, function (ZipArchive $zip) {
        $zip->addFromString('secret', 'password protected');
        $zip->setEncryptionIndex(0, ZipArchive::EM_AES_256, 'password');
        $zip->addFromString('../unsafe', 'must be rejected');
    });
    expect_zip_error('Unsafe path after encrypted entry', $path, $dir, RuntimeException::class);
    make_zip($path, function (ZipArchive $zip) {
        $zip->addEmptyDir('folder');
    });
    expect_zip_error('No regular files', $path, $dir, ReleaseFallback::class);
    make_zip($path, function (ZipArchive $zip) {
        $zip->addFromString('file', 'data');
        for ($i = 0; $i < 2000; $i++) {
            $zip->addEmptyDir('dir' . $i);
        }
    });
    expect_zip_error('Directories count towards entry limit', $path, $dir, ReleaseFallback::class);

    make_zip($path, function (ZipArchive $zip) {
        $zip->addFromString('file', 'original');
        $zip->setCompressionIndex(0, ZipArchive::CM_STORE);
    });
    $bytes = file_get_contents($path);
    $central = strpos($bytes, "PK\x01\x02");
    foreach (['Unsupported method' => [8, 10, pack('v', 65534)], 'Oversized' => [22, 24, pack('V', 268435457)]] as $case => [$localOffset, $centralOffset, $field]) {
        $modified = substr_replace($bytes, $field, $localOffset, strlen($field));
        file_put_contents($path, substr_replace($modified, $field, $central + $centralOffset, strlen($field)));
        expect_zip_error($case, $path, $dir, ReleaseFallback::class);
    }
    file_put_contents($path, str_replace('original', 'modified', $bytes));
    expect_zip_error('Bad CRC', $path, $dir, ReleaseFallback::class);
    file_put_contents($path, 'not a zip');
    expect_zip_error('Broken ZIP', $path, $dir, ReleaseFallback::class);
    echo "ok - release ZIP reader\n";
} finally {
    foreach (glob($dir . '/*') as $file) {
        unlink($file);
    }
    rmdir($dir);
}
