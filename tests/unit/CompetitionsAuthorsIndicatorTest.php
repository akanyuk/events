<?php

use Tests\Support\TestCase;

class CompetitionsAuthorsIndicatorTest extends TestCase
{
    public function testAdminListShowsBothAuthorVisibilityStates(): void
    {
        $template = $this->srcPath('templates/competitions/admin/_admin_list.tpl');
        $this->assertSourceContains('src/templates/competitions/admin/_admin_list.tpl', "\$r['show_authors']");
        $this->assertSourceContains('src/templates/competitions/admin/_admin_list.tpl', 'fa-eye text-warning');
        $this->assertSourceContains('src/templates/competitions/admin/_admin_list.tpl', 'Authors visible during voting');
        $this->assertSourceContains('src/templates/competitions/admin/_admin_list.tpl', 'fa-eye-slash text-muted');
        $this->assertSourceContains('src/templates/competitions/admin/_admin_list.tpl', 'Authors hidden during voting');

        $visible = strpos(file_get_contents($template), 'fa-eye text-warning');
        $hidden = strpos(file_get_contents($template), 'fa-eye-slash text-muted');
        $this->assertNotFalse($visible);
        $this->assertNotFalse($hidden);
        $this->assertLessThan($hidden, $visible, 'Visible indicator must occupy the non-empty show_authors branch');
    }

    public function testAuthorsColumnPrecedesDatesAndKeepsColorizeAnchorsAligned(): void
    {
        $header = file_get_contents($this->srcPath('templates/competitions/admin/admin.tpl'));
        $this->assertMatchesRegularExpression(
            '/<div class="cell">Type<\/div>\s*<div class="cell">Authors<\/div>\s*<div class="cell">Accepting from<\/div>/',
            $header
        );
        $this->assertStringContainsString(
            "['.cell:eq(5)', '.cell:eq(6)', '.cell:eq(7)', '.cell:eq(8)']",
            $header
        );
    }

    public function testAdminListQueryLoadsShowAuthors(): void
    {
        $this->assertSourceContains('src/modules/competitions.php', 'c.voting_from, c.voting_to, c.show_authors');
    }
}
