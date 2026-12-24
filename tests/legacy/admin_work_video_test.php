<?php
require_once __DIR__ . '/../../src/helpers/admin_work_video.inc.php';

$failures = 0;
function assert_same($name, $expected, $actual) {
    global $failures;
    if ($expected !== $actual) $failures++;
    echo ($expected === $actual ? 'ok' : 'not ok') . " - $name\n";
}

$id = 'Ab0_123-xyz';
assert_same('no links', false, admin_work_has_youtube([]));
foreach ([
    "https://www.youtube.com/watch?list=abc&v=$id&t=1",
    "https://youtu.be/$id?si=xyz",
    "//youtu.be/$id",
    "https://m.youtube.com/shorts/$id",
    "https://YouTube.com/live/$id#t=10",
    "https://www.youtube-nocookie.com/embed/$id",
    "http://youtube.com/embed/$id",
] as $url) {
    assert_same($url, true, admin_work_has_youtube([['url' => 'https://example.org'], ['url' => $url]]));
}
foreach ([
    '', 'https://youtube.com/@channel', "https://youtube.com/playlist?list=$id",
    "https://youtube.com.example.org/watch?v=$id", "https://notyoutu.be/$id",
    "https://youtube.com/channel/$id", "https://youtube.com/watch?v={$id}x",
    'https://youtube.com/watch?v=short', "https://youtu.be/$id/more",
    "https://example.org/?url=https://youtu.be/$id",
    'https://youtube.com/embed/videoseries?list=abc',
    'https://www.youtube-nocookie.com/embed/videoseries?list=abc',
    "ftp://youtu.be/$id",
] as $url) {
    assert_same('ignore ' . $url, false, admin_work_has_youtube([['url' => $url, 'title' => 'YouTube']]));
}
exit($failures ? 1 : 0);
