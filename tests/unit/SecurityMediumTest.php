<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/zip_security.inc.php';

/**
 * Regression tests for the Medium-severity security fixes (M1, M2, M3, M9, M10).
 */
class SecurityMediumTest extends TestCase
{
    /** @dataProvider sourceContains */
    public function testRequiredSourceFragments(string $file, string $needle): void
    {
        $this->assertSourceContains($file, $needle);
    }

    public function sourceContains(): array
    {
        return [
            'comments module checks the competition phase' => [
                'src/modules/works_comments.php', 'private function commentsAvailable(',
            ],
            'workComments checks the phase before listing' => [
                'src/modules/works_comments.php', 'if (!$this->commentsAvailable($CWorks->record))',
            ],
            'search uses display_title' => [
                'src/templates/works/search.tpl', "\$work['display_title']",
            ],
            'release repack sanitizes entry names' => [
                'src/helpers/release_zip.inc.php', 'zip_safe_entry_name(',
            ],
            'release repack enforces size limits' => [
                'src/helpers/release_zip.inc.php', 'zip_archive_exceeds_limits(',
            ],
            'release repack streams zip entries through temp files' => [
                'src/helpers/release_zip.inc.php', '->getStream(',
            ],
            'competition update excludes event_id' => [
                'src/modules/competitions.php', "unset(\$attributes['event_id'])",
            ],
        ];
    }

    /** @dataProvider sourceNotContains */
    public function testForbiddenSourceFragments(string $file, string $needle): void
    {
        $this->assertSourceNotContains($file, $needle);
    }

    public function sourceNotContains(): array
    {
        return [
            'permission branch no longer trusts an empty POST body' => [
                'src/nfw_extended.php', "empty(\$_POST) || !isset(\$_POST['work_id'])",
            ],
            'release repack does not load zip entries into memory' => [
                'src/helpers/release_zip.inc.php', '->getFromIndex(',
            ],
            'public API does not reflect Origin' => [
                'src/controlers/api.php', "header('Access-Control-Allow-Origin: ' . \$_SERVER['HTTP_ORIGIN'])",
            ],
        ];
    }

    public function testZipSecurityHelperExists(): void
    {
        $this->assertFileExists($this->srcPath('helpers/zip_security.inc.php'));
    }

    /** @dataProvider zipEntryNames */
    public function testSafeEntryName(string $input, ?string $expected): void
    {
        $this->assertSame($expected, zip_safe_entry_name($input));
    }

    public function zipEntryNames(): array
    {
        return [
            'accepts a nested file' => ['demo/data/file.bin', 'demo/data/file.bin'],
            'normalizes backslashes' => ['demo\\file.bin', 'demo/file.bin'],
            'rejects traversal' => ['../../shell.php', null],
            'rejects traversal after backslash normalization' => ['a\\..\\shell.php', null],
            'rejects absolute path' => ['/etc/passwd', null],
            'rejects a drive letter' => ['C:\\windows\\x', null],
            'rejects an empty name' => ['', null],
        ];
    }

    /** @dataProvider archiveLimits */
    public function testArchiveLimits(int $entries, int $bytes, bool $expected): void
    {
        $this->assertSame($expected, zip_archive_exceeds_limits($entries, $bytes));
    }

    public function archiveLimits(): array
    {
        return [
            'allows a small archive' => [10, 1024, false],
            'rejects too many entries' => [5000, 1024, true],
            'rejects too much uncompressed data' => [10, 1024 * 1024 * 1024, true],
        ];
    }

    public function testReleaseRepackingStreamsEntriesThroughTemporaryFiles(): void
    {
        $dir = $this->tmpDir();
        $sourceZip = $dir . '/source.zip';
        $destTmp = $dir . '/dest.tmp';
        $bigEntry = str_repeat('0123456789abcdef', 12500); // 200000 bytes, several chunks

        $zipFixture = new ZipArchive();
        if ($zipFixture->open($sourceZip, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            $this->fail('Unable to create the ZIP fixture');
        }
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
        $this->assertSame(strlen($bigEntry), $written, 'streams a multi-chunk entry');
        $this->assertSame($bigEntry, file_get_contents($destTmp), 'streamed entry content matches');
        $this->assertSame(0, $readEntry('empty.txt', 0, null, $destTmp), 'streams an empty entry');
        $this->assertFalse(
            $readEntry('data/big.bin', strlen($bigEntry) + 1, null, $destTmp),
            'fails when entry is shorter than declared'
        );
        $abortedByCallback = $readEntry('data/big.bin', strlen($bigEntry), function ($bytes) {
            return $bytes < 65536;
        }, $destTmp);
        $this->assertFalse($abortedByCallback, 'stops streaming when the limit callback aborts');
    }
}
