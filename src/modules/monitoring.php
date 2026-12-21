<?php
/**
 * @desc Video storage and Telegram delivery across all events.
 */
require_once SRC_ROOT . '/helpers/works_display.inc.php';

class monitoring extends base_module {
    private const PAGE_SIZE = 25;
    private const LABELS = [
        'videos' => 'Videos',
        'event' => 'Event',
        'all events' => 'All events',
        'apply' => 'Apply',
        'reset' => 'Reset',
        'no videos' => 'No videos found',
        'competition' => 'Competition',
        'work' => 'Work',
        'file' => 'Original filename',
        'caption' => 'Caption',
        'size' => 'Size',
        'uploaded by' => 'Uploaded by',
        'date' => 'Uploaded',
        'actions' => 'Actions',
        'watch' => 'Watch',
        'delete' => 'Delete',
        'confirm delete' => 'Delete this video permanently?',
        'load failed' => 'Unable to load videos.',
        'post required' => 'POST required.',
        'forbidden' => 'Access denied.',
        'invalid id' => 'Invalid video ID.',
        'delete failed' => 'Unable to delete the video.',
        'telegram posts' => 'Telegram posts',
        'no posts' => 'No Telegram posts yet',
        'kind' => 'Kind',
        'status' => 'Status',
        'created' => 'Created',
        'sent' => 'Sent',
        'message' => 'Message',
        'error' => 'Error',
    ];

    public function actionAdminAdmin() {
        $app = NFW::i();
        $db = $app->db;
        $lang = self::LABELS;
        $query = [
            'FROM' => 'works_video AS v',
            'JOINS' => [
                ['INNER JOIN' => 'works AS w', 'ON' => 'w.id=v.work_id'],
                ['INNER JOIN' => 'competitions AS c', 'ON' => 'c.id=w.competition_id'],
                ['INNER JOIN' => 'events AS e', 'ON' => 'e.id=c.event_id'],
            ],
        ];
        $result = $db->query_build($query + [
            'SELECT' => 'DISTINCT e.id, e.title, e.date_from',
            'ORDER BY' => 'e.date_from DESC, e.id DESC',
        ]);
        if (!$result) {
            $this->error($lang['load failed']);
            return false;
        }
        $events = [];
        while ($event = $db->fetch_assoc($result)) {
            $events[(int) $event['id']] = $event;
        }

        // Reloading after the last video was deleted can leave a stale event in the URL.
        $eventId = (int) filter_var($_GET['event_id'] ?? 0, FILTER_VALIDATE_INT);
        if (!isset($events[$eventId])) {
            $eventId = 0;
        }
        $sort = ($_GET['sort'] ?? '') === 'size' ? 'size' : 'date';
        $dir = ($_GET['dir'] ?? '') === 'asc' ? 'asc' : 'desc';
        $filters = ['event_id' => $eventId, 'sort' => $sort, 'dir' => $dir];

        $query['WHERE'] = $eventId ? 'e.id=' . $eventId : '';
        $query['JOINS'][] = ['LEFT JOIN' => 'users AS u', 'ON' => 'u.id=v.user_id'];
        $result = $db->query_build($query + ['SELECT' => 'COUNT(*) AS total, SUM(v.filesize) AS total_size']);
        if (!$result || !($summary = $db->fetch_assoc($result))) {
            $this->error($lang['load failed']);
            return false;
        }
        $pages = max(1, (int) ceil($summary['total'] / self::PAGE_SIZE));
        $page = max(1, min($pages, (int) ($_GET['p'] ?? 1)));
        $result = $db->query_build($query + [
            'SELECT' => 'v.id, v.work_id, v.user_id, v.filename, v.title, v.filesize, v.created_at, u.username, '
                . 'w.status, e.is_hidden, c.voting_from, c.voting_to, '
                . 'w.title AS work_title, c.title AS competition_title, c.alias AS competition_alias, '
                . 'e.id AS event_id, e.title AS event_title, e.alias AS event_alias',
            'ORDER BY' => ($sort === 'size' ? 'v.filesize' : 'v.created_at') . ' ' . strtoupper($dir) . ', v.id DESC',
            'LIMIT' => (($page - 1) * self::PAGE_SIZE) . ',' . self::PAGE_SIZE,
        ]);
        if (!$result) {
            $this->error($lang['load failed']);
            return false;
        }

        // NFWX resolves works/update against $_GET['record_id'], not the listed row.
        $globalUpdate = !isset($_GET['record_id']) && $app->checkPermissions('works', 'update');
        $videos = [];
        $statuses = (new works())->attributes['status']['options'];
        while ($row = $db->fetch_assoc($result)) {
            $workId = (int) $row['work_id'];
            $row['work_url'] = '';
            if ($globalUpdate || $app->checkPermissions('check_manage_event', (int) $row['event_id'])) {
                $row['work_url'] = '/admin/works?action=update&record_id=' . $workId;
            } elseif (works_row_is_public($row, $statuses, $app->actual_date)) {
                $row['work_url'] = '/' . rawurlencode($row['event_alias']) . '/' . rawurlencode($row['competition_alias']) . '/' . $workId;
            }
            $videos[] = $row;
        }

        $telegram = new telegram();
        return $this->renderAction([
            'monitorLang' => self::LABELS,
            'filters' => $filters,
            'events' => $events,
            'summary' => $summary,
            'videos' => $videos,
            'canDelete' => $app->checkPermissions('monitoring', 'delete'),
            'pagination' => $pages > 1 ? NFWX::i()->paginate($pages, $page, '/admin/monitoring?' . http_build_query($filters, '', '&amp;'), '') : '',
            'telegramPosts' => $telegram->isInstalled() ? $telegram->lastPosts(null, 10) : null,
        ]);
    }

    public function actionAdminDelete() {
        $app = NFWX::i();
        $lang = self::LABELS;
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return $app->jsonError(405, $lang['post required']);
        }
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest' || !$app->checkPermissions('monitoring', 'delete')) {
            return $app->jsonError(403, $lang['forbidden']);
        }
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) {
            return $app->jsonError(400, $lang['invalid id']);
        }
        try {
            works_video::remove($id);
        } catch (RuntimeException $e) {
            return $app->jsonError(500, $lang['delete failed']);
        }
        return $app->jsonSuccess(['ok' => true]);
    }
}
