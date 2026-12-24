<?php
/**
 * TAP-like tests for the pure Telegram outbox helpers.
 *
 * No database and no framework bootstrap: the helper must stay testable.
 */

require dirname(dirname(__DIR__)) . '/src/helpers/telegram_outbox.inc.php';

$failures = 0;

function assert_same($name, $expected, $actual) {
    global $failures;
    if ($expected === $actual) {
        echo "ok - $name\n";
        return;
    }

    $failures++;
    echo "not ok - $name\n";
    echo "  expected: " . var_export($expected, true) . "\n";
    echo "  actual:   " . var_export($actual, true) . "\n";
}

function assert_true($name, $actual) {
    assert_same($name, true, (bool) $actual);
}

function assert_contains($name, $needle, $haystack) {
    assert_true($name, strpos($haystack, $needle) !== false);
}

function assert_not_contains($name, $needle, $haystack) {
    assert_true($name, strpos($haystack, $needle) === false);
}

function assert_no_icons($name, $text) {
    foreach (['📥', '🗳', '🎬', '🏁'] as $icon) {
        assert_not_contains($name . ' has no ' . $icon, $icon, $text);
    }
}

$site = 'https://events.example.org';

// Escaping
assert_same('escapes HTML', 'a&lt;b&gt; &amp; &quot;q&quot;', telegram_escape('a<b> & "q"'));
assert_same('joins non-empty blocks', "one\n\ntwo", telegram_join_blocks(['one', '', 'two', "\n"]));

// Chat routing
$channels = [
    ['group' => 'retroscene', 'chat_id' => '-100111'],
    ['group' => 'the_event', 'chat_id' => '-100222'],
];
assert_same(
    'chat by alias group',
    '-100111',
    telegram_chat_id(['alias' => 'the_event', 'alias_group' => 'retroscene'], $channels, '-100999')
);
assert_same(
    'chat by event alias',
    '-100222',
    telegram_chat_id(['alias' => 'the_event', 'alias_group' => ''], $channels, '-100999')
);
assert_same(
    'chat fallback to default',
    '-100999',
    telegram_chat_id(['alias' => 'other', 'alias_group' => ''], $channels, '-100999')
);
assert_same(
    'chat nested map',
    '-100333',
    telegram_chat_id(['alias' => 'x', 'alias_group' => 'g'], ['chat' => ['g' => '-100333']], '')
);
assert_true('numeric chat id is valid', telegram_chat_is_valid('-1001234567890'));
assert_true('username chat id is valid', telegram_chat_is_valid('@retroscene_events'));
assert_same('empty chat id is invalid', false, telegram_chat_is_valid(''));

// Windows
assert_same('reception window is strict', true, telegram_window_open(100, 200, 150, false));
assert_same('reception boundary start is closed', false, telegram_window_open(100, 200, 100, false));
assert_same('reception boundary end is closed', false, telegram_window_open(100, 200, 200, false));
assert_same('voting window is inclusive', true, telegram_window_open(100, 200, 100, true));
assert_same('voting boundary end is inclusive', true, telegram_window_open(100, 200, 200, true));
assert_same('window without end is closed', false, telegram_window_open(100, 0, 150, true));
assert_same('dedup key', 'reception:12:100', telegram_window_key('reception', 12, 100));

// Expiry
assert_same('current work expires in a minute', 160, telegram_expires_at('current_work', 100, 0));
assert_same('coming up expires in five minutes', 400, telegram_expires_at('coming_up', 100, 0));
assert_same('compo end expires in five minutes', 400, telegram_expires_at('compo_end', 100, 0));
assert_same('reception expires with the window', 1000, telegram_expires_at('reception', 100, 1000));
assert_same('closed window expires now', 100, telegram_expires_at('voting', 100, 50));

// HMAC and timestamp window
$body = '{"action":"pull","ts":1700000000,"limit":1}';
$signature = telegram_outbox_sign($body, 'secret');
assert_same('signature is HMAC-SHA256', hash_hmac('sha256', "telegram-outbox\n" . $body, 'secret'), $signature);
assert_true('valid signature', telegram_outbox_verify($body, $signature, 'secret', 1700000100));
assert_same('expired timestamp rejected', false, telegram_outbox_verify($body, $signature, 'secret', 1700000400));
assert_same('bad signature rejected', false, telegram_outbox_verify($body, 'deadbeef', 'secret', 1700000000));

// Reception message
$reception = telegram_render_reception('-100111', [
    'title' => 'The competition',
    'reception_announce' => "Bring your best!\nRead the rules.",
    'reception_to' => 1700000000,
], ['title' => 'Demo Party', 'alias' => 'the_event'], $site);
assert_same('reception uses sendMessage', 'sendMessage', $reception['method']);
assert_contains('reception title', 'Reception is open: <b>The competition</b>', $reception['params']['text']);
assert_contains('reception event', 'Demo Party', $reception['params']['text']);
assert_contains('reception announce', "Bring your best!\nRead the rules.", $reception['params']['text']);
assert_contains('reception deadline', 'Deadline: ' . date('d.m.Y H:i', 1700000000), $reception['params']['text']);
assert_contains('reception submit link', $site . '/cabinet/works_add?event=the_event', $reception['params']['text']);
assert_same('reception parse mode', 'HTML', $reception['params']['parse_mode']);

$receptionEmpty = telegram_render_reception('-100111', [
    'title' => '<Bad>',
    'reception_announce' => '',
], ['title' => 'Event', 'alias' => 'e'], $site);
assert_contains('empty announce escaped title', '&lt;Bad&gt;', $receptionEmpty['params']['text']);
assert_not_contains('empty announce omitted', "Deadline:", $receptionEmpty['params']['text']);

// Voting message
$voting = telegram_render_voting('-100111', [
    'title' => 'Compo',
    'alias' => 'compo',
    'voting_to' => 1700000000,
], ['title' => 'Demo Party', 'alias' => 'the_event'], 3, $site);
assert_contains('voting title', 'Voting is open: <b>Compo</b>', $voting['params']['text']);
assert_contains('voting meta', '3 works · voting closes ' . date('d.m.Y H:i', 1700000000), $voting['params']['text']);
assert_contains('voting link', $site . '/the_event/compo', $voting['params']['text']);

$votingZero = telegram_render_voting('-100111', [
    'title' => 'Compo',
    'alias' => 'compo',
    'voting_to' => 0,
], ['title' => 'Demo Party', 'alias' => 'the_event'], 0, $site);
assert_not_contains('zero works omitted', '0 works', $votingZero['params']['text']);
assert_not_contains('missing voting end omitted', 'voting closes', $votingZero['params']['text']);

// COMING UP
$coming = telegram_render_coming_up('-100111', ['title' => 'Demo Party', 'alias' => 'the_event'], [
    'title' => 'Coming Up',
    'description' => 'The competition',
], $site);
assert_contains('coming up title', '<b>Coming Up</b> — The competition', $coming['params']['text']);
assert_contains('coming up link', $site . '/live_voting/the_event', $coming['params']['text']);

$comingEmpty = telegram_render_coming_up('-100111', ['title' => 'Demo Party', 'alias' => 'the_event'], [
    'title' => '',
    'description' => '',
], $site);
assert_contains('coming up default title', '<b>Coming Up</b>', $comingEmpty['params']['text']);
assert_not_contains('coming up empty description', ' — ', $comingEmpty['params']['text']);

// COMPO END
$compoEnd = telegram_render_compo_end('-100111', ['title' => 'Demo Party', 'alias' => 'the_event'], [
    'title' => 'Compo End',
    'description' => 'The competition',
], $site);
assert_contains('compo end title', '<b>Compo End</b> — The competition', $compoEnd['params']['text']);
assert_not_contains('compo end has no live link', 'Live voting:', $compoEnd['params']['text']);

$compoEndEmpty = telegram_render_compo_end('-100111', ['title' => 'Demo Party', 'alias' => 'the_event'], [
    'title' => '',
    'description' => '',
], $site);
assert_contains('compo end default title', '<b>Compo End</b>', $compoEndEmpty['params']['text']);
assert_not_contains('compo end empty description', ' — ', $compoEndEmpty['params']['text']);

// Current work
$current = telegram_render_current_work('-100111', ['title' => 'Demo Party', 'alias' => 'the_event'], [
    'title' => 'A demo',
    'position' => 5,
    'competition_title' => 'Compo',
    'screenshot' => '/cache/demo.jpg',
], $site);
assert_same('current work uses photo', 'sendPhoto', $current['method']);
assert_same('current work absolute photo', $site . '/cache/demo.jpg', $current['params']['photo']);
assert_contains('current work caption', 'Now showing: <b>5. A demo</b>', $current['params']['caption']);
assert_contains('current work compo', 'Compo — Demo Party', $current['params']['caption']);
assert_not_contains('current work hides author', 'by ', $current['params']['caption']);

$currentText = telegram_render_current_work('-100111', ['title' => 'Demo Party', 'alias' => 'the_event'], [
    'title' => 'A demo',
    'position' => 0,
    'competition_title' => 'Compo',
    'screenshot' => '',
], $site);
assert_same('current work without photo uses text', 'sendMessage', $currentText['method']);
assert_contains('current work without position', 'Now showing: <b>A demo</b>', $currentText['params']['text']);
assert_same('current work text is present', true, isset($currentText['params']['text']));

assert_same('absolute url keeps https', 'https://cdn.example.org/a.jpg', telegram_absolute_url('https://cdn.example.org/a.jpg', $site));
assert_same('absolute url prefixes relative', $site . '/a.jpg', telegram_absolute_url('a.jpg', $site));

assert_no_icons('reception', $reception['params']['text']);
assert_no_icons('voting', $voting['params']['text']);
assert_no_icons('coming up', $coming['params']['text']);
assert_no_icons('compo end', $compoEnd['params']['text']);
assert_no_icons('current work', $current['params']['caption']);
assert_no_icons('current work text', $currentText['params']['text']);

$json = telegram_outbox_payload(['chat_id' => '-1001', 'text' => 'Привет']);
assert_contains('payload is JSON', '"chat_id":"-1001"', $json);
$decodedPayload = json_decode($json, true);
assert_same('payload decodes unicode', 'Привет', $decodedPayload['text']);

echo $failures === 0 ? "1..all ok\n" : "1..$failures failures\n";
exit($failures === 0 ? 0 : 1);
