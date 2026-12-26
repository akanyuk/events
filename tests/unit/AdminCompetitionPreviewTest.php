<?php

use Tests\Support\TestCase;

class AdminCompetitionPreviewTest extends TestCase
{
    public function testCompetitionPreviewSharesPublicVotingRenderer(): void
    {
        $this->assertSourceContains('src/helpers/works_display.inc.php', 'function works_voting_options(array $event): array');
        $this->assertSourceContains('src/helpers/works_display.inc.php', 'function works_voting_section(array $event, array $compo, array $options = []): array');
        $this->assertSourceContains('src/controlers/main.php', 'works_voting_section(');
        $this->assertSourceNotContains('src/controlers/main.php', "'voting_only' => true");
        $this->assertSourceContains('src/modules/works.php', 'function actionAdminCompetitionPreview()');
        $this->assertSourceContains('src/modules/works.php', 'works_voting_section(');
    }

    public function testCompetitionPreviewTemplateAndControls(): void
    {
        $template = 'src/templates/works/admin/competition_preview.tpl';
        $this->assertSourceContains($template, 'Votes are not saved');
        $this->assertSourceContains($template, '$worksBlock');
        $this->assertSourceContains($template, '_main_bottom_script.tpl');
        $this->assertSourceNotContains($template, '_voting.tpl');
        $this->assertSourceNotContains($template, 'votekey');
        $this->assertSourceNotContains($template, 'voting-username');
        $this->assertSourceContains('src/templates/works/admin/_list.tpl', 'data-competition-preview=');
        $this->assertSourceContains('src/templates/works/admin/_list.tpl', 'fa-eye');
        $this->assertSourceContains('src/templates/works/admin/admin.tpl', 'competitionPreviewUrl');
        $this->assertSourceContains('src/resources/works-admin/list.js', 'data-competition-preview');
        $this->assertSourceContains('src/resources/works-admin/list.js', 'competitionPreviewUrl');
        $this->assertSourceContains('src/nfw_extended.php', "'competition_preview'");
        $this->assertSourceContains('src/functions/display_work_media.php', 'protected_media');
        $this->assertSourceContains('src/helpers/works_display.inc.php', "\$displayOptions['protected_media'] = true;");
        $this->assertSourceContains('src/templates/works/admin/preview.tpl', "'protected_media' => true");
    }
}
