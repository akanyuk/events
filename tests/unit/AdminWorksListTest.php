<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/admin_works_list.inc.php';

class AdminWorksListTest extends TestCase
{
    /** @dataProvider mediaCases */
    public function testRequiredMedia(string $type, array $fields, array $missing): void
    {
        $review = admin_work_review($fields + [
            'works_type' => $type, 'status' => '1', 'status_info' => ['release' => true],
            'voting_from' => 80, 'voting_to' => 100, 'links' => [],
        ], 100);
        $this->assertSame($missing, $review['missing']);
        $this->assertSame(!empty($missing), $review['problem']);
    }

    public function mediaCases(): array
    {
        $file = [['id' => 1]];
        $screen = ['screenshot' => ['id' => 1]];
        $cases = [
            'unassigned mp3' => ['music', ['media_info' => [['filename' => 'track.mp3']]], ['audio']],
            'music without screenshot' => ['music', ['audio_files' => $file], []],
            'screen is not image' => ['picture', $screen, ['image']],
            'image alone' => ['picture', ['image_files' => $file], ['screenshot']],
            'both flags' => ['picture', $screen + ['image_files' => $file], []],
            'two gaps' => ['demo', [], ['screenshot', 'video']],
            'video alone' => ['demo', ['video_count' => 1], ['screenshot']],
            'local video' => ['demo', $screen + ['video_count' => 1], []],
            'youtube' => ['demo', $screen + ['links' => [['url' => 'https://youtu.be/Ab0_123-xyz']]], []],
            'rutube' => ['demo', $screen + ['links' => [['url' => 'https://rutube.ru/video/abc123/?p=1']]], []],
            'rutube player' => ['demo', $screen + ['links' => [['url' => 'https://www.rutube.ru/play/embed/abc']]], []],
            'rutube channel' => ['demo', $screen + ['links' => [['url' => 'https://rutube.ru/channel/123/']]], ['video']],
            'other domain' => ['demo', $screen + ['links' => [['url' => 'https://rutube.ru.example/video/1']]], ['video']],
            'external video' => ['demo', $screen + ['links' => [['url' => 'https://vkvideo.ru/video123']]], ['video']],
            'other empty' => ['other', $screen + ['external_html' => '  ', 'links' => [['url' => ' ']]], ['content']],
            'last voting second' => ['other', ['release_files' => $file], ['content']],
            'after voting' => ['other', ['voting_to' => 99, 'voting_files' => $file], ['content']],
            'no dates' => ['other', ['voting_from' => 0, 'voting_to' => 0, 'release_files' => $file], []],
            'before voting' => ['other', ['voting_from' => 120, 'voting_to' => 150, 'voting_files' => $file], []],
        ];
        foreach (['video_count' => 1, 'links' => [['url' => 'https://example.org']], 'external_html' => '0',
                  'audio_files' => $file, 'image_files' => $file, 'voting_files' => $file, 'release_link' => ['url' => '/files/test.zip']] as $key => $value) {
            $cases['other with ' . $key] = ['other', [$key => $value], []];
        }
        return $cases;
    }

    public function testProblemAndReleaseAreIndependent(): void
    {
        foreach ([0, 1, 2, 3, 4, 5, 6] as $status) {
            $w = ['status' => (string)$status, 'works_type' => 'music', 'links' => [],
                'status_info' => ['release' => in_array($status, [1, 4])]];
            $empty = admin_work_review($w, 100);
            $this->assertSame(['audio'], $empty['missing']);
            $this->assertSame(in_array($status, [0, 1, 3, 4, 5]), $empty['problem']);
            $ready = admin_work_review($w + ['audio_files' => [['id' => 2]]], 100);
            $this->assertSame(in_array($status, [0, 3, 5]), $ready['problem']);
            $this->assertSame(in_array($status, [1, 4]), $ready['no_release']);
            $this->assertFalse(admin_work_review($w + ['release_link' => ['url' => 'x']], 100)['no_release']);
        }
    }

    public function testOnlyFullPermutationOfVotingWorksMayBeSaved(): void
    {
        $this->assertTrue(admin_work_order_valid(['3', '2', '1'], [1, 2, 3]));
        foreach ([[], [1, 2], [1, 1, 2], [1, 2, 4], ['1z', 2, 3], [[1], 2, 3]] as $bad) {
            $this->assertFalse(admin_work_order_valid($bad, [1, 2, 3]));
        }
    }
}
