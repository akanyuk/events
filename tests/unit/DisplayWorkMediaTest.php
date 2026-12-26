<?php

use Tests\Support\TestCase;

/**
 * Render tests for display_work_media(): author note escaping and out-of-compo badge.
 *
 * Separate processes: display_work_media relies on global framework classes.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class DisplayWorkMediaTest extends TestCase
{
    private function bootstrapFixtures(): void
    {
        require_once __DIR__ . '/../support/video_player_fixtures.php';
    }

    private function work(array $overrides = []): array
    {
        return array_merge([
            'id' => 42, 'posted_by' => 2, 'event_id' => 8, 'title' => 'Demo', 'author' => 'Someone',
            'platform' => '', 'format' => '', 'author_note' => '', 'external_html' => '', 'release_link' => null,
            'position' => 1, 'main_link' => '/party/compo/42', 'place' => 0, 'num_votes' => 0, 'comments_count' => 0,
            'screenshot' => false,
            'image_files' => [],
            'links' => [],
        ], $overrides);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootstrapFixtures();
    }

    public function testVotingAuthorVisibilityInListAndSingleWork(): void
    {
        foreach ([false, true] as $single) {
            $options = ['rel' => 'voting', 'single' => $single, 'hide_actions' => true];
            $this->assertStringNotContainsString('Someone', display_work_media($this->work(), $options));
            $work = $this->work(['show_authors' => 1, 'author' => 'A & B']);
            $this->assertStringContainsString("Demo by\u{00a0}A &amp; B", display_work_media($work, $options));
            $out = $this->work(['status' => 4]);
            $this->assertStringContainsString("Demo by\u{00a0}Someone", display_work_media($out, $options + ['out_of_compo' => true]));
        }
    }

    public function testPreviewWithoutMediaRendersWorkInfo(): void
    {
        $html = display_work_media(
            $this->work(['id' => 99, 'title' => 'No media', 'author' => 'Author']),
            ['rel' => 'preview']
        );

        $this->assertStringContainsString("<h2>No media by\xC2\xA0Author</h2>", $html);
    }

    public function testAuthorNoteIsEscapedAndKeepsLineBreaks(): void
    {
        $html = display_work_media(
            $this->work(['author_note' => "<b>\"x\" & y</b>\nsecond"]),
            ['rel' => 'preview', 'single' => true]
        );

        $this->assertStringContainsString('&lt;b&gt;&quot;x&quot; &amp; y&lt;/b&gt;<br />', $html);
        $this->assertStringContainsString('second', $html);
        $this->assertStringNotContainsString('<b>"x"', $html);
    }

    public function testAuthorNoteHintAndTranslationsExist(): void
    {
        $this->assertSourceContains('src/templates/works/cabinet/add.tpl', 'works author note html hint');
        $this->assertSourceContains(
            'src/lang/Russian/main.php',
            "works author note html hint' => 'HTML-теги не поддерживаются'"
        );
        $this->assertSourceContains(
            'src/lang/English/main.php',
            "works author note html hint' => 'HTML tags are not supported'"
        );
    }

    public function testOutOfCompoBadge(): void
    {
        $this->assertStringContainsString(
            '<span class="badge text-bg-info">Вне конкурса</span>',
            display_work_media($this->work(), ['rel' => 'preview', 'single' => true, 'out_of_compo' => true])
        );
        $this->assertStringNotContainsString(
            'badge text-bg-info',
            display_work_media($this->work(), ['rel' => 'preview', 'single' => true])
        );
    }

    public function testCompetitionPreviewLinkAndHiddenActions(): void
    {
        $work = $this->work([
            'id' => 42,
            'posted_by' => 1,
            'main_link' => 'https://events.local/admin/works?action=update&record_id=42',
        ]);
        $html = display_work_media($work, [
            'rel' => 'voting',
            'single' => false,
            'hide_actions' => true,
            'link_target' => '_blank',
            'out_of_compo' => false,
        ]);

        $this->assertStringContainsString(
            '<a href="https://events.local/admin/works?action=update&amp;record_id=42#title" target="_blank" rel="noopener">',
            $html
        );
        $this->assertStringNotContainsString('#comments', $html);
        $this->assertStringNotContainsString('btn-warning', $html);
    }

    public function testProtectedPreviewMediaUrls(): void
    {
        $file = [
            'id' => 77,
            'secure_storage' => 1,
            'url' => 'https://events.local/media/_protected/works/77/pic.png',
            'tmb_prefix' => 'https://events.local/media/_protected/works/77/_tmb',
            'mime_type' => 'image/png',
            'filename' => 'pic',
            'basename' => 'pic.png',
            'extension' => 'png',
            'filesize_str' => '1 KB',
        ];
        $html = display_work_media(
            $this->work(['image_files' => [$file], 'voting_files' => [$file]]),
            ['rel' => 'voting', 'single' => false, 'hide_actions' => true, 'protected_media' => true]
        );

        $this->assertStringContainsString('https://events.local/media/_protected/works/77/_tmb640', $html);
        $this->assertStringContainsString('https://events.local/media/_protected/works/77/pic.png', $html);
        $this->assertStringNotContainsString('/cache/', $html);
    }

    public function testOutOfCompoWiring(): void
    {
        $this->assertSourceContains('src/controlers/main.php', 'works_display.inc.php');
        $this->assertSourceContains('src/controlers/main.php', 'works_voting_section');
        $this->assertSourceContains('src/controlers/main.php', 'works_release_display_items');
        $this->assertSourceContains('src/helpers/works_display.inc.php', 'WORKS_STATUS_OUT_OF_COMPO');
        $this->assertSourceContains('src/helpers/works_display.inc.php', 'works_voting_display_items');
        $this->assertSourceContains('src/functions/display_work_media.php', 'out_of_compo');
        $this->assertSourceContains('src/functions/display_work_media.php', 'work out of compo');
        $this->assertSourceContains('src/modules/vote.php', 'works_can_vote');
        $this->assertSourceContains('src/modules/vote.php', 'WORKS_STATUS_OUT_OF_COMPO');
        $this->assertSourceContains('src/lang/Russian/main.php', "'work out of compo'");
        $this->assertSourceContains('src/lang/English/main.php', "'work out of compo'");
    }
}
