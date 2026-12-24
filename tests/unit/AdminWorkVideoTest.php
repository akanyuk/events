<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/admin_work_video.inc.php';

/**
 * Unit tests for YouTube link detection in the admin works list.
 */
class AdminWorkVideoTest extends TestCase
{
    private const ID = 'Ab0_123-xyz';

    public function testNoLinks(): void
    {
        $this->assertFalse(admin_work_has_youtube([]));
    }

    /** @dataProvider youtubeCases */
    public function testYoutubeLinkIsDetected(string $url): void
    {
        $links = [['url' => 'https://example.org'], ['url' => $url]];
        $this->assertTrue(admin_work_has_youtube($links));
    }

    public function youtubeCases(): array
    {
        $id = self::ID;
        return [
            "https://www.youtube.com/watch?list=abc&v=$id&t=1" => ["https://www.youtube.com/watch?list=abc&v=$id&t=1"],
            "https://youtu.be/$id?si=xyz" => ["https://youtu.be/$id?si=xyz"],
            "//youtu.be/$id" => ["//youtu.be/$id"],
            "https://m.youtube.com/shorts/$id" => ["https://m.youtube.com/shorts/$id"],
            "https://YouTube.com/live/$id#t=10" => ["https://YouTube.com/live/$id#t=10"],
            "https://www.youtube-nocookie.com/embed/$id" => ["https://www.youtube-nocookie.com/embed/$id"],
            "http://youtube.com/embed/$id" => ["http://youtube.com/embed/$id"],
        ];
    }

    /** @dataProvider ignoredCases */
    public function testNonYoutubeUrlsAreIgnored(string $url): void
    {
        $links = [['url' => $url, 'title' => 'YouTube']];
        $this->assertFalse(admin_work_has_youtube($links));
    }

    public function ignoredCases(): array
    {
        $id = self::ID;
        $urls = [
            '',
            'https://youtube.com/@channel',
            "https://youtube.com/playlist?list=$id",
            "https://youtube.com.example.org/watch?v=$id",
            "https://notyoutu.be/$id",
            "https://youtube.com/channel/$id",
            "https://youtube.com/watch?v={$id}x",
            'https://youtube.com/watch?v=short',
            "https://youtu.be/$id/more",
            "https://example.org/?url=https://youtu.be/$id",
            'https://youtube.com/embed/videoseries?list=abc',
            'https://www.youtube-nocookie.com/embed/videoseries?list=abc',
            "ftp://youtu.be/$id",
        ];
        $cases = [];
        foreach ($urls as $url) {
            $cases['ignore ' . $url] = [$url];
        }
        return $cases;
    }
}
