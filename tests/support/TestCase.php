<?php

namespace Tests\Support;

use PHPUnit\Framework\TestCase as PhpUnitTestCase;

/**
 * Minimal base class for PHPUnit tests.
 *
 * Provides the repository root, paths under src/ and temporary directories
 * that are removed automatically after each test.
 */
abstract class TestCase extends PhpUnitTestCase
{
    /** @var string[] */
    private $tmpDirs = [];

    protected function rootPath(string $relative = ''): string
    {
        $root = dirname(__DIR__, 2);
        return $relative === '' ? $root : $root . '/' . ltrim($relative, '/');
    }

    protected function srcPath(string $relative = ''): string
    {
        return $this->rootPath('src' . ($relative === '' ? '' : '/' . ltrim($relative, '/')));
    }

    protected function sourceOf(string $relativeFile): string
    {
        $path = $this->rootPath($relativeFile);
        return is_file($path) ? (string) file_get_contents($path) : '';
    }

    protected function assertSourceContains(string $relativeFile, string $needle, string $message = ''): void
    {
        $this->assertStringContainsString($needle, $this->sourceOf($relativeFile), $message);
    }

    protected function assertSourceNotContains(string $relativeFile, string $needle, string $message = ''): void
    {
        $this->assertStringNotContainsString($needle, $this->sourceOf($relativeFile), $message);
    }

    protected function tmpDir(): string
    {
        $dir = rtrim(sys_get_temp_dir(), '/') . '/events_test_' . bin2hex(random_bytes(8));
        if (!mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Unable to create temporary directory: ' . $dir);
        }
        $this->tmpDirs[] = $dir;
        return $dir;
    }

    protected function tearDown(): void
    {
        foreach ($this->tmpDirs as $dir) {
            $this->removeDir($dir);
        }
        $this->tmpDirs = [];
        parent::tearDown();
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) {
            @unlink($dir);
            return;
        }
        foreach (scandir($dir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
