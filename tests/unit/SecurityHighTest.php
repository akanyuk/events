<?php

use Tests\Support\TestCase;

/**
 * Regression tests for the High-severity application security fixes.
 */
class SecurityHighTest extends TestCase
{
    /** @dataProvider sourceContains */
    public function testRequiredSourceFragments(string $file, string $needle): void
    {
        $this->assertSourceContains($file, $needle);
    }

    public function sourceContains(): array
    {
        return [
            "upload_work whitelists author fields" => [
                'src/controlers/cabinet.php',
                "array('competition_id', 'title', 'author', 'platform', 'format', 'author_note')",
            ],
            'upload_work forces the unchecked status' => [
                'src/controlers/cabinet.php', 'WORKS_STATUS_UNCHECKED',
            ],
            'status_reason is escaped in the admin work form' => [
                'src/templates/works/admin/update.tpl', 'htmlspecialchars($Module->record[\'status_reason\'])',
            ],
            'public layout escapes the page title' => [
                'src/templates/main.tpl', 'htmlspecialchars($page_title ?? $page[\'title\'])',
            ],
            'admin layout escapes the page title' => [
                'src/templates/admin.tpl', 'htmlspecialchars($page_title ?? $page[\'title\'])',
            ],
            'admin breadcrumbs are escaped' => [
                'src/templates/admin.tpl', 'htmlspecialchars($b[\'desc\'])',
            ],
            'media list template escapes posted_username' => [
                'src/templates/media/_admin_works_media.tpl', 'htmlspecialchars($record[\'posted_username\'])',
            ],
            'media list JS escapes posted_username' => [
                'src/templates/media/_admin_works_media.js.tpl', 'escapeHtml(data[\'posted_username\'])',
            ],
            'events admin list escapes alias' => [
                'src/templates/events/admin/admin.tpl', 'htmlspecialchars($e[\'alias\'])',
            ],
            'events admin form escapes option values' => [
                'src/templates/events/admin/update.tpl', 'htmlspecialchars($v[$key])',
            ],
            'events results textarea escapes work titles' => [
                'src/templates/events/admin/update.results.txt.tpl', 'htmlspecialchars($desc)',
            ],
            'votelist escapes request header' => [
                'src/templates/events/admin/update.votelist.tpl', 'htmlspecialchars($request[\'header\'])',
            ],
            'force-render is whitelisted' => [
                'src/templates/events/admin/update.tpl', "array('votelist', 'results.txt')",
            ],
            'timeline admin escapes description' => [
                'src/templates/timeline/admin/admin.tpl', 'escapeHtml(description)',
            ],
            'search input value is escaped' => [
                'src/templates/works/search.tpl', 'htmlspecialchars($searchString',
            ],
            'search url is escaped' => [
                'src/templates/works/search.tpl', 'htmlspecialchars($url',
            ],
            'search paging encodes the query' => [
                'src/controlers/works.php', 'urlencode($searchString)',
            ],
            'login redirect is JSON encoded' => [
                'vendor/akanyuk/nfw/templates/login.tpl', 'json_encode($redirect)',
            ],
            'login redirect is validated as a local path' => [
                'vendor/akanyuk/nfw/templates/login.tpl', 'nfw_safe_local_path(',
            ],
            'application config defines site_url' => [
                'src/configs/config.php', "'site_url' => 'https://events.retroscene.org'",
            ],
            'timeline uses a generated position' => [
                'src/modules/timeline.php', '$pos',
            ],
            'CSRF guard is wired into NFWX' => [
                'src/nfw_extended.php', 'enforceCsrfRequest',
            ],
            'cabinet platform JS uses json_encode' => [
                'src/templates/works/cabinet/add.tpl', "json_encode(array('title' => \$platform))",
            ],
            'cabinet checks ownership of work activity' => [
                'src/controlers/cabinet.php', 'check_manage_event',
            ],
        ];
    }

    /** @dataProvider sourceNotContains */
    public function testForbiddenSourceFragments(string $file, string $needle): void
    {
        $this->assertSourceNotContains($file, $needle);
    }

    public function sourceNotContains(): array
    {
        return [
            'SceneID stream context verifies peers' => [
                'src/helpers/sceneid3.inc.php', "'verify_peer' => false",
            ],
            'SceneID curl verifies the peer' => [
                'src/helpers/sceneid3.inc.php', 'CURLOPT_SSL_VERIFYPEER, false',
            ],
            'timeline does not insert the request array key' => [
                'src/modules/timeline.php', '$key,',
            ],
            'manager allowlist no longer includes users' => [
                'src/nfw_extended.php', "'users' => array('admin', 'ip2geo')",
            ],
            'manager allowlist no longer includes view_logs' => [
                'src/nfw_extended.php', "'view_logs' => array('admin', 'export')",
            ],
            'view logs export does not use HTTP_HOST' => [
                'src/templates/view_logs/export.doc.tpl', 'HTTP_HOST',
            ],
        ];
    }
}
