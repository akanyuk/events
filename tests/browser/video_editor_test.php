<?php
// No database or web server: render the real partial with an administrator's record.
class NFW {
    public static $language;

    public static function i() {
        return new self();
    }

    public function getLang($name) {
        throw new Exception('Admin video editor must not load translations');
    }
}

class works_video {
    public static function forWork($id) {
        if ($id !== 42) throw new Exception('Wrong work ID');
        return [
            ['id' => '5', 'filename' => '</script><img src=x>.mp4', 'title' => 'A "<title>"',
                'filesize' => '265289728', 'storage_key' => 'private-key'],
            ['id' => '6', 'filename' => 'demo.mp4', 'title' => '', 'filesize' => '1048576'],
        ];
    }
}

$failures = 0;
function assert_same($name, $expected, $actual) {
    global $failures;
    if ($expected === $actual) {
        echo "ok - $name\n";
    } else {
        $failures++;
        echo "not ok - $name: " . var_export($actual, true) . "\n";
    }
}

$Module = (object) ['record' => ['id' => '42']];
$partial = __DIR__ . '/../../src/templates/works/admin/_videos.tpl';
foreach (['English', 'Russian'] as $language) {
    NFW::$language = $language;
    ob_start();
    if (is_file($partial)) include $partial;
    $html = ob_get_clean();
    assert_same("$language: admin video controls are always English", true,
        strpos($html, '<legend>Videos</legend>') !== false && strpos($html, 'MP4 file') !== false);
    assert_same("$language: explain automatic upload instead of a separate button", true,
        strpos($html, 'Upload starts automatically when you select a file.') !== false
        && strpos($html, 'id="video-upload"') === false);
    assert_same("$language: admin video controls have no Russian text", false,
        (bool) preg_match('~Видео|Загрузить|Подпись|Удалить~u', $html));
    assert_same("$language: no storage keys or executable filenames", false, (bool) preg_match('~private-key|</script><img~i', $html));
    assert_same("$language: no caption field before upload", false, strpos($html, 'id="video-title"') !== false);
    assert_same("$language: URL upload controls are present", true,
        strpos($html, 'id="video-url"') !== false && strpos($html, 'Video URL') !== false
        && strpos($html, 'Upload by URL') !== false);
}

$update = file_get_contents(__DIR__ . '/../../src/templates/works/admin/update.tpl');
assert_same('Videos section appears before Links', true,
    strpos($update, '_videos.tpl') !== false && strpos($update, '_videos.tpl') < strpos($update, 'works-update-links'));

if (trim((string) shell_exec('command -v chromium')) === '') {
    echo "skip - Chromium not installed; skipped upload interactions\n";
    exit($failures ? 1 : 77);
} else {
    // Bootstrap 3 forces inline-block on buttons, overriding their hidden attribute.
    $page = '<!doctype html><meta charset="utf-8"><style>.btn{display:inline-block}</style>'
        . '<form><input id="work" value="draft"></form>' . $html
        . '<script>' . file_get_contents(__DIR__ . '/video_editor_test.js') . '</script>';
    $uri = 'data:text/html;base64,' . base64_encode($page);
    $dom = shell_exec('chromium --headless --disable-background-networking --disable-gpu --virtual-time-budget=30000 --dump-dom ' . escapeshellarg($uri));
    preg_match('~<body>(.*?)</body>~s', (string) $dom, $match);
    assert_same('upload, resume, cancel, captions and deletion', 'PASS', substr($match[1] ?? '', 0, 250));
}
exit($failures ? 1 : 0);
