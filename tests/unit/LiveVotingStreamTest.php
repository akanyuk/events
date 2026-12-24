<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/live_voting_stream.inc.php';

/**
 * Unit tests for the stream live voting request helpers.
 */
class LiveVotingStreamTest extends TestCase
{
    private const BODY = '{"action":"state","alias":"dh2027winter","ts":1760000000}';
    private const SECRET = 'test-secret';

    public function testCanonicalAndSignature(): void
    {
        $this->assertSame("stream-live-voting\n" . self::BODY, live_voting_stream_canonical(self::BODY));
        $this->assertSame(
            '9139bf626129d93429777dc23e5353bdb0b77585c71782e3b2d6fb3e8fc47c8f',
            live_voting_stream_sign(self::BODY, self::SECRET)
        );
    }

    public function testVerify(): void
    {
        $signature = live_voting_stream_sign(self::BODY, self::SECRET);

        $this->assertTrue(live_voting_stream_verify(self::BODY, $signature, self::SECRET, 1760000000), 'verify ok');
        $this->assertFalse(
            live_voting_stream_verify(self::BODY, $signature, self::SECRET, 1760000301),
            'verify expired'
        );
        $this->assertFalse(
            live_voting_stream_verify(self::BODY, live_voting_stream_sign(self::BODY, 'other'), self::SECRET, 1760000000),
            'verify wrong secret'
        );
        $this->assertTrue(
            live_voting_stream_verify(self::BODY, $signature, self::SECRET, 1760000300),
            'verify ttl boundary inclusive'
        );
        $this->assertFalse(
            live_voting_stream_verify(self::BODY, '', self::SECRET, 1760000000),
            'verify empty signature'
        );
        $this->assertFalse(
            live_voting_stream_verify(self::BODY, strtoupper($signature), self::SECRET, 1760000000),
            'verify uppercase signature'
        );
        $this->assertFalse(
            live_voting_stream_verify(
                'not-json',
                live_voting_stream_sign('not-json', self::SECRET),
                self::SECRET,
                1760000000
            ),
            'malformed verify'
        );
    }

    /** @dataProvider voteCases */
    public function testVoteValue($input, array $options, ?int $expected): void
    {
        $this->assertSame($expected, live_voting_stream_vote_value($input, $options));
    }

    public function voteCases(): array
    {
        return [
            'vote in options' => ['7', [1, 10, '7'], 7],
            'vote integer input' => [7, [7], 7],
            'vote clear' => ['0', [1, 10], 0],
            'vote outside options' => ['11', [1, 10], null],
            'vote non-integer' => ['7.5', [7], null],
            'vote trailing newline' => ["7\n", [7], null],
            'vote clear trailing newline' => ["0\n", [0, 7], null],
        ];
    }

    public function testBody(): void
    {
        $this->assertSame(
            '{"action":"state","alias":"demo","ts":1}',
            live_voting_stream_body(['action' => 'state', 'alias' => 'demo', 'ts' => 1])
        );
        $this->assertNull(live_voting_stream_body(['bad' => NAN]), 'bad body');
    }

    public function testPublicStateSortingAndCategory(): void
    {
        $state = [
            'works' => [
                2 => ['id' => 2, 'position' => 2, 'title' => 'B', 'competition_title' => 'Demo',
                    'competition_id' => 5, 'screenshot' => 'https://e/2.png', 'voting_options' => [1, 10],
                    'started_at' => 200],
                1 => ['id' => 1, 'position' => 1, 'title' => 'A', 'competition_title' => 'Demo',
                    'competition_id' => 5, 'screenshot' => '', 'voting_options' => [1, 10],
                    'started_at' => 100],
            ],
            'comingAnnounce' => ['title' => 'Coming Up', 'description' => 'Demo'],
        ];
        $public = live_voting_stream_public_state($state);

        $this->assertTrue($public['open'], 'open');
        $this->assertSame('Demo', $public['category'], 'category');
        $this->assertSame(1, $public['works'][0]['id'], 'first work id');
        $this->assertSame(200, $public['works'][1]['startedAt'], 'startedAt second');
        $this->assertSame(100, $public['works'][0]['startedAt'], 'startedAt first');
        $this->assertSame([1, 10], $public['works'][0]['options'], 'options');
        $this->assertSame('Coming Up', $public['coming']['title'], 'coming');
        $this->assertFalse(live_voting_stream_public_state([])['open'], 'empty state closed');
    }

    public function testExplicitCurrent(): void
    {
        $withCurrent = [
            'works' => [
                2 => ['id' => 2, 'position' => 2, 'title' => 'B', 'competition_title' => 'Demo',
                    'competitionTitle' => 'Demo', 'voting_options' => [1, 10], 'started_at' => 200],
                1 => ['id' => 1, 'position' => 1, 'title' => 'A', 'competition_title' => 'Demo',
                    'competitionTitle' => 'Demo', 'voting_options' => [1, 10], 'started_at' => 100],
            ],
            'currentWorkID' => 2,
        ];
        $public = live_voting_stream_public_state($withCurrent);

        $this->assertSame(2, $public['current'], 'current is explicit');
        $this->assertSame(
            'B',
            live_voting_stream_current_work($withCurrent['works'], 2)['title'],
            'current work helper'
        );
    }

    public function testCategoryAndCurrentFromAnnouncements(): void
    {
        $comingOnly = ['works' => [], 'comingAnnounce' => ['title' => 'Coming Up', 'description' => 'Demo']];
        $this->assertSame(
            'Demo',
            live_voting_stream_public_state($comingOnly)['category'],
            'category from coming'
        );
        $this->assertNull(
            live_voting_stream_public_state($comingOnly)['current'],
            'current null without works'
        );

        $endOnly = ['works' => [], 'endAnnounce' => ['title' => 'Compo End', 'description' => 'Demo']];
        $this->assertSame(
            'Demo',
            live_voting_stream_public_state($endOnly)['category'],
            'category from end'
        );
    }

    public function testCurrentOutsideWorksIsNull(): void
    {
        $stale = [
            'works' => [
                1 => ['id' => 1, 'position' => 1, 'title' => 'A', 'competition_title' => 'Demo',
                    'competitionTitle' => 'Demo', 'voting_options' => [1]],
            ],
            'currentWorkID' => 99,
        ];
        $this->assertNull(
            live_voting_stream_public_state($stale)['current'],
            'current not in works is null'
        );
    }

    public function testClientIpAndUserAgent(): void
    {
        $this->assertSame('203.0.113.9', live_voting_stream_client_ip('203.0.113.9'), 'ip valid');
        $this->assertSame('', live_voting_stream_client_ip('not-an-ip'), 'ip invalid');
        $this->assertSame(512, strlen(live_voting_stream_user_agent(str_repeat('a', 600))), 'ua truncated');
    }
}
