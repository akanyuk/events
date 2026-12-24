<?php

use Tests\Support\TestCase;

/**
 * Tests for the public work media display helper.
 *
 * The helper relies on global framework classes and functions, so each test
 * runs in its own process with minimal fixtures.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class VideoPlayerTest extends TestCase
{
    private function bootstrapFixtures(): void
    {
        require_once __DIR__ . '/../support/video_player_fixtures.php';
    }

    private function work(): array
    {
        return [
            'id' => 42, 'posted_by' => 2, 'event_id' => 8, 'title' => 'Demo', 'author' => 'Someone',
            'platform' => '', 'format' => '', 'author_note' => '', 'external_html' => '', 'release_link' => null,
            'position' => 1, 'main_link' => '/party/compo/42', 'place' => 0, 'num_votes' => 0, 'comments_count' => 0,
            'screenshot' => ['id' => 1, 'filename' => 'Cover', 'url' => '/cover.jpg'],
            'image_files' => [
                ['id' => 1, 'filename' => 'Cover', 'url' => '/cover.jpg'],
                ['id' => 2, 'filename' => 'Screen', 'url' => '/screen.png'],
            ],
            'links' => [
                ['url' => 'https://youtu.be/abcd1234567', 'title' => ''],
                ['url' => 'https://vkvideo.ru/video123', 'title' => ''],
                ['url' => 'https://rutube.ru/video/abc/?p=1', 'title' => ''],
            ],
        ];
    }

    private function parseHtml(string $html): DOMDocument
    {
        $doc = new DOMDocument();
        $doc->loadHTML('<meta charset="utf-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        return $doc;
    }

    private function tabVideo(DOMDocument $doc): ?DOMElement
    {
        $tab = (new DOMXPath($doc))->query('//ul//a')->item(0);
        return $tab ? $this->parseHtml($tab->getAttribute('data-iframe'))->getElementsByTagName('video')->item(0) : null;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootstrapFixtures();
    }

    /** @dataProvider relationCases */
    public function testMediaTabsForRelations(string $rel, bool $single): void
    {
        $case = $rel . ($single ? ' single' : ' list');
        $html = display_work_media($this->work(), compact('rel', 'single'));
        $xpath = new DOMXPath($this->parseHtml($html));
        $labels = $sources = $posters = [];
        foreach ($xpath->query('//ul//a') as $tab) {
            $labels[] = $tab->textContent;
            $video = $this->parseHtml($tab->getAttribute('data-iframe'))->getElementsByTagName('video')->item(0);
            if (!$video) {
                continue;
            }
            $src = $video->getAttribute('src');
            $sources[] = $src;
            $posters[] = $video->getAttribute('poster');
            $this->assertSame(
                [true, false, 'none'],
                [$video->hasAttribute('controls'), $video->hasAttribute('autoplay'), $video->getAttribute('preload')],
                "$case $src: controls without autoplay or preload"
            );
            $this->assertSame(
                [$tab->getAttribute('href'), $tab->textContent],
                [$src, $video->getAttribute('aria-label')],
                "$case $src: player matches its tab"
            );
        }
        $this->assertSame(
            ['Screen', 'Видео 1', '<b>"Title" & demo</b>', 'Видео 3', 'YouTube', 'Rutube'],
            $labels,
            "$case: cover is not a separate tab; other image stays"
        );
        $this->assertSame(['/cover.jpg', '', ''], $posters, "$case: cover is poster only on first video");
        $this->assertStringContainsString(
            'display: flex',
            $xpath->document->getElementsByTagName('ul')->item(0)->getAttribute('style'),
            "$case: multiple tabs keep the switcher visible"
        );
        $this->assertSame(
            ['/work_video?id=31', '/work_video?id=12', '/work_video?id=16'],
            $sources,
            "$case: only video ids in upload order"
        );
        $this->assertStringNotContainsString('private-', $html, "$case: no private filenames");
        $this->assertSame(1, $xpath->query('//a[@href="https://vkvideo.ru/video123"]')->length, "$case: VK remains an external link");
    }

    public function relationCases(): array
    {
        return [
            'preview single' => ['preview', true],
            'voting single' => ['voting', true],
            'voting list' => ['voting', false],
            'release single' => ['release', true],
            'release list' => ['release', false],
        ];
    }

    public function testEnglishVideoCaptions(): void
    {
        $work = $this->work();
        NFW::i()->current_language = 'English';
        $work['image_files'] = $work['links'] = [];
        $html = display_work_media($work, ['rel' => 'preview']);
        $this->assertSame('Video 1', $this->parseHtml($html)->getElementsByTagName('a')->item(0)->textContent ?? null, 'video first with cover');

        $work['id'] = 44;
        $solo = $this->parseHtml(display_work_media($work, ['rel' => 'preview']));
        $this->assertSame('Video', $solo->getElementsByTagName('a')->item(0)->textContent ?? null, 'single caption without number');
        $this->assertStringContainsString(
            'display: none',
            $solo->getElementsByTagName('ul')->item(0)->getAttribute('style'),
            'single tab hides the switcher'
        );
        $this->assertSame('/cover.jpg', $this->tabVideo($solo)->getAttribute('poster'), 'single video keeps cover as poster');
    }

    public function testSingleCaptionLanguageAndCustomTitle(): void
    {
        $work = $this->work();
        $work['image_files'] = $work['links'] = [];
        $work['id'] = 44;

        NFW::i()->current_language = 'Russian';
        $this->assertSame(
            'Видео',
            $this->parseHtml(display_work_media($work, ['rel' => 'preview']))->getElementsByTagName('a')->item(0)->textContent ?? null,
            'single Russian caption without number'
        );

        NFW::i()->current_language = 'English';
        $work['id'] = 45;
        $customSolo = $this->parseHtml(display_work_media($work, ['rel' => 'preview']));
        $this->assertSame('Solo', $customSolo->getElementsByTagName('a')->item(0)->textContent ?? null, 'custom single caption is unchanged');
        $this->assertStringContainsString(
            'display: none',
            $customSolo->getElementsByTagName('ul')->item(0)->getAttribute('style'),
            'custom single tab hides the switcher'
        );
    }

    public function testWithoutVideosKeepsImageTabsAndPoster(): void
    {
        $work = $this->work();
        NFW::i()->current_language = 'English';
        $work['links'] = [];
        $work['screenshot'] = false;
        $work['id'] = 43;
        $work['image_files'] = [['id' => 1, 'filename' => 'Cover', 'url' => '/cover.jpg'], ['id' => 2, 'filename' => 'Screen', 'url' => '/screen.png']];
        $noVideos = display_work_media($work, ['rel' => 'preview']);
        $doc = $this->parseHtml($noVideos);
        $this->assertSame(
            ['Cover', 'Screen'],
            array_map(fn($a) => $a->textContent, iterator_to_array((new DOMXPath($doc))->query('//ul//a'))),
            'without videos the existing image tabs remain'
        );
        $this->assertStringContainsString(
            'display: flex',
            $doc->getElementsByTagName('ul')->item(0)->getAttribute('style'),
            'two image tabs keep the switcher visible'
        );
        $this->assertSame(0, $this->parseHtml($noVideos)->getElementsByTagName('video')->length, 'another work does not inherit videos');

        $work['id'] = 44;
        $work['image_files'] = [];
        $noPoster = $this->parseHtml(display_work_media($work, ['rel' => 'preview']));
        $this->assertFalse($this->tabVideo($noPoster)->hasAttribute('poster'), 'no cover means no poster attribute');
    }
}
