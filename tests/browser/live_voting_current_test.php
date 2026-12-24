<?php
/**
 * Browser test for the public live voting page: the current work gets the
 * CURRENT badge and highlight from the explicit `state.current`.
 *
 * Run directly or via tests/run.sh browser. Skips (exit 77) without Chromium.
 */

define('SRC_ROOT', dirname(__DIR__, 2) . '/src');

if (trim((string) shell_exec('command -v chromium')) === '') {
    echo "skip - Chromium not installed\n";
    exit(77);
}

require_once __DIR__ . '/../support/video_player_fixtures.php';

$event = ['id' => 7];
$title = 'Live Voting';
ob_start();
require SRC_ROOT . '/templates/live_voting/main/live_voting.tpl';
$template = ob_get_clean();

$state = [
    'open' => true,
    'current' => 2,
    'currentAnnounce' => 'NOW: 2. Second work',
    'comingAnnounce' => null,
    'endAnnounce' => null,
    'category' => 'Demo',
    'works' => [
        ['id' => 1, 'title' => 'First work', 'position' => 1, 'startedAt' => 100, 'screenshot' => '', 'options' => [1, 2]],
        ['id' => 2, 'title' => 'Second work', 'position' => 2, 'startedAt' => 200, 'screenshot' => '', 'options' => [1, 2]],
    ],
];
$stub = '<script>window.fetch = function () { return Promise.resolve({ json: function () { return Promise.resolve({ liveVoting: '
    . json_encode($state) . ' }); } }); };</script>';
$page = '<!doctype html><meta charset="utf-8">' . $stub . $template;

$uri = 'data:text/html;base64,' . base64_encode($page);
$dom = (string) shell_exec(
    'chromium --headless --disable-background-networking --disable-gpu --virtual-time-budget=3000 --dump-dom '
    . escapeshellarg($uri)
);

$doc = new DOMDocument();
$doc->loadHTML('<?xml encoding="utf-8">' . $dom, LIBXML_NOERROR | LIBXML_NOWARNING);
$xpath = new DOMXPath($doc);

$failures = 0;
$check = function (string $name, bool $condition) use (&$failures) {
    if ($condition) {
        echo "ok - $name\n";
    } else {
        echo "not ok - $name\n";
        $failures++;
    }
};

$current = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " live-voting-current ")]');
$check('exactly one current work tile', $current->length === 1);
$check('current tile is the second work', $current->length === 1 && strpos($current->item(0)->textContent, '2. Second work') !== false);
$check('current tile has the CURRENT badge', $current->length === 1 && strpos($current->item(0)->textContent, 'CURRENT') !== false);
$check('first work is not marked current', strpos($doc->saveHTML(), 'First work') !== false && ($current->length === 0 || strpos($current->item(0)->textContent, 'First work') === false));
$announce = $xpath->query('//*[@id="current-announce"]');
$check('current announcement is shown', $announce->length === 1 && strpos($announce->item(0)->textContent, 'NOW: 2. Second work') !== false);
$check('works container rendered both works', strpos($xpath->query('//*[@id="live-voting-works"]')->item(0)->textContent, 'First work') !== false);

exit($failures ? 1 : 0);
