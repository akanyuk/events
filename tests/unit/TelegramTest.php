<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/telegram_outbox.inc.php';

/**
 * Tests for the pure Telegram outbox helpers.
 *
 * No database and no framework bootstrap: the helper must stay testable.
 */
class TelegramTest extends TestCase
{
    private const SITE = 'https://events.example.org';

    public function testEscapeAndJoin(): void
    {
        $this->assertSame('a&lt;b&gt; &amp; &quot;q&quot;', telegram_escape('a<b> & "q"'), 'escapes HTML');
        $this->assertSame("one\n\ntwo", telegram_join_blocks(['one', '', 'two', "\n"]), 'joins non-empty blocks');
    }

    /** @dataProvider chatIdCases */
    public function testChatId(array $event, $channels, string $default, string $expected): void
    {
        $this->assertSame($expected, telegram_chat_id($event, $channels, $default));
    }

    public function chatIdCases(): array
    {
        $channels = [
            ['group' => 'retroscene', 'chat_id' => '-100111'],
            ['group' => 'the_event', 'chat_id' => '-100222'],
        ];
        return [
            'chat by alias group' => [['alias' => 'the_event', 'alias_group' => 'retroscene'], $channels, '-100999', '-100111'],
            'chat by event alias' => [['alias' => 'the_event', 'alias_group' => ''], $channels, '-100999', '-100222'],
            'chat fallback to default' => [['alias' => 'other', 'alias_group' => ''], $channels, '-100999', '-100999'],
            'chat nested map' => [
                ['alias' => 'x', 'alias_group' => 'g'], ['chat' => ['g' => '-100333']], '', '-100333',
            ],
        ];
    }

    /** @dataProvider chatIdValidCases */
    public function testChatIdIsValid(string $chatId, bool $expected): void
    {
        $this->assertSame($expected, telegram_chat_is_valid($chatId));
    }

    public function chatIdValidCases(): array
    {
        return [
            'numeric chat id is valid' => ['-1001234567890', true],
            'username chat id is valid' => ['@retroscene_events', true],
            'empty chat id is invalid' => ['', false],
        ];
    }

    /** @dataProvider windowCases */
    public function testWindowOpen(int $from, int $to, int $now, bool $inclusive, bool $expected): void
    {
        $this->assertSame($expected, telegram_window_open($from, $to, $now, $inclusive));
    }

    public function windowCases(): array
    {
        return [
            'reception window is strict' => [100, 200, 150, false, true],
            'reception boundary start is closed' => [100, 200, 100, false, false],
            'reception boundary end is closed' => [100, 200, 200, false, false],
            'voting window is inclusive' => [100, 200, 100, true, true],
            'voting boundary end is inclusive' => [100, 200, 200, true, true],
            'window without end is closed' => [100, 0, 150, true, false],
        ];
    }

    public function testWindowKey(): void
    {
        $this->assertSame('reception:12:100', telegram_window_key('reception', 12, 100), 'dedup key');
    }

    /** @dataProvider expiryCases */
    public function testExpiresAt(string $kind, int $now, int $windowTo, int $expected): void
    {
        $this->assertSame($expected, telegram_expires_at($kind, $now, $windowTo));
    }

    public function expiryCases(): array
    {
        return [
            'current work expires in a minute' => ['current_work', 100, 0, 160],
            'coming up expires in five minutes' => ['coming_up', 100, 0, 400],
            'compo end expires in five minutes' => ['compo_end', 100, 0, 400],
            'reception expires with the window' => ['reception', 100, 1000, 1000],
            'closed window expires now' => ['voting', 100, 50, 100],
        ];
    }

    public function testSignAndVerify(): void
    {
        $body = '{"action":"pull","ts":1700000000,"limit":1}';
        $signature = telegram_outbox_sign($body, 'secret');

        $this->assertSame(hash_hmac('sha256', "telegram-outbox\n" . $body, 'secret'), $signature, 'signature is HMAC-SHA256');
        $this->assertTrue(telegram_outbox_verify($body, $signature, 'secret', 1700000100), 'valid signature');
        $this->assertFalse(telegram_outbox_verify($body, $signature, 'secret', 1700000400), 'expired timestamp rejected');
        $this->assertFalse(telegram_outbox_verify($body, 'deadbeef', 'secret', 1700000000), 'bad signature rejected');
    }

    public function testRenderReception(): void
    {
        $reception = telegram_render_reception('-100111', [
            'title' => 'The competition',
            'reception_announce' => "Bring your best!\nRead the rules.",
            'reception_to' => 1700000000,
        ], ['title' => 'Demo Party', 'alias' => 'the_event'], self::SITE);

        $this->assertSame('sendMessage', $reception['method'], 'reception uses sendMessage');
        $this->assertStringContainsString('Reception is open: <b>The competition</b>', $reception['params']['text'], 'reception title');
        $this->assertStringContainsString('Demo Party', $reception['params']['text'], 'reception event');
        $this->assertStringContainsString("Bring your best!\nRead the rules.", $reception['params']['text'], 'reception announce');
        $this->assertStringContainsString('Deadline: ' . date('d.m.Y H:i', 1700000000), $reception['params']['text'], 'reception deadline');
        $this->assertStringContainsString(self::SITE . '/cabinet/works_add?event=the_event', $reception['params']['text'], 'reception submit link');
        $this->assertSame('HTML', $reception['params']['parse_mode'], 'reception parse mode');
    }

    public function testRenderReceptionWithEmptyAnnounce(): void
    {
        $receptionEmpty = telegram_render_reception('-100111', [
            'title' => '<Bad>',
            'reception_announce' => '',
        ], ['title' => 'Event', 'alias' => 'e'], self::SITE);

        $this->assertStringContainsString('&lt;Bad&gt;', $receptionEmpty['params']['text'], 'empty announce escaped title');
        $this->assertStringNotContainsString('Deadline:', $receptionEmpty['params']['text'], 'empty announce omitted');
    }

    public function testRenderVoting(): void
    {
        $voting = telegram_render_voting('-100111', [
            'title' => 'Compo',
            'alias' => 'compo',
            'voting_to' => 1700000000,
        ], ['title' => 'Demo Party', 'alias' => 'the_event'], 3, self::SITE);

        $this->assertStringContainsString('Voting is open: <b>Compo</b>', $voting['params']['text'], 'voting title');
        $this->assertStringContainsString('3 works · voting closes ' . date('d.m.Y H:i', 1700000000), $voting['params']['text'], 'voting meta');
        $this->assertStringContainsString(self::SITE . '/the_event/compo', $voting['params']['text'], 'voting link');
    }

    public function testRenderVotingWithoutWorksAndDeadline(): void
    {
        $votingZero = telegram_render_voting('-100111', [
            'title' => 'Compo',
            'alias' => 'compo',
            'voting_to' => 0,
        ], ['title' => 'Demo Party', 'alias' => 'the_event'], 0, self::SITE);

        $this->assertStringNotContainsString('0 works', $votingZero['params']['text'], 'zero works omitted');
        $this->assertStringNotContainsString('voting closes', $votingZero['params']['text'], 'missing voting end omitted');
    }

    public function testRenderComingUp(): void
    {
        $coming = telegram_render_coming_up('-100111', ['title' => 'Demo Party', 'alias' => 'the_event'], [
            'title' => 'Coming Up',
            'description' => 'The competition',
        ], self::SITE);

        $this->assertStringContainsString('<b>Coming Up</b> — The competition', $coming['params']['text'], 'coming up title');
        $this->assertStringContainsString(self::SITE . '/live_voting/the_event', $coming['params']['text'], 'coming up link');
    }

    public function testRenderComingUpWithEmptyAnnouncement(): void
    {
        $comingEmpty = telegram_render_coming_up('-100111', ['title' => 'Demo Party', 'alias' => 'the_event'], [
            'title' => '',
            'description' => '',
        ], self::SITE);

        $this->assertStringContainsString('<b>Coming Up</b>', $comingEmpty['params']['text'], 'coming up default title');
        $this->assertStringNotContainsString(' — ', $comingEmpty['params']['text'], 'coming up empty description');
    }

    public function testRenderCompoEnd(): void
    {
        $compoEnd = telegram_render_compo_end('-100111', ['title' => 'Demo Party', 'alias' => 'the_event'], [
            'title' => 'Compo End',
            'description' => 'The competition',
        ], self::SITE);

        $this->assertStringContainsString('<b>Compo End</b> — The competition', $compoEnd['params']['text'], 'compo end title');
        $this->assertStringNotContainsString('Live voting:', $compoEnd['params']['text'], 'compo end has no live link');
    }

    public function testRenderCompoEndWithEmptyAnnouncement(): void
    {
        $compoEndEmpty = telegram_render_compo_end('-100111', ['title' => 'Demo Party', 'alias' => 'the_event'], [
            'title' => '',
            'description' => '',
        ], self::SITE);

        $this->assertStringContainsString('<b>Compo End</b>', $compoEndEmpty['params']['text'], 'compo end default title');
        $this->assertStringNotContainsString(' — ', $compoEndEmpty['params']['text'], 'compo end empty description');
    }

    public function testRenderCurrentWorkWithPhoto(): void
    {
        $current = telegram_render_current_work('-100111', ['title' => 'Demo Party', 'alias' => 'the_event'], [
            'title' => 'A demo',
            'position' => 5,
            'competition_title' => 'Compo',
            'screenshot' => '/cache/demo.jpg',
        ], self::SITE);

        $this->assertSame('sendPhoto', $current['method'], 'current work uses photo');
        $this->assertSame(self::SITE . '/cache/demo.jpg', $current['params']['photo'], 'current work absolute photo');
        $this->assertStringContainsString('Now showing: <b>5. A demo</b>', $current['params']['caption'], 'current work caption');
        $this->assertStringContainsString('Compo — Demo Party', $current['params']['caption'], 'current work compo');
        $this->assertStringNotContainsString('by ', $current['params']['caption'], 'current work hides author');
    }

    public function testRenderCurrentWorkWithoutPhoto(): void
    {
        $currentText = telegram_render_current_work('-100111', ['title' => 'Demo Party', 'alias' => 'the_event'], [
            'title' => 'A demo',
            'position' => 0,
            'competition_title' => 'Compo',
            'screenshot' => '',
        ], self::SITE);

        $this->assertSame('sendMessage', $currentText['method'], 'current work without photo uses text');
        $this->assertStringContainsString('Now showing: <b>A demo</b>', $currentText['params']['text'], 'current work without position');
        $this->assertTrue(isset($currentText['params']['text']), 'current work text is present');
    }

    /** @dataProvider absoluteUrlCases */
    public function testAbsoluteUrl(string $url, string $expected): void
    {
        $this->assertSame($expected, telegram_absolute_url($url, self::SITE));
    }

    public function absoluteUrlCases(): array
    {
        return [
            'absolute url keeps https' => ['https://cdn.example.org/a.jpg', 'https://cdn.example.org/a.jpg'],
            'absolute url prefixes relative' => ['a.jpg', self::SITE . '/a.jpg'],
        ];
    }

    /** @dataProvider messageTexts */
    public function testMessagesHaveNoIcons(string $text): void
    {
        foreach (['📥', '🗳', '🎬', '🏁'] as $icon) {
            $this->assertStringNotContainsString($icon, $text, 'has no ' . $icon);
        }
    }

    public function messageTexts(): array
    {
        $reception = telegram_render_reception('-100111', [
            'title' => 'The competition',
            'reception_announce' => "Bring your best!\nRead the rules.",
            'reception_to' => 1700000000,
        ], ['title' => 'Demo Party', 'alias' => 'the_event'], self::SITE)['params']['text'];
        $voting = telegram_render_voting('-100111', [
            'title' => 'Compo',
            'alias' => 'compo',
            'voting_to' => 1700000000,
        ], ['title' => 'Demo Party', 'alias' => 'the_event'], 3, self::SITE)['params']['text'];
        $coming = telegram_render_coming_up('-100111', ['title' => 'Demo Party', 'alias' => 'the_event'], [
            'title' => 'Coming Up',
            'description' => 'The competition',
        ], self::SITE)['params']['text'];
        $compoEnd = telegram_render_compo_end('-100111', ['title' => 'Demo Party', 'alias' => 'the_event'], [
            'title' => 'Compo End',
            'description' => 'The competition',
        ], self::SITE)['params']['text'];
        $current = telegram_render_current_work('-100111', ['title' => 'Demo Party', 'alias' => 'the_event'], [
            'title' => 'A demo',
            'position' => 5,
            'competition_title' => 'Compo',
            'screenshot' => '/cache/demo.jpg',
        ], self::SITE)['params']['caption'];
        $currentText = telegram_render_current_work('-100111', ['title' => 'Demo Party', 'alias' => 'the_event'], [
            'title' => 'A demo',
            'position' => 0,
            'competition_title' => 'Compo',
            'screenshot' => '',
        ], self::SITE)['params']['text'];

        return [
            'reception' => [$reception],
            'voting' => [$voting],
            'coming up' => [$coming],
            'compo end' => [$compoEnd],
            'current work' => [$current],
            'current work text' => [$currentText],
        ];
    }

    public function testOutboxPayload(): void
    {
        $json = telegram_outbox_payload(['chat_id' => '-1001', 'text' => 'Привет']);
        $this->assertStringContainsString('"chat_id":"-1001"', $json, 'payload is JSON');
        $decodedPayload = json_decode($json, true);
        $this->assertSame('Привет', $decodedPayload['text'], 'payload decodes unicode');
    }
}
