<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/release_archive.inc.php';

/**
 * Unit tests for release archive building.
 *
 * Multipart extraction requires a 7-Zip executable (SEVEN_ZIP or 7zz/7z).
 */
class ReleaseArchiveTest extends TestCase
{
    /** @var string */
    private $dir;
    /** @var string */
    private $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = $this->tmpDir();
        $this->target = $this->dir . '/release.zip';
    }

    private function attachment(string $name, $contents, string $mime = 'application/octet-stream'): array
    {
        $path = tempnam($this->dir, 'media');
        if (is_array($contents)) {
            $zip = new ZipArchive();
            $zip->open($path, ZipArchive::OVERWRITE);
            foreach ($contents as $entry => $bytes) {
                $zip->addFromString($entry, $bytes);
            }
            $zip->close();
        } else {
            file_put_contents($path, $contents);
        }
        return ['basename' => $name, 'fullpath' => $path, 'mime_type' => $mime];
    }

    private function contents(string $path): array
    {
        $z = new ZipArchive();
        if ($z->open($path) !== true) {
            throw new Exception('Invalid ZIP');
        }
        $result = [];
        for ($i = 0; $i < $z->numFiles; ++$i) {
            $result[$z->getNameIndex($i)] = $z->getFromIndex($i);
        }
        $z->close();
        return $result;
    }

    private function buildRelease(array $files, string $bin = '/nonexistent/7zz'): array
    {
        return release_build($files, $this->target, $this->target, 'Comment', function () {
            return true;
        }, $bin);
    }

    private function sevenZipBinary(): string
    {
        $binary = getenv('SEVEN_ZIP');
        if (!$binary) {
            foreach (['/usr/local/bin/7zz', '/usr/bin/7zz', '/usr/bin/7z', '/usr/bin/7za'] as $candidate) {
                if (is_executable($candidate)) {
                    $binary = $candidate;
                    break;
                }
            }
        }
        if (!$binary || !is_executable($binary)) {
            $this->fail('7-Zip executable is required: set SEVEN_ZIP or install 7zip/p7zip');
        }
        return $binary;
    }

    public function testBuildMovesConflictingArchives(): void
    {
        $a = $this->attachment('first.rar', ['readme.txt' => 'first', 'nested.7z' => 'unchanged']);
        $b = $this->attachment('sources.zip', ['README.TXT' => 'second', 'src/main.c' => 'main']);

        $this->assertSame([], $this->buildRelease([$a, $b]), 'signature wins over extension');
        $this->assertSame([
            'readme.txt' => 'first', 'nested.7z' => 'unchanged', 'sources/README.TXT' => 'second', 'sources/src/main.c' => 'main',
        ], $this->contents($this->target), 'whole conflicting archive moves; nested archive stays intact');
    }

    public function testFatalErrorPreservesPreviousZip(): void
    {
        $a = $this->attachment('first.rar', ['readme.txt' => 'first', 'nested.7z' => 'unchanged']);
        $this->buildRelease([$a]);
        $old = file_get_contents($this->target);

        foreach ([$this->attachment('bad.zip', ['../file' => 'bad']), ['basename' => 'missing', 'fullpath' => $this->dir . '/missing']] as $invalid) {
            try {
                $this->buildRelease([$a, $invalid]);
                $this->fail('must fail');
            } catch (RuntimeException $e) {
                $this->assertSame($old, file_get_contents($this->target), 'previous ZIP survives fatal error');
            }
        }
    }

    public function testStaleWorkAndFailedDatabaseUpdateRollBack(): void
    {
        $a = $this->attachment('first.rar', ['readme.txt' => 'first', 'nested.7z' => 'unchanged']);
        $this->buildRelease([$a]);
        $old = file_get_contents($this->target);

        try {
            release_build([$a], $this->target, $this->target, '', function () {
                return false;
            });
            $this->fail('stale work must not publish');
        } catch (RuntimeException $e) {
            $this->assertSame($old, file_get_contents($this->target), 'stale work cannot replace release');
        }

        $new = $this->dir . '/new.zip';
        try {
            release_build([$a], $new, $this->target, '', function () {
                return false;
            });
            $this->fail('DB error must fail');
        } catch (RuntimeException $e) {
            $this->assertFalse(file_exists($new), 'failed DB update rolls back new name');
            $this->assertSame($old, file_get_contents($this->target), 'old file still available');
        }
    }

    public function testWarningsKeepRawFilesAndVolumeNames(): void
    {
        $a = $this->attachment('first.rar', ['readme.txt' => 'first', 'nested.7z' => 'unchanged']);
        $this->buildRelease([$a]);

        $warnings = $this->buildRelease([
            $this->attachment('file.rar', 'rar'),
            $this->attachment('file.dat', 'zip', 'application/zip'),
            $this->attachment('demo.7z.002', 'part'),
        ]);
        $this->assertSame(3, count($warnings), 'missing binary, invalid MIME-detected ZIP and partial set');
        $this->assertSame([
            'file.rar' => 'rar', 'file.dat' => 'zip', 'demo.7z.002' => 'part',
        ], $this->contents($this->target), 'raw files replace previous archive on warning');

        $collision = $this->attachment('earlier.zip', ['demo.7z.001' => 'existing']);
        $this->buildRelease([
            $collision,
            $this->attachment('demo.7z.001', 'one'),
            $this->attachment('demo.7z.002', 'two'),
        ]);
        $this->assertSame([
            'demo.7z.001' => 'existing', 'demo/demo.7z.001' => 'one', 'demo/demo.7z.002' => 'two',
        ], $this->contents($this->target), 'preserve volume names as a set');
    }

    public function testMultipartExtractionWithSevenZip(): void
    {
        $binary = $this->sevenZipBinary();
        $a = $this->attachment('first.rar', ['readme.txt' => 'first', 'nested.7z' => 'unchanged']);

        $rar = base64_decode('UmFyIRoHAM+QcwAADQAAAAAAAACKfnQAgCUAAwAAAAMAAAACwkEkNQAAAAAUMAUAIAAAAGEudHh0YWJjxD17AEAHAA==');
        $warnings = $this->buildRelease([
            $this->attachment('single.rar', $rar),
            $this->attachment('single.r00', 'extra'),
        ], $binary);
        $this->assertSame(1, count($warnings), 'extra volume warns');
        $this->assertSame(
            ['single.rar' => $rar, 'single.r00' => 'extra'],
            $this->contents($this->target),
            'decoder must not silently skip a volume'
        );

        $bytes = random_bytes(5000);
        file_put_contents($this->dir . '/demo.bin', $bytes);
        $proc = proc_open([$binary, 'a', '-v2k', 'test.7z', 'demo.bin'], [1 => ['file', '/dev/null', 'w']], $pipes, $this->dir);
        $this->assertSame(0, proc_close($proc), 'create three volumes');
        $parts = [];
        foreach (glob($this->dir . '/test.7z.*') as $path) {
            $parts[] = $this->attachment(basename($path), file_get_contents($path));
        }
        $this->assertSame([], $this->buildRelease(array_reverse($parts), $binary), 'out-of-order volumes');
        $this->assertTrue($this->contents($this->target) === ['demo.bin' => $bytes], 'multipart bytes');
        $this->assertTrue(count($this->buildRelease([$parts[0], $parts[2]], $binary)) > 0, 'unselected middle volume ignored');
        $this->assertSame(['test.7z.001', 'test.7z.003'], array_keys($this->contents($this->target)), 'only selected parts kept');

        $new = $this->dir . '/new.zip';
        release_build([$a], $new, $this->target, '', function () {
            return true;
        });
        $this->assertFalse(file_exists($this->target), 'successful rename retires old path');
        $this->assertSame('first', $this->contents($new)['readme.txt'], 'new archive readable');
    }
}
