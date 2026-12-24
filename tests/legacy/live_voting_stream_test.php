<?php
/**
 * Unit tests for the stream live voting request helpers.
 *
 * Run: php tests/live_voting_stream_test.php
 */

require_once dirname(dirname(__DIR__)) . '/src/helpers/live_voting_stream.inc.php';

$failures = 0;
$assertions = 0;

function assert_same(string $name, $expected, $actual): void {
    global $failures, $assertions;
    $assertions++;
    if ($expected === $actual) {
        echo "ok - $name\n";
    } else {
        $failures++;
        echo "not ok - $name\n";
        echo "    expected: " . var_export($expected, true) . "\n";
        echo "    actual:   " . var_export($actual, true) . "\n";
    }
}

$body = '{"action":"state","alias":"dh2027winter","ts":1760000000}';
assert_same('canonical prefix', "stream-live-voting\n".$body, live_voting_stream_canonical($body));
assert_same('known signature', '9139bf626129d93429777dc23e5353bdb0b77585c71782e3b2d6fb3e8fc47c8f',
    live_voting_stream_sign($body, 'test-secret'));
assert_same('verify ok', true, live_voting_stream_verify($body,
    live_voting_stream_sign($body, 'test-secret'), 'test-secret', 1760000000));
assert_same('verify expired', false, live_voting_stream_verify($body,
    live_voting_stream_sign($body, 'test-secret'), 'test-secret', 1760000301));
assert_same('verify wrong secret', false, live_voting_stream_verify($body,
    live_voting_stream_sign($body, 'other'), 'test-secret', 1760000000));
assert_same('verify ttl boundary inclusive', true, live_voting_stream_verify($body,
    live_voting_stream_sign($body, 'test-secret'), 'test-secret', 1760000300));
assert_same('verify empty signature', false, live_voting_stream_verify($body, '', 'test-secret', 1760000000));
assert_same('verify uppercase signature', false, live_voting_stream_verify($body,
    strtoupper(live_voting_stream_sign($body, 'test-secret')), 'test-secret', 1760000000));
assert_same('vote in options', 7, live_voting_stream_vote_value('7', [1, 10, '7']));
assert_same('vote integer input', 7, live_voting_stream_vote_value(7, [7]));
assert_same('vote clear', 0, live_voting_stream_vote_value('0', [1, 10]));
assert_same('vote outside options', null, live_voting_stream_vote_value('11', [1, 10]));
assert_same('vote non-integer', null, live_voting_stream_vote_value('7.5', [7]));
assert_same('vote trailing newline', null, live_voting_stream_vote_value("7\n", [7]));
assert_same('vote clear trailing newline', null, live_voting_stream_vote_value("0\n", [0, 7]));
assert_same('body roundtrip', '{"action":"state","alias":"demo","ts":1}', live_voting_stream_body(['action'=>'state','alias'=>'demo','ts'=>1]));
assert_same('bad body', null, live_voting_stream_body(['bad'=>NAN]));
assert_same('malformed verify', false, live_voting_stream_verify('not-json',
    live_voting_stream_sign('not-json', 'test-secret'), 'test-secret', 1760000000));

$state = [
    'works' => [
        2 => ['id'=>2,'position'=>2,'title'=>'B','competition_title'=>'Demo',
              'competition_id'=>5,'screenshot'=>'https://e/2.png','voting_options'=>[1,10],
              'started_at'=>200],
        1 => ['id'=>1,'position'=>1,'title'=>'A','competition_title'=>'Demo',
              'competition_id'=>5,'screenshot'=>'','voting_options'=>[1,10],
              'started_at'=>100],
    ],
    'comingAnnounce' => ['title'=>'Coming Up','description'=>'Demo'],
];
$public = live_voting_stream_public_state($state);
assert_same('open', true, $public['open']);
assert_same('category', 'Demo', $public['category']);
assert_same('first work id', 1, $public['works'][0]['id']);
assert_same('startedAt second', 200, $public['works'][1]['startedAt']);
assert_same('startedAt first', 100, $public['works'][0]['startedAt']);
assert_same('options', [1, 10], $public['works'][0]['options']);
assert_same('coming', 'Coming Up', $public['coming']['title']);
assert_same('empty state closed', false, live_voting_stream_public_state([])['open']);

$withCurrent = [
    'works' => [
        2 => ['id'=>2,'position'=>2,'title'=>'B','competition_title'=>'Demo','competitionTitle'=>'Demo','voting_options'=>[1,10],'started_at'=>200],
        1 => ['id'=>1,'position'=>1,'title'=>'A','competition_title'=>'Demo','competitionTitle'=>'Demo','voting_options'=>[1,10],'started_at'=>100],
    ],
    'currentWorkID' => 2,
];
$public = live_voting_stream_public_state($withCurrent);
assert_same('current is explicit', 2, $public['current']);
assert_same('current work helper', 'B', live_voting_stream_current_work($withCurrent['works'], 2)['title']);

$comingOnly = ['works'=>[], 'comingAnnounce'=>['title'=>'Coming Up','description'=>'Demo']];
assert_same('category from coming', 'Demo', live_voting_stream_public_state($comingOnly)['category']);
assert_same('current null without works', null, live_voting_stream_public_state($comingOnly)['current']);

$endOnly = ['works'=>[], 'endAnnounce'=>['title'=>'Compo End','description'=>'Demo']];
assert_same('category from end', 'Demo', live_voting_stream_public_state($endOnly)['category']);

$stale = ['works'=>[1=>['id'=>1,'position'=>1,'title'=>'A','competition_title'=>'Demo','competitionTitle'=>'Demo','voting_options'=>[1]]], 'currentWorkID'=>99];
assert_same('current not in works is null', null, live_voting_stream_public_state($stale)['current']);

assert_same('ip valid', '203.0.113.9', live_voting_stream_client_ip('203.0.113.9'));
assert_same('ip invalid', '', live_voting_stream_client_ip('not-an-ip'));
assert_same('ua truncated', 512, strlen(live_voting_stream_user_agent(str_repeat('a', 600))));

echo "\n$assertions assertions, $failures failures\n";
exit($failures ? 1 : 0);
