<?php

/**
 * Helper functions for the admin users list.
 */

/**
 * Group managed-events rows by user.
 *
 * Rows are expected to be ordered by event date_from DESC, id DESC.
 * Each user gets the total number of managed events and up to $limit first
 * events (title + hidden flag).
 *
 * @param array $rows rows with user_id, title and is_hidden
 * @param int $limit max events kept per user
 * @return array<int, array{count:int, events:array<int, array{title:string, is_hidden:bool}>}>
 */
function users_admin_managed_events_group(array $rows, int $limit = 5): array {
    $users = array();

    foreach ($rows as $row) {
        $userId = intval($row['user_id'] ?? 0);
        if ($userId <= 0) {
            continue;
        }

        if (!isset($users[$userId])) {
            $users[$userId] = array('count' => 0, 'events' => array());
        }

        $users[$userId]['count']++;
        if (count($users[$userId]['events']) < $limit) {
            $users[$userId]['events'][] = array(
                'title' => (string)($row['title'] ?? ''),
                'is_hidden' => !empty($row['is_hidden']),
            );
        }
    }

    return $users;
}

/**
 * Build the HTML tooltip for the managed-events badge.
 *
 * Titles are escaped twice: once for the HTML attribute and once for the
 * data-html="true" tooltip body, so event titles cannot inject markup.
 */
function users_admin_managed_events_tooltip(array $managed): string {
    $events = isset($managed['events']) && is_array($managed['events']) ? $managed['events'] : array();
    $total = isset($managed['count']) ? intval($managed['count']) : 0;

    $lines = array();
    foreach ($events as $event) {
        $title = htmlspecialchars(
            htmlspecialchars((string)($event['title'] ?? ''), ENT_QUOTES, 'UTF-8'),
            ENT_QUOTES,
            'UTF-8'
        );
        if (!empty($event['is_hidden'])) {
            $title .= ' (hidden)';
        }
        $lines[] = $title;
    }

    $remaining = $total - count($events);
    if ($remaining > 0) {
        $lines[] = '…and ' . $remaining . ' more';
    }

    return implode('<br>', $lines);
}
