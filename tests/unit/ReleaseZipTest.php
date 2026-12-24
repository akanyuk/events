<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/zip_security.inc.php';
require_once SRC_ROOT . '/helpers/release_zip.inc.php';

/**
 * Unit tests for the release ZIP reader.
 */
class ReleaseZipTest extends TestCase
{
    private function makeZip(string $path, callable $fill): void
    {
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'Create ZIP');
        $fill($zip);
        $this->assertTrue($zip->close(), 'Close ZIP');
    }

    private function expectZipError(string $case, string $path, string $dir, string $expected): void
    {
        try {
            release_zip_entries($path, $dir);
        } catch (RuntimeException $e) {
            $this->assertSame($expected, get_class($e), $case . ': ' . $e->getMessage());
            $this->assertTrue(
                substr($e->getMessage(), -1) === '.' && strpos($e->getMessage(), 'Included as-is') === false,
                $case
            );
            return;
        }
        $this->fail('Expected ' . $expected . ': ' . $case);
    }

    public function testReadsNestedZipIntoFlatTemporaryFiles(): void
    {
        $dir = $this->tmpDir();
        $path = $dir . '/upload.zip';

        $this->makeZip($path, function (ZipArchive $zip) {
            $zip->addFromString('nested.txt', 'nested');
        });
        $nested = file_get_contents($path);
        $payload = str_repeat("binary\0", 30000);
        $this->makeZip($path, function (ZipArchive $zip) use ($nested, $payload) {
            $zip->addEmptyDir('folder');
            $zip->addFromString('folder\\./file.bin', $payload);
            $zip->addFromString('folder/nested.zip', $nested);
            $zip->addFromString('empty', '');
        });

        $this->assertFileExists(SRC_ROOT . '/helpers/release_zip.inc.php', 'Missing release ZIP reader');
        $entries = release_zip_entries($path, $dir);
        $this->assertSame(['folder/file.bin', 'folder/nested.zip', 'empty'], array_column($entries, 0), 'Normalized file names only');
        foreach ([$payload, $nested, ''] as $i => $contents) {
            $tmp = $entries[$i][1];
            $this->assertTrue(
                dirname($tmp) === $dir && is_file($tmp) && file_get_contents($tmp) === $contents,
                'Flat temporary files with exact contents'
            );
        }
        $this->expectZipError('Missing destination', $path, $dir . '/missing', RuntimeException::class);
    }

    public function testRejectsUnsafePaths(): void
    {
        $dir = $this->tmpDir();
        $path = $dir . '/upload.zip';

        foreach (['../escape', '/absolute/'] as $name) {
            $this->makeZip($path, function (ZipArchive $zip) use ($name) {
                $zip->addFromString($name, '');
            });
            $this->expectZipError('Unsafe path', $path, $dir, RuntimeException::class);
        }
    }

    public function testRejectsSymbolicLink(): void
    {
        $dir = $this->tmpDir();
        $path = $dir . '/upload.zip';

        $this->makeZip($path, function (ZipArchive $zip) {
            $zip->addFromString('link', 'target');
            $this->assertTrue(
                $zip->setExternalAttributesIndex(0, ZipArchive::OPSYS_UNIX, 0120777 << 16),
                'Create symbolic link'
            );
        });
        $this->expectZipError('Symbolic link', $path, $dir, RuntimeException::class);
    }

    public function testRejectsEncryptedEntries(): void
    {
        $dir = $this->tmpDir();
        $path = $dir . '/upload.zip';

        $this->makeZip($path, function (ZipArchive $zip) {
            $zip->addFromString('secret', 'password protected');
            $this->assertTrue($zip->setEncryptionIndex(0, ZipArchive::EM_AES_256, 'password'), 'Encrypt ZIP');
        });
        $this->expectZipError('Encrypted file', $path, $dir, ReleaseFallback::class);

        $this->makeZip($path, function (ZipArchive $zip) {
            $zip->addFromString('secret', 'password protected');
            $zip->setEncryptionIndex(0, ZipArchive::EM_AES_256, 'password');
            $zip->addFromString('../unsafe', 'must be rejected');
        });
        $this->expectZipError('Unsafe path after encrypted entry', $path, $dir, RuntimeException::class);
    }

    public function testRejectsDirectoriesOnlyAndEntryLimit(): void
    {
        $dir = $this->tmpDir();
        $path = $dir . '/upload.zip';

        $this->makeZip($path, function (ZipArchive $zip) {
            $zip->addEmptyDir('folder');
        });
        $this->expectZipError('No regular files', $path, $dir, ReleaseFallback::class);

        $this->makeZip($path, function (ZipArchive $zip) {
            $zip->addFromString('file', 'data');
            for ($i = 0; $i < 2000; $i++) {
                $zip->addEmptyDir('dir' . $i);
            }
        });
        $this->expectZipError('Directories count towards entry limit', $path, $dir, ReleaseFallback::class);
    }

    public function testRejectsCorruptedHeadersAndChecksums(): void
    {
        $dir = $this->tmpDir();
        $path = $dir . '/upload.zip';

        $this->makeZip($path, function (ZipArchive $zip) {
            $zip->addFromString('file', 'original');
            $zip->setCompressionIndex(0, ZipArchive::CM_STORE);
        });
        $bytes = file_get_contents($path);
        $central = strpos($bytes, "PK\x01\x02");
        foreach (['Unsupported method' => [8, 10, pack('v', 65534)], 'Oversized' => [22, 24, pack('V', 268435457)]] as $case => [$localOffset, $centralOffset, $field]) {
            $modified = substr_replace($bytes, $field, $localOffset, strlen($field));
            file_put_contents($path, substr_replace($modified, $field, $central + $centralOffset, strlen($field)));
            $this->expectZipError($case, $path, $dir, ReleaseFallback::class);
        }
        file_put_contents($path, str_replace('original', 'modified', $bytes));
        $this->expectZipError('Bad CRC', $path, $dir, ReleaseFallback::class);
        file_put_contents($path, 'not a zip');
        $this->expectZipError('Broken ZIP', $path, $dir, ReleaseFallback::class);
    }
}
