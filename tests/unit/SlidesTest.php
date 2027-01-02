<?php
use Tests\Support\TestCase;
require_once SRC_ROOT . '/helpers/slides_sso.inc.php';

class SlidesTest extends TestCase {
    public function testFixedDestinations(): void {
        $this->assertSame('http://demodulation.local/eventslides2/?action=Login', slides_callback('local'));
        $this->assertSame('https://demodulation.retroscene.org/eventslides2/?action=Login', slides_callback('prod'));
        $this->assertSame('', slides_callback('https://example.org'));
    }

    public function testOnlySelectedMediaOfTheGrantedWork(): void {
        $work = ['event_id' => '4', 'id' => '8', 'screenshot' => ['url' => 'screen'],
            'audio_files' => [['url' => 'sound']], 'image_files' => [['url' => 'image']],
            'release_files' => [['url' => 'release']]];
        foreach (['screen', 'image', 'sound'] as $url) {
            $this->assertSame(['url' => $url], slides_media($work, 4, 8, $url));
        }
        $this->assertNull(slides_media($work, 5, 8, 'image'));
        $this->assertNull(slides_media($work, 4, 9, 'sound'));
        $this->assertNull(slides_media($work, 4, 8, 'release'));
        $this->assertNull(slides_media($work, 4, 8, '/tmp/unrelated'));
    }
}
