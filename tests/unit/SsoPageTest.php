<?php

use Tests\Support\TestCase;

/**
 * Render tests for the SSO login page.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class SsoPageTest extends TestCase
{
    private function render(string $returnUrl): string
    {
        require_once __DIR__ . '/../support/sso_page_fixtures.php';
        $isBlocked = false;
        ob_start();
        require SRC_ROOT . '/templates/sso_page.tpl';
        return ob_get_clean();
    }

    public function testPageMarkupAndLinks(): void
    {
        $returnUrl = 'https://stream.example/return?x=1';
        $html = $this->render($returnUrl);

        $this->assertStringContainsString('<h1 class="h3 mb-3">Authorization</h1>', $html);
        $this->assertStringContainsString('users/restore_password', $html);
        $this->assertStringContainsString('Restore password', $html);
        $this->assertStringContainsString('users/register', $html);
        $this->assertStringContainsString('Registration', $html);
        $this->assertStringContainsString(
            htmlspecialchars('sso?action=sceneid&return_to=' . urlencode($returnUrl)),
            $html
        );
        $this->assertStringContainsString('/assets/main/SceneID_Icon_200x32.png', $html);
        $this->assertStringContainsString('id="sso-sceneid"', $html);
        $this->assertStringNotContainsString('Log in to join the stream chat', $html);
    }

    public function testControllerTitleIsLanguageAware(): void
    {
        $this->assertSourceContains('src/controlers/sso.php', "lang['Authorization']");
        $this->assertSourceNotContains('src/controlers/sso.php', 'Log in to chat');
    }
}
