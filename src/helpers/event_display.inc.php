<?php
/**
 * Helpers for the public event page.
 */

/**
 * Rows of the competition schedule for the event sidebar.
 *
 * Only phases with dates are returned, in Reception → Voting order.
 *
 * @return array[] each: ['type' => 'reception'|'voting', 'phase' => 'now'|'future'|'past',
 *                       'from' => int, 'to' => int, 'desc' => string]
 */
function compo_schedule_rows(array $compo): array {
    $rows = [];
    foreach (['reception', 'voting'] as $type) {
        $status = $compo[$type . '_status'] ?? [];
        if (!empty($status['now'])) {
            $phase = 'now';
        } elseif (!empty($status['future'])) {
            $phase = 'future';
        } elseif (!empty($status['past'])) {
            $phase = 'past';
        } else {
            continue;
        }

        $rows[] = [
            'type' => $type,
            'phase' => $phase,
            'from' => intval($compo[$type . '_from'] ?? 0),
            'to' => intval($compo[$type . '_to'] ?? 0),
            'desc' => (string) ($status['desc'] ?? ''),
        ];
    }

    return $rows;
}
