<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/works_media_archive.inc.php';

/**
 * Unit tests for works media archive path helpers.
 */
class WorksMediaArchiveTest extends TestCase
{
    /** @dataProvider competitionSegmentCases */
    public function testCompetitionSegment(string $input, string $expected): void
    {
        $this->assertSame($expected, works_media_archive_competition_segment($input));
    }

    public function competitionSegmentCases(): array
    {
        return [
            'compo without slash' => ['Compo', 'Compo'],
            'slash in compo segment' => ['ZX/ABC', 'ZX-ABC'],
        ];
    }

    /** @dataProvider workDirectoryCases */
    public function testWorkDirectory(string $compo, string $title, string $author, string $expected): void
    {
        $this->assertSame($expected, works_media_archive_work_directory($compo, $title, $author));
    }

    public function workDirectoryCases(): array
    {
        return [
            'slash in work directory name' => ['Compo', 'De/mo', 'A/B', 'Compo/De^mo by A^B'],
            'slash in compo directory' => ['ZX/ABC', 'Demo', 'A', 'ZX-ABC/Demo by A'],
        ];
    }

    /** @dataProvider videoEntryCases */
    public function testVideoEntry(string $compo, string $title, string $author, int $index, string $expected, string $extension = 'mp4'): void
    {
        $this->assertSame($expected, works_media_archive_video_entry($compo, $title, $author, $index, $extension));
    }

    public function videoEntryCases(): array
    {
        return [
            'first video entry' => ['Compo', 'Demo', 'A', 0, '!beam/Compo/Demo by A.mp4'],
            'second video entry' => ['Compo', 'Demo', 'A', 1, '!beam/Compo/Demo by A (2).mp4'],
            'third video entry' => ['Compo', 'Demo', 'A', 2, '!beam/Compo/Demo by A (3).mp4'],
            'video entry with slash in compo and name' => ['ZX/ABC', 'De/mo', 'A/B', 1, '!beam/ZX-ABC/De^mo by A^B (2).mp4'],
            'negative index treated as first' => ['Compo', 'Demo', 'A', -1, '!beam/Compo/Demo by A.mp4'],
            'webm video entry' => ['Compo', 'Demo', 'A', 0, '!beam/Compo/Demo by A.webm', 'webm'],
            'unknown extension falls back to mp4' => ['Compo', 'Demo', 'A', 0, '!beam/Compo/Demo by A.mp4', 'avi'],
        ];
    }
}
