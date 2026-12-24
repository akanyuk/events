<?php

use Tests\Support\TestCase;

class ReleaseTestApp
{
    public static $instance;
    public $absolute_path = 'https://party.test';
    public $db;

    public static function i() { return self::$instance; }
    public function safeFilename($name) { return strtolower($name); }
    public function jsonSuccess($data) { throw new LogicException(json_encode($data), 200); }
    public function jsonError($code, $message) { throw new LogicException($message, $code); }
}

class ReleaseTestDb
{
    public $work;
    public $updates = [];
    public $afterRead;

    public function escape($name) { return addslashes($name); }
    public function fetch_assoc($result) { return $result; }
    public function query_build($query)
    {
        if (isset($query['SELECT'])) return $this->work;
        $this->updates[] = $query;
        return true;
    }
}

class ReleaseTestWork
{
    public $record;

    public function __construct($id)
    {
        $db = ReleaseTestApp::i()->db;
        $this->record = $db->work;
        if ($db->afterRead) {
            ($db->afterRead)();
            $db->afterRead = null;
        }
    }
}

class ReleaseTestMedia
{
    public $db_table;
    public $last_msg;
    public function __construct() {}
    public function error($message) { $this->last_msg = $message; }
}

class ReleaseTestActivity
{
    public static $entries = [];
    public static function adminMakeRelease($id, $name) { self::$entries[] = [$id, $name]; }
}

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class WorksMediaReleaseTest extends TestCase
{
    private $db;
    private $dir;

    protected function setUp(): void
    {
        parent::setUp();
        define('PUBLIC_HTML', $this->tmpDir());
        class_alias(ReleaseTestApp::class, 'NFW');
        class_alias(ReleaseTestApp::class, 'NFWX');
        class_alias(ReleaseTestWork::class, 'works');
        class_alias(ReleaseTestMedia::class, 'media');
        class_alias(ReleaseTestActivity::class, 'works_activity');
        require SRC_ROOT . '/modules/works_media.php';

        $this->dir = PUBLIC_HTML . '/files/party/demo';
        mkdir($this->dir, 0700, true);
        $path = PUBLIC_HTML . '/file.txt';
        file_put_contents($path, 'demo');
        ReleaseTestApp::$instance = new ReleaseTestApp();
        $this->db = ReleaseTestApp::i()->db = new ReleaseTestDb();
        $this->db->work = [
            'id' => 42, 'title' => 'Prod', 'author' => 'Author', 'platform' => 'PC', 'format' => '',
            'event_alias' => 'party', 'competition_alias' => 'demo', 'competition_title' => 'Demo',
            'event_title' => 'Party', 'event_from' => 100, 'event_to' => 200, 'main_link' => '/party/demo/42',
            'status_info' => ['release' => true], 'is_release_disabled' => '0', 'voting_to' => PHP_INT_MAX,
            'release_basename' => null, 'release_link' => false,
            'release_files' => [['basename' => 'file.txt', 'fullpath' => $path, 'mime_type' => 'text/plain']],
        ];
        $_GET = ['record_id' => '42'];
        $_POST = [];
    }

    private function request(int $code = 200)
    {
        try {
            (new works_media())->actionAdminMakeRelease();
            $this->fail('Missing JSON response');
        } catch (LogicException $response) {
            $this->assertSame($code, $response->getCode(), $response->getMessage());
            return $code === 200 ? json_decode($response->getMessage(), true) : $response->getMessage();
        }
    }

    public static function skipCases(): array
    {
        return [
            'bulk, disabled' => ['1', ['is_release_disabled' => '1'], 'disabled'],
            'single, disabled' => ['single', ['is_release_disabled' => '1'], 'disabled'],
            'bulk, status changed' => ['1', ['status_info' => ['release' => false]], 'ineligible'],
            'bulk, no files' => ['1', ['release_files' => []], 'no_files'],
            'single, no files' => ['single', ['release_files' => []], 'no_files'],
            'bulk, existing release' => ['1', [], 'exists'],
            'single, existing release' => ['single', [], 'exists'],
        ];
    }

    /** @dataProvider skipCases */
    public function testListSkipsWithoutChanges(string $mode, array $changes, string $reason): void
    {
        $_POST = ['missing_only' => $mode];
        $this->db->work = $changes + $this->db->work;
        $expected = ['result' => 'skipped', 'reason' => $reason];
        if ($reason === 'exists') {
            $this->db->work['release_basename'] = 'old.zip';
            $this->db->work['release_link'] = ['url' => 'https://party.test/files/party/demo/old.zip'];
            file_put_contents($this->dir . '/old.zip', 'original');
            $expected['url'] = 'https%3A%2F%2Fparty.test%2Ffiles%2Fparty%2Fdemo%2Fold.zip';
        }
        $this->assertSame($expected, $this->request());
        $this->assertFileDoesNotExist($this->dir . '/prod.zip');
        if ($reason === 'exists') $this->assertSame('original', file_get_contents($this->dir . '/old.zip'));
        $this->assertSame([], $this->db->updates);
        $this->assertSame([], ReleaseTestActivity::$entries);
    }

    /** @dataProvider skipCases */
    public function testListRechecksBeforePublishing(string $mode, array $changes, string $reason): void
    {
        $_POST = ['missing_only' => $mode, 'release_basename' => 'prod'];
        $this->db->work['release_basename'] = 'prod.zip';
        $expected = ['result' => 'skipped', 'reason' => $reason];
        if ($reason === 'exists') {
            $changes['release_link'] = ['url' => 'https://party.test/files/party/demo/prod.zip'];
            $expected['url'] = 'https%3A%2F%2Fparty.test%2Ffiles%2Fparty%2Fdemo%2Fprod.zip';
        }
        $this->db->afterRead = function () use ($changes) {
            $this->db->work = $changes + $this->db->work;
            if (isset($changes['release_link'])) file_put_contents($this->dir . '/prod.zip', 'concurrent');
        };

        $response = $this->request();
        if ($reason === 'exists') {
            $this->assertSame('concurrent', file_get_contents($this->dir . '/prod.zip'));
        } else {
            $this->assertFileDoesNotExist($this->dir . '/prod.zip');
        }
        $this->assertSame($expected, $response);
        $this->assertSame([], glob($this->dir . '/.release_*'));
        $this->assertSame([], $this->db->updates);
        $this->assertSame([], ReleaseTestActivity::$entries);
    }

    public function testListDoesNotReplaceConflictingTargetEvenWithStaleBasename(): void
    {
        $_POST = ['missing_only' => 'single', 'release_basename' => 'prod'];
        $this->db->work['release_basename'] = 'prod.zip';
        $this->db->afterRead = function () {
            file_put_contents($this->dir . '/prod.zip', 'other');
        };
        $this->request(400);
        $this->assertSame('other', file_get_contents($this->dir . '/prod.zip'));
        $this->assertSame([], ReleaseTestActivity::$entries);
    }

    public function testListNeverDeletesAReappearingPreviousArchive(): void
    {
        $_POST = ['missing_only' => '1'];
        $this->db->work['release_basename'] = 'old.zip';
        $this->db->afterRead = function () {
            file_put_contents($this->dir . '/old.zip', 'other');
        };
        $this->request();
        $this->assertFileExists($this->dir . '/old.zip');
        $this->assertSame('other', file_get_contents($this->dir . '/old.zip'));
    }

    public function testSingleAllowsAnyStatusAndKeepsWarnings(): void
    {
        $_POST = ['missing_only' => 'single'];
        $this->db->work['status_info']['release'] = false;
        $this->db->work['release_files'][0]['basename'] = 'broken.zip';
        $response = $this->request();
        $this->assertSame('success', $response['result']);
        $this->assertSame('https%3A%2F%2Fparty.test%2Ffiles%2Fparty%2Fdemo%2Fprod.zip', $response['url']);
        $this->assertStringContainsString('broken.zip', $response['warnings'][0]);
        $this->assertCount(1, $this->db->updates);
        $this->assertSame([[42, 'prod.zip']], ReleaseTestActivity::$entries);
    }

    public function testBulkRepairsMissingFileDuringVoting(): void
    {
        $_POST = ['missing_only' => '1'];
        $this->db->work['release_basename'] = 'prod.zip';
        $this->assertSame([
            'result' => 'success', 'url' => 'https%3A%2F%2Fparty.test%2Ffiles%2Fparty%2Fdemo%2Fprod.zip', 'warnings' => [],
        ], $this->request());
        $this->assertFileExists($this->dir . '/prod.zip');
        $this->assertSame([[42, 'prod.zip']], ReleaseTestActivity::$entries);
    }

    public function testCardStillReplacesArchiveAndRejectsNoFiles(): void
    {
        $_POST = ['release_basename' => 'custom'];
        $this->db->work['release_basename'] = 'custom.zip';
        $this->db->work['release_link'] = ['url' => 'https://party.test/files/party/demo/custom.zip'];
        $this->db->work['is_release_disabled'] = '1';
        $this->db->work['status_info']['release'] = false;
        file_put_contents($this->dir . '/custom.zip', 'old');
        $this->assertSame([
            'result' => 'success', 'url' => 'https%3A%2F%2Fparty.test%2Ffiles%2Fparty%2Fdemo%2Fcustom.zip', 'warnings' => [],
        ], $this->request());
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($this->dir . '/custom.zip'));
        $this->assertSame('demo', $zip->getFromName('file.txt'));
        $zip->close();
        $this->db->work['release_files'] = [];
        $this->assertStringContainsString('Nothing to add', $this->request(400));
        $this->assertSame([[42, 'custom.zip']], ReleaseTestActivity::$entries);
    }
}
