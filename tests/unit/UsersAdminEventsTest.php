<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/users_admin_events.inc.php';

/**
 * Tests for the admin users list managed-events helpers.
 */
class UsersAdminEventsTest extends TestCase
{
    private function sampleRows(): array
    {
        return [
            ['user_id' => '1', 'title' => 'Event 6', 'is_hidden' => '0'],
            ['user_id' => '1', 'title' => 'Event 5', 'is_hidden' => '1'],
            ['user_id' => '1', 'title' => 'Event 4', 'is_hidden' => '0'],
            ['user_id' => '1', 'title' => 'Event 3', 'is_hidden' => '0'],
            ['user_id' => '1', 'title' => 'Event 2', 'is_hidden' => '0'],
            ['user_id' => '1', 'title' => 'Event 1', 'is_hidden' => '0'],
            ['user_id' => '2', 'title' => 'Only event', 'is_hidden' => '0'],
            ['user_id' => '0', 'title' => 'Orphan', 'is_hidden' => '0'],
        ];
    }

    public function testGrouping(): void
    {
        $grouped = users_admin_managed_events_group($this->sampleRows());
        $this->assertSame([1, 2], array_keys($grouped), 'only real user ids are grouped');
        $this->assertSame(6, $grouped[1]['count'], 'total count includes events beyond the limit');
        $this->assertSame(5, count($grouped[1]['events']), 'at most five events are kept per user');
        $this->assertSame(
            ['Event 6', 'Event 5', 'Event 4', 'Event 3', 'Event 2'],
            array_column($grouped[1]['events'], 'title'),
            'events keep the passed order'
        );
        $this->assertTrue($grouped[1]['events'][1]['is_hidden'], 'hidden flag is normalized to bool');
        $this->assertFalse($grouped[1]['events'][0]['is_hidden'], 'visible event is not hidden');
        $this->assertSame(1, $grouped[2]['count'], 'single event user count');
        $this->assertSame(['Only event'], array_column($grouped[2]['events'], 'title'), 'single event user list');
        $this->assertSame([], users_admin_managed_events_group([]), 'no rows produce no users');
    }

    public function testTooltipJoinsTitles(): void
    {
        $tooltip = users_admin_managed_events_tooltip([
            'count' => 2,
            'events' => [
                ['title' => 'First event', 'is_hidden' => false],
                ['title' => 'Secret event', 'is_hidden' => true],
            ],
        ]);
        $this->assertSame('First event<br>Secret event (hidden)', $tooltip, 'tooltip joins titles with br');
    }

    public function testTooltipWithFiveEventsHasNoOverflow(): void
    {
        $five = ['count' => 5, 'events' => []];
        for ($i = 1; $i <= 5; $i++) {
            $five['events'][] = ['title' => 'Event ' . $i, 'is_hidden' => false];
        }
        $this->assertSame(
            'Event 1<br>Event 2<br>Event 3<br>Event 4<br>Event 5',
            users_admin_managed_events_tooltip($five),
            'five events have no overflow line'
        );
    }

    public function testTooltipWithMoreThanFiveEventsAddsOverflow(): void
    {
        $five = ['count' => 5, 'events' => []];
        for ($i = 1; $i <= 5; $i++) {
            $five['events'][] = ['title' => 'Event ' . $i, 'is_hidden' => false];
        }
        $eight = $five;
        $eight['count'] = 8;
        $this->assertSame(
            'Event 1<br>Event 2<br>Event 3<br>Event 4<br>Event 5<br>…and 3 more',
            users_admin_managed_events_tooltip($eight),
            'overflow line reports the remaining count'
        );
    }

    public function testTooltipEscapesTitles(): void
    {
        $escaped = users_admin_managed_events_tooltip([
            'count' => 1,
            'events' => [
                ['title' => '<b>"x" & \'y\'</b>', 'is_hidden' => false],
            ],
        ]);
        $this->assertSame(
            '&amp;lt;b&amp;gt;&amp;quot;x&amp;quot; &amp;amp; &amp;#039;y&amp;#039;&amp;lt;/b&amp;gt;',
            $escaped,
            'title is double-escaped'
        );
    }

    public function testEmptyTooltip(): void
    {
        $this->assertSame('', users_admin_managed_events_tooltip([]), 'empty managed data produces empty tooltip');
    }
}
