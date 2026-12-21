<?php
/**
 * @desc Telegram notification outbox.
 *
 * The site never calls the Bot API. It renders messages into `telegram_posts`
 * and exposes a signed pull endpoint for a worker that runs on a host with
 * Telegram access. See `helpers/telegram_outbox.inc.php` for the pure part.
 */

require_once SRC_ROOT . '/helpers/telegram_outbox.inc.php';

class telegram extends base_module {
    const KIND_RECEPTION = 'reception';
    const KIND_VOTING = 'voting';
    const KIND_COMING_UP = 'coming_up';
    const KIND_CURRENT_WORK = 'current_work';
    const KIND_COMPO_END = 'compo_end';

    const STATUS_PENDING = 'pending';
    const STATUS_SENT = 'sent';
    const STATUS_FAILED = 'failed';
    const STATUS_SKIPPED = 'skipped';
    const STATUS_SUPERSEDED = 'superseded';
    const STATUS_EXPIRED = 'expired';

    const CLAIM_LEASE_SEC = 90;

    /**
     * True when the migration has been applied.
     */
    public function isInstalled(): bool {
        return NFW::i()->db->table_exists('telegram_posts')
            && NFW::i()->db->table_exists('telegram_state');
    }

    /**
     * Creates pending posts for reception/voting windows that just opened.
     *
     * Called by the worker's `pull` request, so the site does not need a cron.
     */
    public function sync(): void {
        if (!$this->isInstalled()) {
            return;
        }

        $now = (int) NFW::i()->actual_date;
        if ($now <= 0) {
            $now = time();
        }

        $query = [
            'SELECT' => 'c.id, c.event_id, c.title, c.alias, c.reception_from, c.reception_to, '
                . 'c.voting_from, c.voting_to, c.reception_announce, '
                . 'e.title AS event_title, e.alias AS event_alias, e.alias_group AS event_alias_group',
            'FROM' => 'competitions AS c',
            'JOINS' => [
                ['INNER JOIN' => 'events AS e', 'ON' => 'e.id=c.event_id'],
            ],
            'WHERE' => 'e.is_hidden=0 AND ('
                . '(c.reception_from < ' . $now . ' AND c.reception_to > ' . $now . ')'
                . ' OR (c.voting_from <= ' . $now . ' AND c.voting_to >= ' . $now . ')'
                . ')',
        ];

        if (!$result = NFW::i()->db->query_build($query)) {
            return;
        }

        $baseline = $this->baselineAt();
        while ($row = NFW::i()->db->fetch_assoc($result)) {
            $receptionFrom = (int) $row['reception_from'];
            $receptionTo = (int) $row['reception_to'];
            $votingFrom = (int) $row['voting_from'];
            $votingTo = (int) $row['voting_to'];

            if (telegram_window_open($receptionFrom, $receptionTo, $now, false)) {
                $this->syncDateKind(self::KIND_RECEPTION, $row, $receptionFrom, $receptionTo, $now, $baseline);
            }

            if (telegram_window_open($votingFrom, $votingTo, $now, true)) {
                $this->syncDateKind(self::KIND_VOTING, $row, $votingFrom, $votingTo, $now, $baseline);
            }
        }
    }

    private function syncDateKind(string $kind, array $row, int $from, int $to, int $now, int $baseline): void {
        $competitionID = (int) $row['id'];
        $key = telegram_window_key($kind, $competitionID, $from);
        if ($this->postExists($key)) {
            return;
        }

        $post = [
            'event_id' => (int) $row['event_id'],
            'competition_id' => $competitionID,
            'kind' => $kind,
            'dedup_key' => $key,
            'scheduled_at' => $from,
            'expires_at' => telegram_expires_at($kind, $now, $to),
        ];

        if ($from < $baseline) {
            $post['status'] = self::STATUS_SKIPPED;
            $post['error'] = 'window started before Telegram baseline';
            $this->insertPost($post);
            return;
        }

        $event = [
            'id' => (int) $row['event_id'],
            'title' => (string) $row['event_title'],
            'alias' => (string) $row['event_alias'],
            'alias_group' => (string) $row['event_alias_group'],
        ];
        $chatID = telegram_chat_id($event, $this->channels(), $this->defaultChatID());
        if ($chatID === '' || !telegram_chat_is_valid($chatID)) {
            $post['status'] = self::STATUS_SKIPPED;
            $post['chat_id'] = $chatID;
            $post['error'] = $chatID === '' ? 'no chat_id for this event' : 'invalid chat_id';
            $this->insertPost($post);
            return;
        }

        if ($kind === self::KIND_VOTING) {
            $CWorks = new works();
            $counters = $CWorks->loadCounters($competitionID);
            $worksCount = is_array($counters) && isset($counters['voting_works']) ? (int) $counters['voting_works'] : 0;
            $rendered = telegram_render_voting($chatID, [
                'title' => (string) $row['title'],
                'alias' => (string) $row['alias'],
                'voting_to' => $to,
            ], $event, $worksCount, $this->siteURL());
        } else {
            $rendered = telegram_render_reception($chatID, [
                'title' => (string) $row['title'],
                'reception_announce' => (string) $row['reception_announce'],
                'reception_to' => $to,
            ], $event, $this->siteURL());
        }

        $post['status'] = self::STATUS_PENDING;
        $post['chat_id'] = $chatID;
        $post['method'] = $rendered['method'];
        $post['params'] = telegram_outbox_payload($rendered['params']);
        $this->insertPost($post);
    }

    /**
     * COMING UP is an explicit admin action. Pending "current work" posts from
     * the previous competition are stale and are superseded.
     */
    public function enqueueComingUp(array $event, array $announce): void {
        if (!$this->isInstalled()) {
            return;
        }

        $now = time();
        $eventID = (int) ($event['id'] ?? 0);
        $this->supersedeCurrent($eventID);
        $this->supersedeKind($eventID, self::KIND_COMPO_END);

        $chatID = telegram_chat_id($event, $this->channels(), $this->defaultChatID());
        $post = [
            'event_id' => $eventID,
            'competition_id' => !empty($announce['competition_id']) ? (int) $announce['competition_id'] : null,
            'kind' => self::KIND_COMING_UP,
            'dedup_key' => null,
            'scheduled_at' => $now,
            'expires_at' => telegram_expires_at(self::KIND_COMING_UP, $now, 0),
            'chat_id' => $chatID,
            'status' => self::STATUS_PENDING,
        ];

        if ($chatID === '' || !telegram_chat_is_valid($chatID)) {
            $post['status'] = self::STATUS_SKIPPED;
            $post['error'] = $chatID === '' ? 'no chat_id for this event' : 'invalid chat_id';
            $this->insertPost($post);
            return;
        }

        $rendered = telegram_render_coming_up($chatID, $event, $announce, $this->siteURL());
        $post['method'] = $rendered['method'];
        $post['params'] = telegram_outbox_payload($rendered['params']);
        $this->insertPost($post);
    }

    /**
     * Announces the end of the current competition.
     */
    public function enqueueCompoEnd(array $event, array $announce): void {
        if (!$this->isInstalled()) {
            return;
        }

        $now = time();
        $eventID = (int) ($event['id'] ?? 0);
        $this->supersedeCurrent($eventID);
        $this->supersedeKind($eventID, self::KIND_COMING_UP);

        $chatID = telegram_chat_id($event, $this->channels(), $this->defaultChatID());
        $post = [
            'event_id' => $eventID,
            'competition_id' => !empty($announce['competition_id']) ? (int) $announce['competition_id'] : null,
            'kind' => self::KIND_COMPO_END,
            'dedup_key' => null,
            'scheduled_at' => $now,
            'expires_at' => telegram_expires_at(self::KIND_COMPO_END, $now, 0),
            'chat_id' => $chatID,
            'status' => self::STATUS_PENDING,
        ];

        if ($chatID === '' || !telegram_chat_is_valid($chatID)) {
            $post['status'] = self::STATUS_SKIPPED;
            $post['error'] = $chatID === '' ? 'no chat_id for this event' : 'invalid chat_id';
            $this->insertPost($post);
            return;
        }

        $rendered = telegram_render_compo_end($chatID, $event, $announce, $this->siteURL());
        $post['method'] = $rendered['method'];
        $post['params'] = telegram_outbox_payload($rendered['params']);
        $this->insertPost($post);
    }

    /**
     * A short-lived "Now showing" post. Called only when current really changes.
     */
    public function enqueueCurrentWork(array $event, array $work): void {
        if (!$this->isInstalled()) {
            return;
        }

        $now = time();
        $eventID = (int) ($event['id'] ?? 0);
        $this->supersedeCurrent($eventID);
        $this->supersedeKind($eventID, self::KIND_COMPO_END);

        $chatID = telegram_chat_id($event, $this->channels(), $this->defaultChatID());
        $post = [
            'event_id' => $eventID,
            'competition_id' => isset($work['competition_id']) ? (int) $work['competition_id'] : null,
            'kind' => self::KIND_CURRENT_WORK,
            'dedup_key' => null,
            'scheduled_at' => $now,
            'expires_at' => telegram_expires_at(self::KIND_CURRENT_WORK, $now, 0),
            'chat_id' => $chatID,
            'status' => self::STATUS_PENDING,
        ];

        if ($chatID === '' || !telegram_chat_is_valid($chatID)) {
            $post['status'] = self::STATUS_SKIPPED;
            $post['error'] = $chatID === '' ? 'no chat_id for this event' : 'invalid chat_id';
            $this->insertPost($post);
            return;
        }

        $rendered = telegram_render_current_work($chatID, $event, $work, $this->siteURL());
        $post['method'] = $rendered['method'];
        $post['params'] = telegram_outbox_payload($rendered['params']);
        $this->insertPost($post);
    }

    /**
     * Drops still-pending "Now showing" posts for the event.
     */
    public function supersedeCurrent(int $eventID): void {
        $this->supersedeKind($eventID, self::KIND_CURRENT_WORK);
    }

    private function supersedeKind(int $eventID, string $kind): void {
        if (!$this->isInstalled() || $eventID <= 0) {
            return;
        }

        NFW::i()->db->query_build([
            'UPDATE' => 'telegram_posts',
            'SET' => "status='" . self::STATUS_SUPERSEDED . "', claimed_until=0",
            'WHERE' => "event_id=" . $eventID
                . " AND kind='" . NFW::i()->db->escape($kind) . "'"
                . " AND status='" . self::STATUS_PENDING . "'",
        ]);
    }

    /**
     * Expires overdue posts and leases up to `$limit` pending posts to a worker.
     *
     * @return array List of `['id', 'method', 'params', 'expires_at']`.
     */
    public function claim(int $limit): array {
        if (!$this->isInstalled()) {
            return [];
        }

        $limit = max(1, min(50, $limit));
        $now = time();

        NFW::i()->db->query_build([
            'UPDATE' => 'telegram_posts',
            'SET' => "status='" . self::STATUS_EXPIRED . "', claimed_until=0",
            'WHERE' => "status='" . self::STATUS_PENDING . "' AND expires_at < " . $now,
        ]);

        $query = [
            'SELECT' => 'id',
            'FROM' => 'telegram_posts',
            'WHERE' => "status='" . self::STATUS_PENDING . "'"
                . " AND next_attempt_at <= " . $now
                . " AND expires_at > " . $now
                . " AND claimed_until <= " . $now,
            'ORDER BY' => 'id',
            'LIMIT' => $limit,
        ];
        if (!$result = NFW::i()->db->query_build($query)) {
            return [];
        }

        $ids = [];
        while ($row = NFW::i()->db->fetch_assoc($result)) {
            $id = (int) $row['id'];
            if ($id <= 0) {
                continue;
            }

            $updated = NFW::i()->db->query_build([
                'UPDATE' => 'telegram_posts',
                'SET' => 'claimed_until=' . ($now + self::CLAIM_LEASE_SEC) . ', attempts=attempts+1',
                'WHERE' => 'id=' . $id
                    . " AND status='" . self::STATUS_PENDING . "'"
                    . ' AND claimed_until <= ' . $now,
            ]);
            if ($updated && NFW::i()->db->affected_rows() > 0) {
                $ids[] = $id;
            }
        }

        if (empty($ids)) {
            return [];
        }

        $query = [
            'SELECT' => 'id, method, params, expires_at',
            'FROM' => 'telegram_posts',
            'WHERE' => 'id IN (' . implode(',', $ids) . ")"
                . " AND status='" . self::STATUS_PENDING . "'",
            'ORDER BY' => 'id',
        ];
        if (!$result = NFW::i()->db->query_build($query)) {
            return [];
        }

        $posts = [];
        while ($row = NFW::i()->db->fetch_assoc($result)) {
            $method = isset($row['method']) ? (string) $row['method'] : '';
            $params = isset($row['params']) ? json_decode((string) $row['params'], true) : null;
            if ($method === '' || !is_array($params)) {
                $this->failPost((int) $row['id'], 'empty rendered payload');
                continue;
            }

            $posts[] = [
                'id' => (int) $row['id'],
                'method' => $method,
                'params' => $params,
                'expires_at' => (int) $row['expires_at'],
            ];
        }

        return $posts;
    }

    /**
     * Applies the worker result: sent, permanent failure, retry or expiry.
     */
    public function ack(int $id, bool $ok, int $messageID, int $errorCode, string $description, int $retryAfter): void {
        if (!$this->isInstalled() || $id <= 0) {
            return;
        }

        $query = [
            'SELECT' => 'id, status, attempts, expires_at',
            'FROM' => 'telegram_posts',
            'WHERE' => 'id=' . $id,
            'LIMIT' => 1,
        ];
        if (!$result = NFW::i()->db->query_build($query)) {
            return;
        }
        $row = NFW::i()->db->fetch_assoc($result);
        if (!$row || !in_array($row['status'], [self::STATUS_PENDING, self::STATUS_EXPIRED], true)) {
            return;
        }

        $now = time();
        $expiresAt = (int) $row['expires_at'];

        if ($ok) {
            NFW::i()->db->query_build([
                'UPDATE' => 'telegram_posts',
                'SET' => "status='" . self::STATUS_SENT . "', message_id=" . intval($messageID)
                    . ', sent_at=' . $now . ', claimed_until=0, error=NULL',
                'WHERE' => 'id=' . $id,
            ]);
            return;
        }

        if ($row['status'] === self::STATUS_EXPIRED) {
            return;
        }

        $error = trim($errorCode . ' ' . $description);
        if ($error === '') {
            $error = 'delivery failed';
        }
        $error = mb_substr($error, 0, 1000);

        if ($now >= $expiresAt) {
            $status = self::STATUS_EXPIRED;
            $nextAttempt = 0;
        } elseif (in_array($errorCode, [400, 401, 403, 404, 413], true)) {
            $status = self::STATUS_FAILED;
            $nextAttempt = 0;
        } else {
            $delay = $errorCode === 429
                ? max(1, $retryAfter)
                : min(30, 5 * (2 ** max(0, (int) $row['attempts'] - 1)));
            $nextAttempt = $now + $delay;
            if ($nextAttempt >= $expiresAt) {
                $status = self::STATUS_EXPIRED;
                $nextAttempt = 0;
            } else {
                $status = self::STATUS_PENDING;
            }
        }

        NFW::i()->db->query_build([
            'UPDATE' => 'telegram_posts',
            'SET' => "status='" . $status . "', next_attempt_at=" . $nextAttempt
                . ', claimed_until=0, error=\'' . NFW::i()->db->escape($error) . '\'',
            'WHERE' => 'id=' . $id,
        ]);
    }

    private function failPost(int $id, string $error): void {
        NFW::i()->db->query_build([
            'UPDATE' => 'telegram_posts',
            'SET' => "status='" . self::STATUS_FAILED . "', claimed_until=0, error='"
                . NFW::i()->db->escape(mb_substr($error, 0, 1000)) . "'",
            'WHERE' => 'id=' . $id,
        ]);
    }

    /**
     * Pass null for all events in Monitoring; an empty selection still returns no posts.
     */
    public function lastPosts(?array $eventIDs, int $limit = 10): array {
        if (!$this->isInstalled() || $eventIDs === []) {
            return [];
        }

        $query = [
            'SELECT' => 'p.*, e.title AS event_title, c.title AS competition_title',
            'FROM' => 'telegram_posts AS p',
            'JOINS' => [
                ['LEFT JOIN' => 'events AS e', 'ON' => 'e.id=p.event_id'],
                ['LEFT JOIN' => 'competitions AS c', 'ON' => 'c.id=p.competition_id'],
            ],
            'ORDER BY' => 'p.created_at DESC, p.id DESC',
            'LIMIT' => max(1, $limit),
        ];
        if ($eventIDs !== null) {
            $query['WHERE'] = 'p.event_id IN (' . implode(',', array_map('intval', $eventIDs)) . ')';
        }
        if (!$result = NFW::i()->db->query_build($query)) {
            return [];
        }

        $posts = [];
        while ($row = NFW::i()->db->fetch_assoc($result)) {
            $posts[] = $row;
        }

        return $posts;
    }

    private function postExists(string $dedupKey): bool {
        $query = [
            'SELECT' => 'id',
            'FROM' => 'telegram_posts',
            'WHERE' => "dedup_key='" . NFW::i()->db->escape($dedupKey) . "'",
            'LIMIT' => 1,
        ];
        if (!$result = NFW::i()->db->query_build($query)) {
            return false;
        }

        return NFW::i()->db->num_rows($result) > 0;
    }

    /**
     * @param array $post event_id, competition_id, kind, dedup_key, status,
     *                    chat_id, method, params, scheduled_at, expires_at, error
     */
    private function insertPost(array $post): void {
        $values = [
            intval($post['event_id'] ?? 0),
            isset($post['competition_id']) && $post['competition_id'] !== null
                ? intval($post['competition_id']) : 'NULL',
            "'" . NFW::i()->db->escape((string) ($post['kind'] ?? '')) . "'",
            !empty($post['dedup_key']) ? "'" . NFW::i()->db->escape((string) $post['dedup_key']) . "'" : 'NULL',
            "'" . NFW::i()->db->escape((string) ($post['status'] ?? self::STATUS_PENDING)) . "'",
            !empty($post['chat_id']) ? "'" . NFW::i()->db->escape((string) $post['chat_id']) . "'" : 'NULL',
            !empty($post['method']) ? "'" . NFW::i()->db->escape((string) $post['method']) . "'" : 'NULL',
            !empty($post['params']) ? "'" . NFW::i()->db->escape((string) $post['params']) . "'" : 'NULL',
            intval($post['scheduled_at'] ?? 0),
            intval($post['expires_at'] ?? 0),
            0,
            0,
            0,
            'NULL',
            !empty($post['error']) ? "'" . NFW::i()->db->escape((string) $post['error']) . "'" : 'NULL',
            time(),
            'NULL',
        ];

        $query = [
            'INSERT' => 'event_id, competition_id, kind, dedup_key, status, chat_id, method, params, '
                . 'scheduled_at, expires_at, attempts, next_attempt_at, claimed_until, message_id, '
                . 'error, created_at, sent_at',
            'INTO' => 'telegram_posts',
            'VALUES' => implode(', ', $values),
        ];
        if (!NFW::i()->db->query_build($query)) {
            error_log('Telegram outbox insert failed: ' . NFW::i()->db->error());
        }
    }

    /**
     * Unix timestamp of the migration. Open windows that started before it are
     * marked skipped without publishing, so deploying does not flood the chat.
     */
    private function baselineAt(): int {
        $query = [
            'SELECT' => 'value',
            'FROM' => 'telegram_state',
            'WHERE' => "name='baseline_at'",
            'LIMIT' => 1,
        ];
        if ($result = NFW::i()->db->query_build($query)) {
            if ($row = NFW::i()->db->fetch_assoc($result)) {
                return (int) $row['value'];
            }
        }

        $now = time();
        NFW::i()->db->query_build([
            'INSERT' => 'name, value',
            'INTO' => 'telegram_state',
            'VALUES' => "'baseline_at', '" . $now . "'",
        ]);

        return $now;
    }

    private function channels(): array {
        $channels = NFW::i()->telegram_channels ?? [];

        return is_array($channels) ? $channels : [];
    }

    private function defaultChatID(): string {
        $cfg = isset(NFW::i()->cfg['telegram']) && is_array(NFW::i()->cfg['telegram']) ? NFW::i()->cfg['telegram'] : [];

        return isset($cfg['default_chat_id']) && is_string($cfg['default_chat_id'])
            ? trim($cfg['default_chat_id'])
            : '';
    }

    private function siteURL(): string {
        return telegram_site_url();
    }
}
