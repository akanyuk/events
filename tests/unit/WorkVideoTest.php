<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/work_video.inc.php';

/**
 * Unit tests for work video upload helpers.
 */
class WorkVideoTest extends TestCase
{
    private function rejection(callable $fn): ?string
    {
        try {
            $fn();
            return null;
        } catch (RuntimeException $error) {
            return $error->getMessage();
        }
    }

    /** @dataProvider probeCases */
    public function testProbeOutcome(int $exit, string $output, string $expected, string $reason): void
    {
        $dir = $this->tmpDir();
        $file = $dir . '/private-token.part';
        file_put_contents($file, 'video');
        file_put_contents($dir . '/ffprobe', "#!/bin/sh\necho private-token >&2\necho "
            . escapeshellarg($output) . "\nexit $exit\n");
        chmod($dir . '/ffprobe', 0700);
        $path = getenv('PATH');
        $log = ini_set('error_log', $dir . '/log');
        putenv("PATH=$dir:$path");
        try {
            try {
                $actual = work_video_probe($file, 42, 5);
            } catch (RuntimeException $error) {
                $actual = $error->getMessage();
            }
            $this->assertSame($expected, $actual);
            $this->assertFileExists($dir . '/log');
            $line = file_get_contents($dir . '/log');
            $this->assertStringNotContainsString('private-token', $line);
            $this->assertStringNotContainsString($dir, $line);
            $data = json_decode(substr($line, strpos($line, '{')), true);
            $this->assertSame(42, $data['work_id']);
            $this->assertSame(5, $data['bytes']);
            $this->assertSame($exit, $data['exit']);
            $this->assertSame($reason, $data['reason']);
            $this->assertGreaterThanOrEqual(0, $data['duration_ms']);
            if ($expected === 'mp4') {
                $this->assertSame('mov,mp4', $data['container']);
                $this->assertSame(['h264', 'aac'], $data['codecs']);
            }
        } finally {
            putenv("PATH=$path");
            ini_set('error_log', $log);
        }
    }

    public function probeCases(): array
    {
        $mp4 = '{"format":{"format_name":"mov,mp4","tags":{"major_brand":"isom"}},'
            . '"streams":[{"codec_type":"video","codec_name":"h264"},{"codec_type":"audio","codec_name":"aac"}]}';
        return [
            'timeout' => [124, '', 'probe', 'timeout'],
            'unreadable' => [1, $mp4, 'probe', 'process_error'],
            'killed' => [137, '', 'probe', 'process_error'],
            'broken JSON' => [0, '{', 'probe', 'invalid_output'],
            'missing metadata' => [0, '{}', 'probe', 'invalid_output'],
            'bad stream' => [0, str_replace('"aac"', '[]', $mp4), 'probe', 'invalid_output'],
            'unsupported' => [0, str_replace('h264', 'hevc', $mp4), 'format', 'unsupported_format'],
            'valid' => [0, $mp4, 'mp4', 'ok'],
            'unknown cover codec' => [0, str_replace('"streams":[', '"streams":['
                . '{"codec_type":"video","disposition":{"attached_pic":1}},', $mp4), 'mp4', 'ok'],
        ];
    }

    public function testHelperExists(): void
    {
        $this->assertFileExists($this->srcPath('helpers/work_video.inc.php'));
    }

    /** @dataProvider relativePathCases */
    public function testRelativePath(string $key, int $time, string $extension, string $expected): void
    {
        $this->assertSame($expected, work_video_relative_path($key, $time, $extension));
    }

    public function relativePathCases(): array
    {
        $key = str_repeat('a', 32);
        $newYear = mktime(0, 0, 0, 1, 1, 2027);
        return [
            'before midnight' => [$key, $newYear - 1, 'mp4', "2026/$key.mp4"],
            'after midnight' => [$key, $newYear, 'mp4', "2027/$key.mp4"],
            'webm' => [$key, $newYear, 'webm', "2027/$key.webm"],
            'unknown extension falls back to mp4' => [$key, $newYear, 'avi', "2027/$key.mp4"],
        ];
    }

    /** @dataProvider fitsCases */
    public function testFits(array $sizes, int $size, bool $expected): void
    {
        $this->assertSame($expected, work_video_fits($sizes, $size));
    }

    public function fitsCases(): array
    {
        $cases = [
            [[], 268435456, true], [[], 268435457, false], [[], 0, false], [[], -1, false],
            [[10, 20], 268435426, true], [[10, 20], 268435427, false], [[1, 2, 3], 1, false],
        ];
        $result = [];
        foreach ($cases as [$sizes, $size, $allowed]) {
            $result['limit ' . implode('+', $sizes) . '+' . $size] = [$sizes, $size, $allowed];
        }
        return $result;
    }

    /** @dataProvider formatCases */
    public function testFormat(array $streams, bool $expected): void
    {
        $format = ['format_name' => 'mov,mp4,m4a,3gp,3g2,mj2', 'tags' => ['major_brand' => 'isom']];
        $this->assertSame($expected, work_video_format(['format' => $format, 'streams' => $streams]));
    }

    public function formatCases(): array
    {
        $video = ['codec_type' => 'video', 'codec_name' => 'h264'];
        $audio = ['codec_type' => 'audio', 'codec_name' => 'aac'];
        return [
            'silent video' => [[$video], true],
            'aac' => [[$video, $audio], true],
            'audio only' => [[$audio], false],
            'HEVC' => [[['codec_type' => 'video', 'codec_name' => 'hevc']], false],
            'cover art only' => [[$video + ['disposition' => ['attached_pic' => 1]], $audio], false],
            'MP3 track' => [[$video, ['codec_type' => 'audio', 'codec_name' => 'mp3']], false],
            'no streams' => [[], false],
            'second unsupported video' => [[$video, ['codec_type' => 'video', 'codec_name' => 'av1']], false],
        ];
    }

    public function testFormatRejectsQuickTimeAndWebMMismatch(): void
    {
        $video = ['codec_type' => 'video', 'codec_name' => 'h264'];
        $streams = [$video];
        $format = ['format_name' => 'mov,mp4,m4a,3gp,3g2,mj2', 'tags' => ['major_brand' => 'qt  ']];
        $this->assertFalse(work_video_format(compact('format', 'streams')), 'reject QuickTime MOV');

        $format['format_name'] = 'matroska,webm';
        $format['tags']['major_brand'] = 'isom';
        $this->assertFalse(work_video_format(compact('format', 'streams'), 'webm'), 'reject H.264 in WebM');
    }

    /** @dataProvider webmFormatCases */
    public function testWebmFormat(array $streams, string $docType, bool $expected): void
    {
        $format = ['format_name' => 'matroska,webm'];
        $this->assertSame($expected, work_video_format(['format' => $format, 'streams' => $streams], $docType));
    }

    public function webmFormatCases(): array
    {
        $vp9 = ['codec_type' => 'video', 'codec_name' => 'vp9'];
        $opus = ['codec_type' => 'audio', 'codec_name' => 'opus'];
        return [
            'vp9 opus' => [[$vp9, $opus], 'webm', true],
            'vp8 vorbis' => [[['codec_type' => 'video', 'codec_name' => 'vp8'], ['codec_type' => 'audio', 'codec_name' => 'vorbis']], 'webm', true],
            'av1 silent' => [[['codec_type' => 'video', 'codec_name' => 'av1']], 'webm', true],
            'vp9 aac' => [[$vp9, ['codec_type' => 'audio', 'codec_name' => 'aac']], 'webm', false],
            'audio only' => [[$opus], 'webm', false],
            'h264' => [[['codec_type' => 'video', 'codec_name' => 'h264']], 'webm', false],
            'matroska doc type' => [[$vp9, $opus], 'matroska', false],
            'missing doc type' => [[$vp9, $opus], '', false],
            'cover art only' => [[$vp9 + ['disposition' => ['attached_pic' => 1]], $opus], 'webm', false],
        ];
    }

    public function testEbmlDocType(): void
    {
        $ebml = "\x1A\x45\xDF\xA3\x9F";
        $this->assertSame('webm', work_video_ebml_doctype($ebml . "\x42\x86\x81\x02" . "\x42\x82\x84webm"));
        $this->assertSame('matroska', work_video_ebml_doctype($ebml . "\x42\x82\x88matroska"));
        $this->assertSame('', work_video_ebml_doctype("not ebml \x42\x82\x84webm"));
        $this->assertSame('', work_video_ebml_doctype($ebml));
    }

    /** @dataProvider publicCases */
    public function testIsPublic(int $status, bool $voting, bool $release, bool $votingAvailable, bool $releaseAvailable, bool $expected): void
    {
        $work = ['status' => $status, 'status_info' => ['voting' => $voting, 'release' => $release]];
        $compo = ['voting_status' => ['available' => $votingAvailable], 'release_status' => ['available' => $releaseAvailable]];
        $this->assertSame($expected, work_is_public($work, $compo));
    }

    public function publicCases(): array
    {
        return [
            'unchecked' => [0, false, false, true, false, false],
            'voting' => [1, true, true, true, false, true],
            'release' => [1, true, true, false, true, true],
            'before voting' => [1, true, true, false, false, false],
            'out of compo' => [4, false, true, true, false, true],
            'withdrawn' => [6, false, false, false, true, false],
        ];
    }

    public function testUploadLifecycle(): void
    {
        $dir = $this->tmpDir();
        $uploads = new WorkVideoUploads($dir, 12, 42);
        $token = $uploads->start('demo.mp4', 1048579, 'Demo');
        $chunk = str_repeat('a', 1048576);
        $this->assertSame('chunk', $this->rejection(fn() => $uploads->append($token, 1048576, 'end')), 'no out of order');
        $this->assertSame('chunk', $this->rejection(fn() => $uploads->append($token, 0, 'abc')), 'wrong chunk length');
        $this->assertSame(1048576, $uploads->append($token, 0, $chunk), 'first chunk');
        $this->assertSame(1048576, $uploads->append($token, 0, $chunk), 'same chunk after lost response');
        $this->assertSame('chunk', $this->rejection(fn() => $uploads->complete($token)), 'incomplete file');
        $this->assertSame(
            'expired',
            $this->rejection(fn() => (new WorkVideoUploads($dir, 12, 43))->append($token, 1048576, 'end')),
            'wrong user'
        );
        $this->assertSame(
            'expired',
            $this->rejection(fn() => (new WorkVideoUploads($dir, 13, 42))->append($token, 1048576, 'end')),
            'wrong work'
        );
        $this->assertSame(1048579, $uploads->append($token, 1048576, 'end'), 'last chunk');
        $data = $uploads->complete($token);
        $this->assertTrue(file_get_contents($data['path']) === $chunk . 'end', 'exact bytes assembled');
        $this->assertSame('Demo', $data['title'], 'keeps label');
        $uploads->cancel($token);
        $this->assertSame([], glob($dir . '/*'), 'cancel purges all parts');
        $this->assertSame('expired', $this->rejection(fn() => $uploads->complete('../file')), 'bad token');
        $this->assertSame(
            'filename',
            $this->rejection(fn() => $uploads->start("x\u{10000}.mp4", 1, '')),
            'filename fits DB encoding'
        );
        $this->assertSame(
            'filename',
            $this->rejection(fn() => $uploads->start('clip.mkv', 1, '')),
            'unsupported container extension'
        );
        $webm = $uploads->start('clip.webm', 1, '');
        $this->assertSame(1, $uploads->append($webm, 0, 'x'), 'webm upload accepted');
        $uploads->cancel($webm);
        $large = $uploads->start('large.mp4', 268435456, '');
        $other = new WorkVideoUploads($dir, 12, 43);
        $this->assertSame(
            'busy',
            $this->rejection(fn() => $other->start('extra.mp4', 1, '')),
            'pending uploads bounded across uploaders'
        );
        $uploads->cancel($large);
        $uploads->start('demo.mp4', 100, '');
        foreach (glob($dir . '/*') as $path) {
            touch($path, time() - 86401);
        }
        $active = $uploads->start('new.mp4', 2, '');
        $uploads->cleanup();
        $this->assertSame(2, $uploads->append($active, 0, 'ok'), 'active upload retained');
        $uploads->cancel($active);
        $this->assertSame([], glob($dir . '/*'), 'abandoned upload gone');
    }

    /** @dataProvider urlFilenameCases */
    public function testUrlFilename(string $url, string $expected): void
    {
        $this->assertSame($expected, work_video_url_filename($url));
    }

    public function urlFilenameCases(): array
    {
        $long = str_repeat('x', 300);
        return [
            'http://example.com/videos/My%20Clip.mp4?token=1' => ['http://example.com/videos/My%20Clip.mp4?token=1', 'My Clip.mp4'],
            'https://example.com/video/' => ['https://example.com/video/', 'video.mp4'],
            'https://example.com/' => ['https://example.com/', 'video.mp4'],
            'https://example.com/download?id=1' => ['https://example.com/download?id=1', 'download'],
            'https://example.com/a%0Ab.mp4' => ['https://example.com/a%0Ab.mp4', 'ab.mp4'],
            'https://example.com/' . $long . '.mp4' => ['https://example.com/' . $long . '.mp4', str_repeat('x', 255)],
        ];
    }

    /** @dataProvider urlPolicyCases */
    public function testUrlPolicy(string $url, bool $valid): void
    {
        $this->assertSame($valid, $this->rejection(fn() => work_video_url_parse($url)) === null);
    }

    public function urlPolicyCases(): array
    {
        $raw = [
            ['http://example.com/a', true],
            ['https://example.com:443/a?b=1', true],
            ['https://example.com:8443/a', false],
            ['ftp://example.com/a', false],
            ['http://user:pass@example.com/a', false],
            ['http:///a', false],
            ['http://example.com/a b', false],
            ['http://example.com/a\\b', false],
            ['http://example.com/' . str_repeat('a', 2048), false],
        ];
        $cases = [];
        foreach ($raw as [$url, $valid]) {
            $cases['url policy ' . substr($url, 0, 40)] = [$url, $valid];
        }
        return $cases;
    }

    /** @dataProvider ipCases */
    public function testIpPolicy(string $ip, bool $allowed): void
    {
        $this->assertSame($allowed, work_video_ip_allowed($ip));
    }

    public function ipCases(): array
    {
        $pairs = [
            ['8.8.8.8', true], ['2606:4700:4700::1111', true],
            ['127.0.0.1', true], ['10.0.0.1', true], ['172.16.1.1', true], ['192.168.1.1', true],
            ['169.254.169.254', true], ['100.64.0.1', true], ['::1', true], ['fc00::1', true],
            ['fe80::1', true], ['2001:db8::1', true], ['::ffff:127.0.0.1', true],
            ['not-an-ip', false], ['999.1.1.1', false], ['', false],
        ];
        $cases = [];
        foreach ($pairs as [$ip, $allowed]) {
            $cases['ip policy ' . $ip] = [$ip, $allowed];
        }
        return $cases;
    }

    public function testUrlResolutionAndJoin(): void
    {
        $this->assertSame(['127.0.0.1'], work_video_url_resolve('127.0.0.1', 80), 'private literal resolves');
        $this->assertSame(
            'https://example.com/a/b.mp4',
            work_video_url_join('https://example.com/a/page', 'b.mp4'),
            'redirect join relative'
        );
        $this->assertSame(
            'https://example.com/b.mp4',
            work_video_url_join('https://example.com/a/page', '/b.mp4'),
            'redirect join root'
        );
        $this->assertSame(
            'https://example.com/a/page?x=1',
            work_video_url_join('https://example.com/a/page', '?x=1'),
            'redirect join query'
        );
    }

    public function testDownloadRejections(): void
    {
        $dl = $this->tmpDir() . '/download.bin';
        $this->assertSame('url', $this->rejection(fn() => work_video_download_url('ftp://127.0.0.1/a', $dl, 10)), 'download rejects invalid URL');
        $this->assertFalse(file_exists($dl), 'download failure removes temp file');
        $this->assertSame('limit', $this->rejection(fn() => work_video_download_url('http://example.com/a', $dl, 0)), 'download rejects empty limit');
    }
}
