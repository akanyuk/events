<?php
// Run: php tests/video_player_test.php

class NFW {
    public $user = ['id' => 1];
    public $current_language = 'Russian';

    public static function i() {
        static $instance;
        return $instance ?? ($instance = new self());
    }

    public function registerFunction($name) {}

    public function getLang($name) {
        require dirname(dirname(__DIR__)) . '/src/lang/' . $this->current_language . '/' . $name . '.php';
        return ${'lang_' . $name};
    }
}

class events {
    public static function getManaged() {
        return [];
    }
}

class works_video {
    public static function forWork(int $workId): array {
        if ($workId === 44) return [['id' => 80, 'title' => '']];
        if ($workId === 45) return [['id' => 81, 'title' => 'Solo']];
        if ($workId !== 42) return [];
        return [
            ['id' => 31, 'title' => '', 'filename' => 'private-a.mp4', 'filesize' => 123],
            ['id' => 12, 'title' => '<b>"Title" & demo</b>', 'filename' => 'private-b.mp4', 'filesize' => 456],
            ['id' => 16, 'title' => '  ', 'filename' => 'private-c.mp4', 'filesize' => 987],
        ];
    }
}

function cache_media($file, $width) {
    return $file['url'];
}

require_once dirname(dirname(__DIR__)) . '/src/functions/display_work_media.php';

$failures = $assertions = 0;
function assert_same(string $name, $expected, $actual): void {
    global $failures, $assertions;
    $assertions++;
    if ($expected === $actual) {
        echo "ok - $name\n";
    } else {
        $failures++;
        echo "not ok - $name\n    expected: " . var_export($expected, true) . "\n    actual: " . var_export($actual, true) . "\n";
    }
}

function parse_html(string $html): DOMDocument {
    $doc = new DOMDocument();
    $doc->loadHTML('<meta charset="utf-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    return $doc;
}

$work = [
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

foreach ([['preview', true], ['voting', true], ['voting', false], ['release', true], ['release', false]] as [$rel, $single]) {
    $case = $rel . ($single ? ' single' : ' list');
    $html = display_work_media($work, compact('rel', 'single'));
    $xpath = new DOMXPath(parse_html($html));
    $labels = $sources = $posters = [];
    foreach ($xpath->query('//ul//a') as $tab) {
        $labels[] = $tab->textContent;
        $video = parse_html($tab->getAttribute('data-iframe'))->getElementsByTagName('video')->item(0);
        if (!$video) continue;
        $src = $video->getAttribute('src');
        $sources[] = $src;
        $posters[] = $video->getAttribute('poster');
        assert_same("$case $src: controls without autoplay or preload", [true, false, 'none'],
            [$video->hasAttribute('controls'), $video->hasAttribute('autoplay'), $video->getAttribute('preload')]);
        assert_same("$case $src: player matches its tab", [$tab->getAttribute('href'), $tab->textContent],
            [$src, $video->getAttribute('aria-label')]);
    }
    assert_same("$case: cover is not a separate tab; other image stays", ['Screen', 'Видео 1', '<b>"Title" & demo</b>', 'Видео 3', 'YouTube', 'Rutube'], $labels);
    assert_same("$case: cover is poster only on first video", ['/cover.jpg', '', ''], $posters);
    assert_same("$case: multiple tabs keep the switcher visible", true,
        strpos($xpath->document->getElementsByTagName('ul')->item(0)->getAttribute('style'), 'display: flex') !== false);
    assert_same("$case: only video ids in upload order", ['/work_video?id=31', '/work_video?id=12', '/work_video?id=16'], $sources);
    assert_same("$case: no private filenames", false, strpos($html, 'private-'));
    assert_same("$case: VK remains an external link", 1, $xpath->query('//a[@href="https://vkvideo.ru/video123"]')->length);
}

function tab_video(DOMDocument $doc): ?DOMElement {
    $tab = (new DOMXPath($doc))->query('//ul//a')->item(0);
    return $tab ? parse_html($tab->getAttribute('data-iframe'))->getElementsByTagName('video')->item(0) : null;
}

NFW::i()->current_language = 'English';
$work['image_files'] = $work['links'] = [];
$html = display_work_media($work, ['rel' => 'preview']);
assert_same('video first with cover', 'Video 1', parse_html($html)->getElementsByTagName('a')->item(0)->textContent ?? null);
$work['id'] = 44;
$solo = parse_html(display_work_media($work, ['rel' => 'preview']));
assert_same('single caption without number', 'Video', $solo->getElementsByTagName('a')->item(0)->textContent ?? null);
assert_same('single tab hides the switcher', true, strpos($solo->getElementsByTagName('ul')->item(0)->getAttribute('style'), 'display: none') !== false);
assert_same('single video keeps cover as poster', '/cover.jpg', tab_video($solo)->getAttribute('poster'));
NFW::i()->current_language = 'Russian';
assert_same('single Russian caption without number', 'Видео', parse_html(display_work_media($work, ['rel' => 'preview']))->getElementsByTagName('a')->item(0)->textContent ?? null);
NFW::i()->current_language = 'English';
$work['id'] = 45;
$customSolo = parse_html(display_work_media($work, ['rel' => 'preview']));
assert_same('custom single caption is unchanged', 'Solo', $customSolo->getElementsByTagName('a')->item(0)->textContent ?? null);
assert_same('custom single tab hides the switcher', true, strpos($customSolo->getElementsByTagName('ul')->item(0)->getAttribute('style'), 'display: none') !== false);
$work['screenshot'] = false;
$work['id'] = 43;
$work['image_files'] = [['id' => 1, 'filename' => 'Cover', 'url' => '/cover.jpg'], ['id' => 2, 'filename' => 'Screen', 'url' => '/screen.png']];
$noVideos = display_work_media($work, ['rel' => 'preview']);
$doc = parse_html($noVideos);
assert_same('without videos the existing image tabs remain', ['Cover', 'Screen'],
    array_map(fn($a) => $a->textContent, iterator_to_array((new DOMXPath($doc))->query('//ul//a'))));
assert_same('two image tabs keep the switcher visible', true,
    strpos($doc->getElementsByTagName('ul')->item(0)->getAttribute('style'), 'display: flex') !== false);
assert_same('another work does not inherit videos', 0, parse_html($noVideos)->getElementsByTagName('video')->length);
$work['id'] = 44;
$work['image_files'] = [];
$noPoster = parse_html(display_work_media($work, ['rel' => 'preview']));
assert_same('no cover means no poster attribute', false, tab_video($noPoster)->hasAttribute('poster'));

echo "\n$assertions assertions, $failures failures\n";
exit($failures ? 1 : 0);
