<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/works_display.inc.php';

/**
 * Unit tests for public works display helpers.
 */
class WorksDisplayTest extends TestCase
{
    public function testVotingTitleIgnoresReleaseDatesForLiveAndPreview(): void
    {
        $work = ['title' => 'Demo', 'author' => 'Team', 'voting_from' => 10, 'voting_to' => 20];
        $this->assertSame('Demo', works_voting_title($work));
        $this->assertSame("Demo by\u{00a0}Team", works_voting_title($work + ['show_authors' => 1]));
        $this->assertSame('Demo', works_public_title($work, 20));
        $this->assertSame("Demo by\u{00a0}Team", works_public_title($work, 21));
        $this->assertSame("Demo by\u{00a0}Team", works_public_title($work + ['status' => 4], 15));
        $this->assertSame("Demo by\u{00a0}Team", works_public_title($work + ['show_authors' => 1], 15));
    }

    /** @dataProvider outOfCompoCases */
    public function testIsOutOfCompo(array $work, bool $expected): void
    {
        $this->assertSame($expected, works_is_out_of_compo($work));
    }

    public function outOfCompoCases(): array
    {
        return [
            'out of compo status' => [['status' => 4], true],
            'out of compo status as string' => [['status' => '4'], true],
            'voting work is not out of compo' => [['status' => 1], false],
            'missing status is not out of compo' => [[], false],
        ];
    }

    /** @dataProvider canVoteCases */
    public function testCanVote(array $work, bool $expected): void
    {
        $this->assertSame($expected, works_can_vote($work));
    }

    public function canVoteCases(): array
    {
        return [
            'voting status can vote' => [['status_info' => ['voting' => true]], true],
            'out of compo cannot vote' => [['status_info' => ['voting' => false]], false],
            'missing status info cannot vote' => [[], false],
        ];
    }

    /** @dataProvider previewableCases */
    public function testIsVotingPreviewable(array $work, bool $expected): void
    {
        $this->assertSame($expected, works_is_voting_previewable($work));
    }

    public function previewableCases(): array
    {
        return [
            'verified voting work' => [['status' => 1, 'status_info' => ['voting' => true]], true],
            'out of compo work' => [['status' => 4, 'status_info' => ['voting' => false]], true],
            'unchecked work' => [['status' => 0, 'status_info' => ['voting' => false]], false],
            'disqualified work' => [['status' => 2, 'status_info' => ['voting' => false]], false],
            'missing work status' => [[], false],
        ];
    }

    public function testVotingDisplayItems(): void
    {
        $items = works_voting_display_items(
            [['id' => 10, 'title' => 'A'], ['id' => 11, 'title' => 'B']],
            [['id' => 20, 'title' => 'X'], ['id' => 21, 'title' => 'Y']]
        );
        $this->assertSame(4, count($items), 'voting items count');
        $this->assertSame([10, 11, 20, 21], array_column(array_column($items, 'work'), 'id'), 'voting item order');
        $this->assertSame([1, 2, null, null], array_column($items, 'display_position'), 'voting numbering');
        $this->assertSame([false, false, true, true], array_column($items, 'out_of_compo'), 'out of compo flags');

        $onlyOut = works_voting_display_items([], [['id' => 30]]);
        $this->assertSame(1, count($onlyOut), 'out of compo without voting works');
        $this->assertNull($onlyOut[0]['display_position'], 'out of compo without voting works has no number');
    }

    public function testReleaseDisplayItems(): void
    {
        $release = works_release_display_items([
            ['id' => 1, 'status' => 1, 'place' => 1],
            ['id' => 2, 'status' => 4, 'place' => 2],
            ['id' => 3, 'status' => 1, 'place' => 3],
            ['id' => 4, 'status' => 4, 'place' => 0],
        ]);
        $this->assertSame([1, 3, 2, 4], array_column($release, 'id'), 'release order puts out of compo last');

        $alreadyLast = works_release_display_items([
            ['id' => 1, 'status' => 1],
            ['id' => 2, 'status' => 4],
        ]);
        $this->assertSame([1, 2], array_column($alreadyLast, 'id'), 'release partition is stable');
    }
}
