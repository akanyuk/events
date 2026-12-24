<?php
$failures = $checks = 0;
function assert_same($name, $expected, $actual) {
    global $failures, $checks;
    ++$checks;
    if ($expected !== $actual) {
        ++$failures;
        echo "not ok - $name: ", var_export($actual, true), "\n";
    } else {
        echo "ok - $name\n";
    }
}
function rejection(callable $fn) {
    try {
        $fn();
        return null;
    } catch (RuntimeException $error) {
        return $error->getMessage();
    }
}
$helper = __DIR__ . '/../../src/helpers/work_video.inc.php';
if (!is_file($helper)) {
    echo "not ok - no video upload handler\n";
    exit(1);
}
require_once $helper;
$key = str_repeat('a', 32);
$newYear = mktime(0, 0, 0, 1, 1, 2027);
assert_same('before midnight', "2026/$key.mp4", work_video_relative_path($key, $newYear - 1));
assert_same('after midnight', "2027/$key.mp4", work_video_relative_path($key, $newYear));
foreach ([
    [[], 268435456, true], [[], 268435457, false], [[], 0, false], [[], -1, false],
    [[10, 20], 268435426, true], [[10, 20], 268435427, false], [[1, 2, 3], 1, false],
] as [$sizes, $size, $allowed]) {
    assert_same('limit ' . implode('+', $sizes) . '+' . $size, $allowed, work_video_fits($sizes, $size));
}
$video = ['codec_type' => 'video', 'codec_name' => 'h264'];
$audio = ['codec_type' => 'audio', 'codec_name' => 'aac'];
$format = ['format_name' => 'mov,mp4,m4a,3gp,3g2,mj2', 'tags' => ['major_brand' => 'isom']];
foreach ([
    ['silent video', [$video], true], ['aac', [$video, $audio], true], ['audio only', [$audio], false],
    ['HEVC', [['codec_type' => 'video', 'codec_name' => 'hevc']], false],
    ['cover art only', [$video + ['disposition' => ['attached_pic' => 1]], $audio], false],
    ['MP3 track', [$video, ['codec_type' => 'audio', 'codec_name' => 'mp3']], false],
    ['no streams', [], false], ['second unsupported video', [$video, ['codec_type' => 'video', 'codec_name' => 'av1']], false],
] as [$name, $streams, $allowed]) {
    assert_same($name, $allowed, work_video_format(['format' => $format, 'streams' => $streams]));
}
$streams = [$video];
$format['tags']['major_brand'] = 'qt  ';
assert_same('reject QuickTime MOV', false, work_video_format(compact('format', 'streams')));
$format['format_name'] = 'matroska,webm';
$format['tags']['major_brand'] = 'isom';
assert_same('reject WebM', false, work_video_format(compact('format', 'streams')));
foreach ([
    ['unchecked', 0, false, false, true, false, false], ['voting', 1, true, true, true, false, true],
    ['release', 1, true, true, false, true, true], ['before voting', 1, true, true, false, false, false],
    ['out of compo', 4, false, true, true, false, true], ['withdrawn', 6, false, false, false, true, false],
] as [$name, $status, $v, $r, $voting, $release, $expected]) {
    $work = ['status' => $status, 'status_info' => ['voting' => $v, 'release' => $r]];
    $compo = ['voting_status' => ['available' => $voting], 'release_status' => ['available' => $release]];
    assert_same($name, $expected, work_is_public($work, $compo));
}
$dir = sys_get_temp_dir() . '/wv-' . bin2hex(random_bytes(6));
mkdir($dir);
try {
    $uploads = new WorkVideoUploads($dir, 12, 42);
    $token = $uploads->start('demo.mp4', 1048579, 'Demo');
    $chunk = str_repeat('a', 1048576);
    assert_same('no out of order', 'chunk', rejection(fn() => $uploads->append($token, 1048576, 'end')));
    assert_same('wrong chunk length', 'chunk', rejection(fn() => $uploads->append($token, 0, 'abc')));
    assert_same('first chunk', 1048576, $uploads->append($token, 0, $chunk));
    assert_same('same chunk after lost response', 1048576, $uploads->append($token, 0, $chunk));
    assert_same('incomplete file', 'chunk', rejection(fn() => $uploads->complete($token)));
    assert_same('wrong user', 'expired', rejection(fn() => (new WorkVideoUploads($dir, 12, 43))->append($token, 1048576, 'end')));
    assert_same('wrong work', 'expired', rejection(fn() => (new WorkVideoUploads($dir, 13, 42))->append($token, 1048576, 'end')));
    assert_same('last chunk', 1048579, $uploads->append($token, 1048576, 'end'));
    $data = $uploads->complete($token);
    assert_same('exact bytes assembled', true, file_get_contents($data['path']) === $chunk . 'end');
    assert_same('keeps label', 'Demo', $data['title']);
    $uploads->cancel($token);
    assert_same('cancel purges all parts', [], glob($dir . '/*'));
    assert_same('bad token', 'expired', rejection(fn() => $uploads->complete('../file')));
    assert_same('filename fits DB encoding', 'filename', rejection(fn() => $uploads->start("x\u{10000}.mp4", 1, '')));
    $large = $uploads->start('large.mp4', 268435456, '');
    $other = new WorkVideoUploads($dir, 12, 43);
    assert_same('pending uploads bounded across uploaders', 'busy', rejection(fn() => $other->start('extra.mp4', 1, '')));
    $uploads->cancel($large);
    $uploads->start('demo.mp4', 100, '');
    foreach (glob($dir . '/*') as $path) touch($path, time() - 86401);
    $active = $uploads->start('new.mp4', 2, '');
    $uploads->cleanup();
    assert_same('active upload retained', 2, $uploads->append($active, 0, 'ok'));
    $uploads->cancel($active);
    assert_same('abandoned upload gone', [], glob($dir . '/*'));
} finally {
    foreach (glob($dir . '/*') as $path) unlink($path);
    rmdir($dir);
}
foreach ([
    ['http://example.com/videos/My%20Clip.mp4?token=1', 'My Clip.mp4'],
    ['https://example.com/video/', 'video.mp4'],
    ['https://example.com/', 'video.mp4'],
    ['https://example.com/download?id=1', 'download'],
    ['https://example.com/a%0Ab.mp4', 'ab.mp4'],
    ['https://example.com/' . str_repeat('x', 300) . '.mp4', str_repeat('x', 255)],
] as [$url, $name]) {
    assert_same('url filename ' . $url, $name, work_video_url_filename($url));
}
foreach ([
    ['http://example.com/a', true], ['https://example.com:443/a?b=1', true],
    ['https://example.com:8443/a', false], ['ftp://example.com/a', false],
    ['http://user:pass@example.com/a', false], ['http:///a', false],
    ['http://example.com/a b', false], ['http://example.com/a\\b', false],
    ['http://example.com/' . str_repeat('a', 2048), false],
] as [$url, $valid]) {
    assert_same('url policy ' . substr($url, 0, 40), $valid, rejection(fn() => work_video_url_parse($url)) === null);
}
foreach ([
    ['8.8.8.8', true], ['2606:4700:4700::1111', true],
    ['127.0.0.1', true], ['10.0.0.1', true], ['172.16.1.1', true], ['192.168.1.1', true],
    ['169.254.169.254', true], ['100.64.0.1', true], ['::1', true], ['fc00::1', true],
    ['fe80::1', true], ['2001:db8::1', true], ['::ffff:127.0.0.1', true],
    ['not-an-ip', false], ['999.1.1.1', false], ['', false],
] as [$ip, $allowed]) {
    assert_same('ip policy ' . $ip, $allowed, work_video_ip_allowed($ip));
}
assert_same('private literal resolves', ['127.0.0.1'], work_video_url_resolve('127.0.0.1', 80));
assert_same('redirect join relative', 'https://example.com/a/b.mp4', work_video_url_join('https://example.com/a/page', 'b.mp4'));
assert_same('redirect join root', 'https://example.com/b.mp4', work_video_url_join('https://example.com/a/page', '/b.mp4'));
assert_same('redirect join query', 'https://example.com/a/page?x=1', work_video_url_join('https://example.com/a/page', '?x=1'));
$dl = sys_get_temp_dir() . '/wv-dl-' . bin2hex(random_bytes(4));
assert_same('download rejects invalid URL', 'url', rejection(fn() => work_video_download_url('ftp://127.0.0.1/a', $dl, 10)));
assert_same('download failure removes temp file', false, file_exists($dl));
assert_same('download rejects empty limit', 'limit', rejection(fn() => work_video_download_url('http://example.com/a', $dl, 0)));
echo "$checks assertions, $failures failures\n";
exit($failures ? 1 : 0);
