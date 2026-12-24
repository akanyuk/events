<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/event_display.inc.php';

/**
 * Unit tests for the public event page helpers.
 */
class EventDisplayTest extends TestCase
{
    /** @dataProvider scheduleCases */
    public function testCompoScheduleRows(array $event, array $expected): void
    {
        $this->assertSame($expected, compo_schedule_rows($event));
    }

    public function scheduleCases(): array
    {
        return [
            'both phases have rows' => [[
                'reception_status' => ['now' => true, 'future' => false, 'past' => false, 'desc' => 'Reception now'],
                'reception_from' => 100,
                'reception_to' => 200,
                'voting_status' => ['now' => false, 'future' => true, 'past' => false, 'desc' => '+2 days'],
                'voting_from' => 300,
                'voting_to' => 400,
            ], [
                ['type' => 'reception', 'phase' => 'now', 'from' => 100, 'to' => 200, 'desc' => 'Reception now'],
                ['type' => 'voting', 'phase' => 'future', 'from' => 300, 'to' => 400, 'desc' => '+2 days'],
            ]],
            'past reception only' => [[
                'reception_status' => ['now' => false, 'future' => false, 'past' => true, 'desc' => ''],
                'reception_from' => 10,
                'reception_to' => 20,
                'voting_status' => ['now' => false, 'future' => false, 'past' => false, 'newer' => true, 'desc' => '-'],
                'voting_from' => 0,
                'voting_to' => 0,
            ], [
                ['type' => 'reception', 'phase' => 'past', 'from' => 10, 'to' => 20, 'desc' => ''],
            ]],
            'no dates gives no rows' => [[
                'reception_status' => ['now' => false, 'future' => false, 'past' => false, 'newer' => true, 'desc' => '-'],
                'reception_from' => 0,
                'reception_to' => 0,
                'voting_status' => ['now' => false, 'future' => false, 'past' => false, 'newer' => true, 'desc' => '-'],
                'voting_from' => 0,
                'voting_to' => 0,
            ], []],
        ];
    }
}
