<?php
/**
 * Pure helpers for the Telegram notification outbox.
 *
 * Message rendering, chat routing, window detection and the HMAC used by the
 * pull worker live here so they can be tested without a database. The module
 * `telegram` owns all database access.
 */

function telegram_outbox_canonical(string $body): string {
    return "telegram-outbox\n" . $body;
}

function telegram_outbox_sign(string $body, string $secret): string {
    return hash_hmac('sha256', telegram_outbox_canonical($body), $secret);
}

/**
 * Validates the worker signature and the request timestamp (+/- 300 seconds).
 */
function telegram_outbox_verify(string $body, string $signature, string $secret, int $now, int $ttl = 300): bool {
    if ($secret === '' || $signature === '') {
        return false;
    }

    $expected = telegram_outbox_sign($body, $secret);
    if (!hash_equals($expected, strtolower($signature))) {
        return false;
    }

    $decoded = json_decode($body, true);
    if (!is_array($decoded)) {
        return false;
    }

    $ts = isset($decoded['ts']) ? (int) $decoded['ts'] : 0;
    if ($ts <= 0) {
        return false;
    }

    return abs($now - $ts) <= $ttl;
}

function telegram_outbox_payload(array $payload): string {
    // `telegram_posts.params` uses the project's utf8mb3 charset, so non-BMP
    // characters (emoji) must be stored as JSON escapes. The worker decodes
    // the JSON before calling the Bot API.
    $json = json_encode($payload, JSON_UNESCAPED_SLASHES);

    return is_string($json) ? $json : '';
}

function telegram_escape($text): string {
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function telegram_format_date(int $timestamp): string {
    return date('d.m.Y H:i', $timestamp);
}

/**
 * Joins non-empty message blocks with a single blank line between them.
 */
function telegram_join_blocks(array $blocks): string {
    $result = [];
    foreach ($blocks as $block) {
        $block = trim((string) $block, "\n");
        if ($block !== '') {
            $result[] = $block;
        }
    }

    return implode("\n\n", $result);
}

/**
 * Site base URL used in links and photo URLs. Never called from pure tests.
 */
function telegram_site_url(): string {
    $cfg = isset(NFW::i()->cfg['telegram']) && is_array(NFW::i()->cfg['telegram']) ? NFW::i()->cfg['telegram'] : [];
    $url = isset($cfg['site_url']) && is_string($cfg['site_url']) ? trim($cfg['site_url']) : '';
    if ($url === '') {
        $url = (string) NFW::i()->absolute_path;
    }

    return rtrim($url, '/');
}

function telegram_absolute_url(string $url, string $siteURL): string {
    $url = trim($url);
    if ($url === '') {
        return '';
    }

    if (preg_match('#^https?://#i', $url) === 1) {
        return $url;
    }

    return rtrim($siteURL, '/') . '/' . ltrim($url, '/');
}

/**
 * Resolves the destination chat for an event.
 *
 * `$channels` accepts the shape produced by `/admin/settings` (a list of
 * `['group' => ..., 'chat_id' => ...]` rows) and, as a fallback, a plain
 * `alias => chat_id` map or a nested `chat` map.
 */
function telegram_chat_id(array $event, array $channels, string $defaultChatID): string {
    $map = [];

    foreach ($channels as $key => $value) {
        if (is_array($value)) {
            if (isset($value['group']) || isset($value['chat_id'])) {
                $group = isset($value['group']) ? trim((string) $value['group']) : '';
                $chat = isset($value['chat_id']) ? trim((string) $value['chat_id']) : '';
                if ($group !== '' && $chat !== '') {
                    $map[$group] = $chat;
                }
                continue;
            }

            foreach ($value as $nestedKey => $nestedValue) {
                if (is_string($nestedKey) && is_string($nestedValue) && trim($nestedValue) !== '') {
                    $map[trim($nestedKey)] = trim($nestedValue);
                }
            }
            continue;
        }

        if (is_string($key) && is_string($value) && trim($value) !== '') {
            $map[trim($key)] = trim($value);
        }
    }

    $group = isset($event['alias_group']) ? trim((string) $event['alias_group']) : '';
    if ($group !== '' && isset($map[$group])) {
        return $map[$group];
    }

    $alias = isset($event['alias']) ? trim((string) $event['alias']) : '';
    if ($alias !== '' && isset($map[$alias])) {
        return $map[$alias];
    }

    return trim($defaultChatID);
}

function telegram_chat_is_valid(string $chatID): bool {
    return preg_match('/\A(?:-?\d{5,20}|@[A-Za-z][A-Za-z0-9_]{4,31})\z/', $chatID) === 1;
}

/**
 * Window check matching the public competition page.
 *
 * Reception uses strict boundaries (`from < now < to`), voting is inclusive
 * (`from <= now <= to`).
 */
function telegram_window_open(int $from, int $to, int $now, bool $inclusiveEnd): bool {
    if ($to <= 0) {
        return false;
    }

    if ($inclusiveEnd) {
        return $from <= $now && $to >= $now;
    }

    return $from < $now && $to > $now;
}

function telegram_window_key(string $kind, int $competitionID, int $from): string {
    return $kind . ':' . $competitionID . ':' . $from;
}

/**
 * Retry/expiry policy: live posts are short-lived, date announcements live
 * until the end of their window.
 */
function telegram_expires_at(string $kind, int $now, int $windowEnd): int {
    switch ($kind) {
        case 'current_work':
            return $now + 60;
        case 'coming_up':
        case 'compo_end':
            return $now + 300;
        default:
            return $windowEnd > $now ? $windowEnd : $now;
    }
}

function telegram_render_reception(string $chatID, array $competition, array $event, string $siteURL): array {
    $title = isset($competition['title']) ? (string) $competition['title'] : '';
    $eventTitle = isset($event['title']) ? (string) $event['title'] : '';
    $announce = isset($competition['reception_announce']) ? trim((string) $competition['reception_announce']) : '';
    $to = isset($competition['reception_to']) ? (int) $competition['reception_to'] : 0;
    $eventAlias = isset($event['alias']) ? (string) $event['alias'] : '';

    $blocks = [];
    $blocks[] = 'Reception is open: <b>' . telegram_escape($title) . "</b>\n" . telegram_escape($eventTitle);
    if ($announce !== '') {
        $blocks[] = telegram_escape($announce);
    }

    $footer = [];
    if ($to > 0) {
        $footer[] = 'Deadline: ' . telegram_format_date($to);
    }
    $footer[] = 'Submit a work: ' . rtrim($siteURL, '/') . '/cabinet/works_add?event=' . rawurlencode($eventAlias);
    $blocks[] = implode("\n", $footer);

    return [
        'method' => 'sendMessage',
        'params' => [
            'chat_id' => $chatID,
            'text' => telegram_join_blocks($blocks),
            'parse_mode' => 'HTML',
        ],
    ];
}

function telegram_render_voting(string $chatID, array $competition, array $event, int $worksCount, string $siteURL): array {
    $title = isset($competition['title']) ? (string) $competition['title'] : '';
    $eventTitle = isset($event['title']) ? (string) $event['title'] : '';
    $to = isset($competition['voting_to']) ? (int) $competition['voting_to'] : 0;
    $eventAlias = isset($event['alias']) ? (string) $event['alias'] : '';
    $competitionAlias = isset($competition['alias']) ? (string) $competition['alias'] : '';

    $blocks = [];
    $blocks[] = 'Voting is open: <b>' . telegram_escape($title) . "</b>\n" . telegram_escape($eventTitle);

    $meta = [];
    if ($worksCount > 0) {
        $meta[] = $worksCount . ' works';
    }
    if ($to > 0) {
        $meta[] = 'voting closes ' . telegram_format_date($to);
    }
    if (!empty($meta)) {
        $blocks[] = implode(' · ', $meta);
    }

    $blocks[] = 'Vote: ' . rtrim($siteURL, '/') . '/' . rawurlencode($eventAlias) . '/' . rawurlencode($competitionAlias);

    return [
        'method' => 'sendMessage',
        'params' => [
            'chat_id' => $chatID,
            'text' => telegram_join_blocks($blocks),
            'parse_mode' => 'HTML',
        ],
    ];
}

function telegram_render_announcement(string $chatID, array $event, array $announce, string $siteURL, string $defaultTitle, bool $includeLiveLink = true): array {
    $title = isset($announce['title']) ? trim((string) $announce['title']) : '';
    if ($title === '') {
        $title = $defaultTitle;
    }
    $description = isset($announce['description']) ? trim((string) $announce['description']) : '';
    $eventTitle = isset($event['title']) ? (string) $event['title'] : '';
    $eventAlias = isset($event['alias']) ? (string) $event['alias'] : '';

    $line = '<b>' . telegram_escape($title) . '</b>';
    if ($description !== '') {
        $line .= ' — ' . telegram_escape($description);
    }

    $blocks = [
        $line,
        telegram_escape($eventTitle),
    ];
    if ($includeLiveLink) {
        $blocks[] = 'Live voting: ' . rtrim($siteURL, '/') . '/live_voting/' . rawurlencode($eventAlias);
    }

    return [
        'method' => 'sendMessage',
        'params' => [
            'chat_id' => $chatID,
            'text' => telegram_join_blocks($blocks),
            'parse_mode' => 'HTML',
        ],
    ];
}

function telegram_render_coming_up(string $chatID, array $event, array $announce, string $siteURL): array {
    return telegram_render_announcement($chatID, $event, $announce, $siteURL, 'Coming Up');
}

function telegram_render_compo_end(string $chatID, array $event, array $announce, string $siteURL): array {
    return telegram_render_announcement($chatID, $event, $announce, $siteURL, 'Compo End', false);
}

function telegram_render_current_work(string $chatID, array $event, array $work, string $siteURL): array {
    $workTitle = isset($work['title']) ? (string) $work['title'] : '';
    $position = isset($work['position']) ? (int) $work['position'] : 0;
    $workLabel = ($position > 0 ? $position . '. ' : '') . $workTitle;
    $competitionTitle = isset($work['competition_title']) ? (string) $work['competition_title'] : '';
    $eventTitle = isset($event['title']) ? (string) $event['title'] : '';
    $eventAlias = isset($event['alias']) ? (string) $event['alias'] : '';

    $subtitle = [];
    if ($competitionTitle !== '') {
        $subtitle[] = telegram_escape($competitionTitle);
    }
    if ($eventTitle !== '') {
        $subtitle[] = telegram_escape($eventTitle);
    }

    $text = telegram_join_blocks([
        'Now showing: <b>' . telegram_escape($workLabel) . '</b>',
        implode(' — ', $subtitle),
        'Live voting: ' . rtrim($siteURL, '/') . '/live_voting/' . rawurlencode($eventAlias),
    ]);

    $photo = telegram_absolute_url(isset($work['screenshot']) ? (string) $work['screenshot'] : '', $siteURL);

    if ($photo !== '') {
        return [
            'method' => 'sendPhoto',
            'params' => [
                'chat_id' => $chatID,
                'photo' => $photo,
                'caption' => $text,
                'parse_mode' => 'HTML',
            ],
        ];
    }

    return [
        'method' => 'sendMessage',
        'params' => [
            'chat_id' => $chatID,
            'text' => $text,
            'parse_mode' => 'HTML',
        ],
    ];
}
