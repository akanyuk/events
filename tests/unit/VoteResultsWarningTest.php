<?php

use Tests\Support\TestCase;

/**
 * Render tests for the vote results page warning about unfinished voting.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class VoteResultsWarningTest extends TestCase
{
    private function render(array $unfinished): string
    {
        require_once __DIR__ . '/../support/vote_results_fixtures.php';
        $Module = new vote();
        $event = ['id' => 7, 'voting_system' => 'avg'];
        $unfinishedCompetitions = $unfinished;
        ob_start();
        require SRC_ROOT . '/templates/vote/admin/results.tpl';
        return ob_get_clean();
    }

    public function testWarningAndButtonMarkup(): void
    {
        $html = $this->render([['title' => 'Main <compo>', 'voting_to' => 1700000000]]);

        $this->assertStringContainsString('alert-warning', $html);
        $this->assertStringContainsString('Voting is not finished.', $html);
        $this->assertStringContainsString('Main &lt;compo&gt;', $html);
        $this->assertStringContainsString('until ' . date('d.m.Y H:i', 1700000000), $html);
        $this->assertStringContainsString('btn btn-success', $html);
        $this->assertStringNotContainsString('btn btn-warning', $html);
        $this->assertStringContainsString('Voting is not finished for ', $html);
        $this->assertStringContainsString('Save results with', $html);
    }

    public function testUnfinishedCompetitionsAreLoadedForOpenVoting(): void
    {
        $this->assertSourceContains('src/modules/vote.php', 'unfinishedCompetitions');
        $this->assertSourceContains(
            'src/modules/vote.php',
            "voting_to >= ' . intval(NFWX::i()->actual_date)"
        );
    }
}
