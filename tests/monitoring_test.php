<?php
/** Run: php tests/monitoring_test.php. No database or application bootstrap. */

define('SRC_ROOT', dirname(__DIR__) . '/src');
$failures = 0;
function assert_same(string $name, $expected, $actual): void {
    global $failures;
    if ($expected === $actual) {
        echo "ok - $name\n";
    } else {
        $failures++;
        echo "not ok - $name: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
    }
}

$menu = array_column(require SRC_ROOT . '/configs/admin_top_menu.php', null, 'url');
assert_same('admin menu links to Monitoring', 'Monitoring', $menu['monitoring']['name'] ?? null);
assert_same('menu requires view permission', 'monitoring,admin', $menu['monitoring']['perm'] ?? null);

// Capture the query contract and render the actual action template against sample rows.
class MonitoringDb {
    public $queries = [];
    public $events = [
        ['id' => '2', 'title' => 'Party <2>', 'date_from' => 100],
        ['id' => '1', 'title' => 'Hidden party', 'date_from' => 100],
    ];
    public $videos = [];
    public $total = 26;
    public function table_exists($table) { return true; }
    public function escape($text) { return addslashes($text); }
    public function fetch_assoc($result) { return $result->isEmpty() ? false : $result->dequeue(); }
    public function query_build($query) {
        $result = new SplQueue();
        if ($query['FROM'] === 'telegram_posts AS p') {
            $this->queries['telegram'] = $query;
            $result->enqueue(['event_title' => 'Another event', 'competition_title' => 'Demo', 'kind' => 'reception',
                'status' => 'failed', 'created_at' => 100, 'sent_at' => 0, 'message_id' => 0, 'error' => '<error>']);
        } elseif ($query['FROM'] === 'events' || strpos($query['SELECT'], 'DISTINCT') === 0) {
            $this->queries['events'] = $query;
            foreach ($this->events as $event) $result->enqueue($event);
        } elseif (strpos($query['SELECT'], 'COUNT(') !== false) {
            $this->queries['summary'] = $query;
            $result->enqueue(['total' => $this->total, 'total_size' => $this->total ? 1073741824 : 0]);
        } else {
            $this->queries['videos'] = $query;
            foreach ($this->videos as $video) $result->enqueue($video);
        }
        return $result;
    }
}

class NFW {
    public static $instance;
    public $db, $page_title, $canDelete = false, $language = 'English', $actual_date = 100;
    public static function i() { return self::$instance; }
    public function checkPermissions($module, $action) {
        return ($module === 'monitoring' && ($action === 'admin' || ($action === 'delete' && $this->canDelete)))
            || ($module === 'check_manage_event' && $action === 1);
    }
    public function getLang($name) {
        throw new Exception('Monitoring admin must not load translations');
    }
    public function assign($key, $value) { $this->$key = $value; }
    public function paginate($pages, $page, $url, $separator) { return "$page/$pages $url"; }
    public function jsonError($code, $message) { return [$code, $message]; }
    public function jsonSuccess($data) { return [200, $data]; }
}
class_alias('NFW', 'NFWX');
class base_module {
    public function renderAction($vars) {
        extract($vars);
        $Module = $this;
        ob_start();
        require SRC_ROOT . '/templates/monitoring/admin/admin.tpl';
        return ob_get_clean();
    }
}
class works {
    public $attributes = ['status' => ['options' => [1 => ['voting' => true, 'release' => true]]]];
}
class works_video {
    public static $removed = [];
    public static function remove(int $id): void {
        if ($id === 99) throw new RuntimeException('private storage path');
        self::$removed[] = $id;
    }
}

if (!file_exists(SRC_ROOT . '/modules/monitoring.php')) {
    echo "not ok - no monitoring action for /admin/monitoring\n";
    exit(1);
}
require SRC_ROOT . '/modules/telegram.php';
require SRC_ROOT . '/modules/monitoring.php';
$app = NFW::$instance = new NFW();
$db = $app->db = new MonitoringDb();
$module = new monitoring();
$video = ['id' => 7, 'work_id' => 42, 'user_id' => 11, 'event_id' => '2', 'event_title' => 'Party <2>',
    'is_hidden' => 0, 'status' => 1, 'voting_from' => 0, 'voting_to' => 0,
    'event_alias' => 'party', 'competition_title' => 'Demo', 'competition_alias' => 'demo', 'work_title' => '<work>',
    'username' => '<name>', 'filename' => '<file>.mp4', 'title' => '<caption>', 'filesize' => 1048576, 'created_at' => 100];
$db->videos = [$video, ['id' => 8, 'work_id' => 43, 'event_id' => '1'] + $video];
$_GET = [];
$html = $module->actionAdminAdmin();
$list = $db->queries['videos'];
assert_same('all events by default', '', $list['WHERE'] ?? '');
$options = $db->queries['events'];
assert_same('event options come from videos', 'works_video AS v', $options['FROM']);
assert_same('only events with videos, including hidden events', [
    ['INNER JOIN' => 'works AS w', 'ON' => 'w.id=v.work_id'],
    ['INNER JOIN' => 'competitions AS c', 'ON' => 'c.id=w.competition_id'],
    ['INNER JOIN' => 'events AS e', 'ON' => 'e.id=c.event_id'],
], $options['JOINS'] ?? []);
assert_same('unique event options include both MySQL sort keys', 'DISTINCT e.id, e.title, e.date_from', $options['SELECT']);
assert_same('latest events first with stable tie-breaker', 'e.date_from DESC, e.id DESC', $options['ORDER BY']);
assert_same('All events selected by default', true, strpos($html, '<option value="0" selected>All events</option>') !== false);
assert_same('newest first with stable tie-breaker', 'v.created_at DESC, v.id DESC', $list['ORDER BY']);
assert_same('first 25 records', '0,25', $list['LIMIT']);
assert_same('sum covers every matching file', true, strpos($db->queries['summary']['SELECT'], 'SUM(v.filesize)') !== false);
assert_same('no private storage key selected', false, (bool) preg_match('/storage_key|v\.\*/', $list['SELECT']));
assert_same('count and total size shown', true, strpos($html, '26') !== false && strpos($html, '1.00 GiB') !== false);
assert_same('public work outside managed event', true, strpos($html, 'href="/party/demo/42"') !== false);
assert_same('editor for managed event', true, strpos($html, 'href="/admin/works?action=update&amp;record_id=43"') !== false);
assert_same('id-only playback in new tab', 1, preg_match('~<a [^>]*href="/work_video\?id=7"[^>]*target="_blank"~', $html));
foreach (['file', 'work', 'caption', 'name', 'error'] as $value) {
    assert_same('escaped ' . $value, true, strpos($html, "&lt;$value&gt;") !== false && strpos($html, "<$value>") === false);
}
assert_same('read-only view has no deletion control', false, strpos($html, 'action=delete') !== false);
assert_same('Telegram is below the videos', true, strpos($html, 'Another event') > strpos($html, '/work_video?id=8'));

$db->videos = [['is_hidden' => 1] + $video, ['voting_from' => 101, 'voting_to' => 250] + $video];
$html = $module->actionAdminAdmin();
assert_same('no dead links to hidden or not yet published works', false, strpos($html, '/party/demo/42') !== false);
$app->language = 'Russian';
$app->canDelete = true;
$_GET = ['event_id' => '2', 'q' => "'<tag>", 'sort' => 'size', 'dir' => 'asc', 'p' => '800'];
$html = $module->actionAdminAdmin();
$list = $db->queries['videos'];
assert_same('page title stays English', 'Monitoring', $app->page_title);
assert_same('English admin text regardless of site language', true,
    strpos($html, '<h2>Videos') !== false && strpos($html, 'Delete this video permanently?') !== false
    && strpos($html, 'Telegram posts') !== false && strpos($html, 'All events') !== false);
assert_same('Russian admin text is absent', false, (bool) preg_match('~Видео|Удалить|Событие|Публикации~u', $html));
assert_same('localized page has confirmed deletion', true, strpos($html, 'action=delete') !== false && strpos($html, 'confirm(') !== false);
assert_same('size sort', 'v.filesize ASC, v.id DESC', $list['ORDER BY']);
assert_same('clamp to last page', '25,25', $list['LIMIT']);
assert_same('filter applied to totals as well', $list['WHERE'], $db->queries['summary']['WHERE']);
assert_same('only event filters rows, ignoring legacy search', 'e.id=2', $list['WHERE']);
assert_same('no search field or legacy query in links', false, (bool) preg_match('~Work title or filename|name="q"|[?;]q=|&q=~', $html));
assert_same('event options independent of selection', '', $db->queries['events']['WHERE'] ?? '');
assert_same('eligible option is selected and escaped', true, strpos($html, '<option value="2" selected>Party &lt;2&gt;</option>') !== false);
assert_same('hidden event remains available', true, strpos($html, '<option value="1">Hidden party</option>') !== false);
assert_same('pagination retains event and sort', true, strpos($html, '2/2 /admin/monitoring?event_id=2&amp;sort=size&amp;dir=asc') !== false);
assert_same('Telegram ignores event filter', '', $db->queries['telegram']['WHERE'] ?? '');
assert_same('latest 10 posts', 10, $db->queries['telegram']['LIMIT']);
assert_same('Telegram newest first', 'p.created_at DESC, p.id DESC', $db->queries['telegram']['ORDER BY']);

// The same URL is reloaded after deleting the last video of event 2.
$db->events = [$db->events[1]];
$db->videos = [['event_id' => '1', 'event_title' => 'Hidden party', 'is_hidden' => 1] + $video];
$html = $module->actionAdminAdmin();
assert_same('stale event does not filter rows', '', $db->queries['videos']['WHERE'] ?? '');
assert_same('stale event does not filter totals', '', $db->queries['summary']['WHERE'] ?? '');
assert_same('stale event selects All events', true, strpos($html, '<option value="0" selected>All events</option>') !== false);
assert_same('stale event retains sort', 'v.filesize ASC, v.id DESC', $db->queries['videos']['ORDER BY']);
assert_same('pagination uses normalized filters', true, strpos($html, '2/2 /admin/monitoring?event_id=0&amp;sort=size&amp;dir=asc') !== false);
assert_same('sort links use normalized event', true, strpos($html, 'href="/admin/monitoring?sort=size&amp;dir=desc&amp;event_id=0"') !== false);

$db->events = [];
$db->total = 0;
$db->videos = [];
$_GET = ['event_id' => '1', 'sort' => 'size DESC;', 'dir' => 'bogus', 'q' => [], 'p' => '-1'];
$html = $module->actionAdminAdmin();
assert_same('only All events remains when no videos exist', 1, substr_count($html, '<option '));
assert_same('empty event list clears selection', '', $db->queries['videos']['WHERE'] ?? '');
assert_same('empty results keep Telegram visible', true, strpos($html, 'Another event') !== false);
assert_same('unknown sort cannot be interpolated', 'v.created_at DESC, v.id DESC', $db->queries['videos']['ORDER BY']);

$_POST = ['id' => '7'];
$_SERVER['REQUEST_METHOD'] = 'GET';
assert_same('reject GET', 405, $module->actionAdminDelete()[0]);
$_SERVER['REQUEST_METHOD'] = 'POST';
assert_same('reject non-XHR POST', 403, $module->actionAdminDelete()[0]);
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
$app->canDelete = false;
assert_same('require deletion permission', 403, $module->actionAdminDelete()[0]);
$app->canDelete = true;
foreach (['0', '-1', '7abc', ['7']] as $badId) {
    $_POST['id'] = $badId;
    assert_same('reject invalid video id', 400, $module->actionAdminDelete()[0]);
}
assert_same('no invalid request deleted a video', [], works_video::$removed);
$_POST['id'] = '99';
$response = $module->actionAdminDelete();
assert_same('storage failure reported without storage details', true, $response[0] >= 400 && strpos($response[1], 'private') === false);
assert_same('admin deletion errors are English', 'Unable to delete the video.', $response[1]);
$_POST['id'] = '7';
assert_same('success response', [200, ['ok' => true]], $module->actionAdminDelete());
assert_same('remove exactly the chosen video', [7], works_video::$removed);
exit($failures ? 1 : 0);
