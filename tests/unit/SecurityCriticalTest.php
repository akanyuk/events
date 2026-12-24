<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/event_results_file.inc.php';

/**
 * Regression tests for the critical security fixes.
 */
class SecurityCriticalTest extends TestCase
{
    /** @dataProvider sourceContains */
    public function testRequiredSourceFragments(string $file, string $needle): void
    {
        $this->assertSourceContains($file, $needle);
    }

    public function sourceContains(): array
    {
        return [
            'main.php casts the work id segment to int' => [
                'src/controlers/main.php', 'intval($pathParts[3])',
            ],
            'works::getRecords casts work_id filter values to int' => [
                'src/modules/works.php', "implode(',', array_map('intval', \$filter['work_id']))",
            ],
            'vote::actionAdminAddVote casts the votes array key to int' => [
                'src/modules/vote.php', '$workID = intval($workID);',
            ],
            'vote::actionAdminAddVote checks event management rights' => [
                'src/modules/vote.php', "checkPermissions('check_manage_event'",
            ],
            'events.php uses the results filename helper' => [
                'src/modules/events.php', 'event_results_filename(',
            ],
            'events.php validates the alias used in the files path' => [
                'src/modules/events.php', "preg_match('/\\A[A-Za-z0-9_-]{1,32}\\z/'",
            ],
        ];
    }

    public function testResultsFilenameHelperExists(): void
    {
        $this->assertFileExists($this->srcPath('helpers/event_results_file.inc.php'));
    }

    /** @dataProvider resultsFileNames */
    public function testResultsFilenameAcceptsValidNames(string $input, ?string $expected): void
    {
        $this->assertSame($expected, event_results_filename($input));
    }

    public function resultsFileNames(): array
    {
        return [
            'accepts a plain file name' => ['results.txt', 'results.txt'],
            'accepts dash underscore and dots' => ['a-b_c.1.txt', 'a-b_c.1.txt'],
            'rejects traversal with ..' => ['../../shell.php', null],
            'rejects absolute path' => ['/etc/passwd', null],
            'rejects backslash path' => ['..\\shell.php', null],
            'rejects dot-dot' => ['..', null],
            'rejects empty value' => ['', null],
            'rejects overlong value' => [str_repeat('a', 65), null],
            'rejects html payload' => ['x"><script>.txt', null],
        ];
    }
}
