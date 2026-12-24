<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/zip_security.inc.php';
require_once SRC_ROOT . '/helpers/release_seven.inc.php';

/**
 * Unit tests for the 7-Zip release archive reader.
 *
 * Requires a 7-Zip executable (SEVEN_ZIP or 7zz/7z in PATH).
 */
class ReleaseSevenTest extends TestCase
{
    private function binary(): string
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

    private function fixture(string $binary, array $args): void
    {
        $process = proc_open(array_merge([$binary], $args), [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', '/dev/null', 'w'],
        ], $pipes);
        $this->assertSame(0, proc_close($process), 'Cannot create test archive.');
    }

    private function expectSevenError(string $binary, string $first, string $dir, string $expected): void
    {
        try {
            release_seven_entries($binary, $first, $dir);
        } catch (RuntimeException $e) {
            $this->assertSame($expected, get_class($e), basename($first) . ': ' . $e->getMessage());
            $this->assertSame('.', substr($e->getMessage(), -1), 'Expected a complete message.');
            return;
        }
        $this->fail('Unexpected success: ' . $first);
    }

    private function makeData(string $root): void
    {
        mkdir($root . '/data');
        $expected = ['data/a' => "abc\0", 'data/b.7z' => random_bytes(17001), 'data/empty' => ''];
        foreach ($expected as $name => $contents) {
            file_put_contents($root . '/' . $name, $contents);
        }
    }

    public function testTimeoutIsEnforced(): void
    {
        $root = $this->tmpDir();
        $start = microtime(true);
        try {
            iterator_to_array(release_seven_stdout([PHP_BINARY, '-r', 'sleep(10);'], $start + 0.1));
            $this->fail('Timeout not enforced.');
        } catch (ReleaseFallback $error) {
            $this->assertStringContainsString('timed out', $error->getMessage(), 'Timeout must stop the child.');
            $this->assertLessThan(3, microtime(true) - $start, 'Timeout must stop the child.');
        }
    }

    public function testExtractsEntriesAndRejectsCorruptArchives(): void
    {
        $binary = $this->binary();
        $root = $this->tmpDir();
        $dir = $root . '/out';
        mkdir($dir);
        $this->makeData($root);
        $cwd = getcwd();
        chdir($root);
        try {
            $this->fixture($binary, ['a', 'input.7z', 'data']);
            $this->fixture($binary, ['a', '-v8k', 'split.7z', 'data']);
            // Stored RAR 4, one file a.txt containing abc.
            file_put_contents('input.rar', base64_decode('UmFyIRoHAM+QcwAADQAAAAAAAACKfnQAgCUAAwAAAAMAAAACwkEkNQAAAAAUMAUAIAAAAGEudHh0YWJjxD17AEAHAA=='));
            $expected = ['data/a' => "abc\0", 'data/b.7z' => null, 'data/empty' => ''];
            $expected['data/b.7z'] = file_get_contents('data/b.7z');
            foreach (['input.7z' => $expected, 'split.7z.001' => $expected, 'input.rar' => ['a.txt' => 'abc']] as $archive => $want) {
                $entries = release_seven_entries($binary, "$root/$archive", $dir);
                $this->assertSame(count($want), count($entries), 'Unexpected entry count: ' . $archive);
                foreach ($entries as [$name, $path]) {
                    $this->assertTrue(dirname($path) === $dir && !is_link($path), 'Not a flat temporary file.');
                    $this->assertTrue(
                        isset($want[$name]) && file_get_contents($path) === $want[$name],
                        'Wrong contents: ' . $name
                    );
                    unset($want[$name]);
                }
            }
            unlink('split.7z.002');
            $this->fixture($binary, ['a', '-psecret', 'encrypted.7z', 'data']);
            file_put_contents('broken.7z', 'not an archive');
            foreach (['broken.7z', 'split.7z.001', 'encrypted.7z'] as $archive) {
                $this->expectSevenError($binary, "$root/$archive", $dir, ReleaseFallback::class);
            }
        } finally {
            chdir($cwd);
        }
    }

    public function testRejectsUnsafeEntriesAndSpecialArchives(): void
    {
        $binary = $this->binary();
        $root = $this->tmpDir();
        $dir = $root . '/out';
        mkdir($dir);
        $this->makeData($root);
        $cwd = getcwd();
        chdir($root);
        try {
            $this->fixture($binary, ['a', 'input.7z', 'data']);
            $this->expectSevenError('/missing/7zz', "$root/input.7z", $dir, ReleaseFallback::class);
            symlink('data/a', 'link');
            $this->fixture($binary, ['a', '-snl', 'link.7z', 'link']);
            $this->expectSevenError($binary, "$root/link.7z", $dir, RuntimeException::class);

            // RAR5 hard link to a file named "0" (a falsey string in PHP).
            file_put_contents('hard.rar', base64_decode('UmFyIRoHAQDFGjMyAwEAABKVnjYRAgMGAAAAIAAAAWEFBQQAATAZsjo1AwUAAA=='));
            $this->expectSevenError($binary, "$root/hard.rar", $dir, RuntimeException::class);

            // RAR5 entry declaring 256 MiB + 1 byte.
            file_put_contents('large.rar', base64_decode('UmFyIRoHAQDFGjMyAwEAAFMpOisPAgMAAACBgICAASAAAAFhGbI6NQMFAAA='));
            $this->expectSevenError($binary, "$root/large.rar", $dir, ReleaseFallback::class);
            $this->expectSevenError($binary, "$root/input.7z", "$root/missing", RuntimeException::class);
            copy('input.7z', 'wrong.rar');
            $this->expectSevenError($binary, "$root/wrong.rar", $dir, ReleaseFallback::class);

            $this->fixture($binary, ['rn', 'input.7z', 'data/a', '../bad']);
            $this->expectSevenError($binary, "$root/input.7z", $dir, RuntimeException::class);

            mkdir('many');
            for ($i = 0; $i < 2000; ++$i) {
                touch("many/$i");
            }
            $this->fixture($binary, ['a', 'many.7z', 'many']);
            $this->expectSevenError($binary, "$root/many.7z", $dir, ReleaseFallback::class);
        } finally {
            chdir($cwd);
        }
    }
}
