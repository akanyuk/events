<?php

use Tests\Support\TestCase;

class MonitoringDb
{
    public $queries = [];
    public $events = [
        ['id' => '2', 'title' => 'Party <2>', 'date_from' => 100],
        ['id' => '1', 'title' => 'Hidden party', 'date_from' => 100],
    ];
    public $videos = [];
    public $total = 26;

    public function table_exists($table)
    {
        return true;
    }

    public function escape($text)
    {
        return addslashes($text);
    }

    public function fetch_assoc($result)
    {
        return $result->isEmpty() ? false : $result->dequeue();
    }

    public function query_build($query)
    {
        $result = new SplQueue();
        if ($query['FROM'] === 'telegram_posts AS p') {
            $this->queries['telegram'] = $query;
            $result->enqueue(['event_title' => 'Another event', 'competition_title' => 'Demo', 'kind' => 'reception',
                'status' => 'failed', 'created_at' => 100, 'sent_at' => 0, 'message_id' => 0, 'error' => '<error>']);
        } elseif ($query['FROM'] === 'events' || strpos($query['SELECT'], 'DISTINCT') === 0) {
            $this->queries['events'] = $query;
            foreach ($this->events as $event) {
                $result->enqueue($event);
            }
        } elseif (strpos($query['SELECT'], 'COUNT(') !== false) {
            $this->queries['summary'] = $query;
            $result->enqueue(['total' => $this->total, 'total_size' => $this->total ? 1073741824 : 0]);
        } else {
            $this->queries['videos'] = $query;
            foreach ($this->videos as $video) {
                $result->enqueue($video);
            }
        }
        return $result;
    }
}

class NFW
{
    public static $instance;
    public $db;
    public $page_title;
    public $canDelete = false;
    public $language = 'English';
    public $actual_date = 100;

    public static function i()
    {
        return self::$instance;
    }

    public function checkPermissions($module, $action)
    {
        return ($module === 'monitoring' && ($action === 'admin' || ($action === 'delete' && $this->canDelete)))
            || ($module === 'check_manage_event' && $action === 1);
    }

    public function getLang($name)
    {
        throw new Exception('Monitoring admin must not load translations');
    }

    public function assign($key, $value)
    {
        $this->$key = $value;
    }

    public function paginate($pages, $page, $url, $separator)
    {
        return "$page/$pages $url";
    }

    public function jsonError($code, $message)
    {
        return [$code, $message];
    }

    public function jsonSuccess($data)
    {
        return [200, $data];
    }
}
class_alias('NFW', 'NFWX');

class base_module
{
    public function renderAction($vars)
    {
        extract($vars);
        $Module = $this;
        ob_start();
        require SRC_ROOT . '/templates/monitoring/admin/admin.tpl';
        return ob_get_clean();
    }
}

class works
{
    public $attributes = ['status' => ['options' => [1 => ['voting' => true, 'release' => true]]]];
}

class works_video
{
    public static $removed = [];

    public static function remove(int $id): void
    {
        if ($id === 99) {
            throw new RuntimeException('private storage path');
        }
        self::$removed[] = $id;
    }
}

require SRC_ROOT . '/modules/telegram.php';
require SRC_ROOT . '/modules/monitoring.php';

/**
 * Monitoring admin: video list, filters, Telegram posts and deletion.
 */
class MonitoringTest extends TestCase
{
    /** @var NFW */
    private $app;
    /** @var MonitoringDb */
    private $db;
    /** @var monitoring */
    private $module;
    /** @var array */
    private $video;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app = NFW::$instance = new NFW();
        $this->db = $this->app->db = new MonitoringDb();
        $this->module = new monitoring();
        $this->video = ['id' => 7, 'work_id' => 42, 'user_id' => 11, 'event_id' => '2', 'event_title' => 'Party <2>',
            'is_hidden' => 0, 'status' => 1, 'voting_from' => 0, 'voting_to' => 0,
            'event_alias' => 'party', 'competition_title' => 'Demo', 'competition_alias' => 'demo', 'work_title' => '<work>', 'work_author' => '<author>',
            'username' => '<name>', 'filename' => '<file>.mp4', 'title' => '<caption>', 'filesize' => 1048576, 'created_at' => 100];
        $this->db->videos = [$this->video, ['id' => 8, 'work_id' => 43, 'event_id' => '1'] + $this->video];
        works_video::$removed = [];

        $_GET = [];
        $_POST = [];
        unset($_SERVER['HTTP_X_REQUESTED_WITH']);
        $_SERVER['REQUEST_METHOD'] = 'GET';
    }

    protected function tearDown(): void
    {
        NFW::$instance = null;
        parent::tearDown();
    }

    public function testAdminMenuContainsMonitoringEntry(): void
    {
        $menu = array_column(require SRC_ROOT . '/configs/admin_top_menu.php', null, 'url');
        $this->assertSame('Monitoring', $menu['monitoring']['name'] ?? null);
        $this->assertSame('monitoring,admin', $menu['monitoring']['perm'] ?? null);
    }

    public function testListQueriesAndRendering(): void
    {
        $html = $this->module->actionAdminAdmin();
        $list = $this->db->queries['videos'];
        $options = $this->db->queries['events'];

        $this->assertSame('', $list['WHERE'] ?? '');
        $this->assertSame('works_video AS v', $options['FROM']);
        $this->assertSame([
            ['INNER JOIN' => 'works AS w', 'ON' => 'w.id=v.work_id'],
            ['INNER JOIN' => 'competitions AS c', 'ON' => 'c.id=w.competition_id'],
            ['INNER JOIN' => 'events AS e', 'ON' => 'e.id=c.event_id'],
        ], $options['JOINS'] ?? []);
        $this->assertSame('DISTINCT e.id, e.title, e.date_from', $options['SELECT']);
        $this->assertSame('e.date_from DESC, e.id DESC', $options['ORDER BY']);
        $this->assertStringContainsString('<option value="0" selected>All events</option>', $html);
        $this->assertSame('v.created_at DESC, v.id DESC', $list['ORDER BY']);
        $this->assertSame('0,25', $list['LIMIT']);
        $this->assertStringContainsString('SUM(v.filesize)', $this->db->queries['summary']['SELECT']);
        $this->assertFalse((bool) preg_match('/storage_key|v\.\*/', $list['SELECT']));
        $this->assertStringContainsString('action="/admin/monitoring"', $html);
        $this->assertStringContainsString('name="sort" value="date"', $html);
        $this->assertStringContainsString('name="dir" value="desc"', $html);
        $this->assertStringContainsString('id="monitor-event" name="event_id" class="form-control" onchange="this.form.submit()"', $html);
        $this->assertStringNotContainsString('type="submit"', $html);
        $this->assertStringNotContainsString('>Apply<', $html);
        $this->assertStringNotContainsString('>Reset<', $html);
        $this->assertStringContainsString('26', $html);
        $this->assertStringContainsString('1.00 GiB', $html);
        $this->assertStringContainsString('href="/party/demo/42"', $html);
        $this->assertStringContainsString('href="/admin/works?action=update&amp;record_id=43"', $html);
        $this->assertSame(1, preg_match('~<a [^>]*href="/work_video\?id=7"[^>]*target="_blank"~', $html));
        $this->assertStringContainsString('Event - Competition', $html);
        $this->assertStringContainsString('Party &lt;2&gt; - Demo', $html);
        $this->assertStringContainsString('&lt;work&gt; by &lt;author&gt;', $html);
        $this->assertStringNotContainsString('>Caption<', $html);
        $this->assertStringNotContainsString('&lt;caption&gt;', $html);
        $this->assertStringNotContainsString('>Watch<', $html);
        $this->assertStringContainsString('>Open<', $html);
        foreach (['file', 'work', 'author', 'name', 'error'] as $value) {
            $this->assertStringContainsString("&lt;$value&gt;", $html, "escaped $value");
            $this->assertStringNotContainsString("<$value>", $html, "escaped $value");
        }
        $this->assertStringNotContainsString('action=delete', $html);
        $this->assertGreaterThan(strpos($html, '/work_video?id=8'), strpos($html, 'Another event'));
    }

    public function testHiddenAndNotYetPublishedWorksHaveNoDeadLinks(): void
    {
        $this->db->videos = [['is_hidden' => 1] + $this->video, ['voting_from' => 101, 'voting_to' => 250] + $this->video];
        $html = $this->module->actionAdminAdmin();

        $this->assertStringNotContainsString('/party/demo/42', $html);
    }

    public function testEventFilterSortingPaginationAndEnglishLabels(): void
    {
        $this->app->language = 'Russian';
        $this->app->canDelete = true;
        $_GET = ['event_id' => '2', 'q' => "'<tag>", 'sort' => 'size', 'dir' => 'asc', 'p' => '800'];
        $html = $this->module->actionAdminAdmin();
        $list = $this->db->queries['videos'];

        $this->assertSame('Monitoring', $this->app->page_title);
        $this->assertStringContainsString('<h2>Videos', $html);
        $this->assertStringContainsString('Delete this video permanently?', $html);
        $this->assertStringContainsString('Telegram posts', $html);
        $this->assertStringContainsString('All events', $html);
        $this->assertFalse((bool) preg_match('~Видео|Удалить|Событие|Публикации~u', $html));
        $this->assertStringContainsString('action=delete', $html);
        $this->assertStringContainsString('confirm(', $html);
        $this->assertSame('v.filesize ASC, v.id DESC', $list['ORDER BY']);
        $this->assertSame('25,25', $list['LIMIT']);
        $this->assertSame($list['WHERE'], $this->db->queries['summary']['WHERE']);
        $this->assertSame('e.id=2', $list['WHERE']);
        $this->assertFalse((bool) preg_match('~Work title or filename|name="q"|[?;]q=|&q=~', $html));
        $this->assertSame('', $this->db->queries['events']['WHERE'] ?? '');
        $this->assertStringContainsString('<option value="2" selected>Party &lt;2&gt;</option>', $html);
        $this->assertStringContainsString('<option value="1">Hidden party</option>', $html);
        $this->assertStringContainsString('2/2 /admin/monitoring?event_id=2&amp;sort=size&amp;dir=asc', $html);
        $this->assertSame('', $this->db->queries['telegram']['WHERE'] ?? '');
        $this->assertSame(10, $this->db->queries['telegram']['LIMIT']);
        $this->assertSame('p.created_at DESC, p.id DESC', $this->db->queries['telegram']['ORDER BY']);
    }

    public function testStaleEventFilterIsNormalized(): void
    {
        $this->db->events = [$this->db->events[1]];
        $this->db->videos = [['event_id' => '1', 'event_title' => 'Hidden party', 'is_hidden' => 1] + $this->video];
        $_GET = ['event_id' => '2', 'sort' => 'size', 'dir' => 'asc', 'p' => '800'];
        $html = $this->module->actionAdminAdmin();

        $this->assertSame('', $this->db->queries['videos']['WHERE'] ?? '');
        $this->assertSame('', $this->db->queries['summary']['WHERE'] ?? '');
        $this->assertStringContainsString('<option value="0" selected>All events</option>', $html);
        $this->assertSame('v.filesize ASC, v.id DESC', $this->db->queries['videos']['ORDER BY']);
        $this->assertStringContainsString('2/2 /admin/monitoring?event_id=0&amp;sort=size&amp;dir=asc', $html);
        $this->assertStringContainsString('href="/admin/monitoring?sort=size&amp;dir=desc&amp;event_id=0"', $html);
    }

    public function testEmptyStateKeepsTelegramVisible(): void
    {
        $this->db->events = [];
        $this->db->total = 0;
        $this->db->videos = [];
        $_GET = ['event_id' => '1', 'sort' => 'size DESC;', 'dir' => 'bogus', 'q' => [], 'p' => '-1'];
        $html = $this->module->actionAdminAdmin();

        $this->assertSame(1, substr_count($html, '<option '));
        $this->assertSame('', $this->db->queries['videos']['WHERE'] ?? '');
        $this->assertStringContainsString('Another event', $html);
        $this->assertSame('v.created_at DESC, v.id DESC', $this->db->queries['videos']['ORDER BY']);
    }

    public function testDeleteRejectsInvalidRequests(): void
    {
        $_POST = ['id' => '7'];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->assertSame(405, $this->module->actionAdminDelete()[0]);

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->assertSame(403, $this->module->actionAdminDelete()[0]);

        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $this->app->canDelete = false;
        $this->assertSame(403, $this->module->actionAdminDelete()[0]);

        $this->app->canDelete = true;
        foreach (['0', '-1', '7abc', ['7']] as $badId) {
            $_POST['id'] = $badId;
            $this->assertSame(400, $this->module->actionAdminDelete()[0]);
        }
        $this->assertSame([], works_video::$removed);
    }

    public function testDeleteReportsStorageFailureAndRemovesChosenVideo(): void
    {
        $_POST = ['id' => '99'];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $this->app->canDelete = true;

        $response = $this->module->actionAdminDelete();
        $this->assertGreaterThanOrEqual(400, $response[0]);
        $this->assertStringNotContainsString('private', $response[1]);
        $this->assertSame('Unable to delete the video.', $response[1]);

        $_POST['id'] = '7';
        $this->assertSame([200, ['ok' => true]], $this->module->actionAdminDelete());
        $this->assertSame([7], works_video::$removed);
    }
}
