<?php
/**
 * Helpers for the public works lists (voting and release).
 */

const WORKS_STATUS_OUT_OF_COMPO = 4;

/**
 * Is the work shown out of competition (not ranked, not votable)?
 */
function works_is_out_of_compo(array $work): bool {
    return intval($work['status'] ?? 0) === WORKS_STATUS_OUT_OF_COMPO;
}

/**
 * Can the work take part in voting?
 */
function works_can_vote(array $work): bool {
    return !empty($work['status_info']['voting']);
}

/** Publication windows for competition pages and lightweight work listings. */
function works_public_window(int $from, int $to, int $now): array {
    return [
        'voting_status' => ['available' => ($from || $to) && $from <= $now && $to >= $now],
        'release_status' => ['available' => (!$from && !$to) || ($to && $to < $now)],
    ];
}

/** For joined rows without the full competition and work records. */
function works_row_is_public(array $row, array $statuses, int $now): bool {
    if ($row['is_hidden']) return false;
    $row['status_info'] = $statuses[$row['status']] ?? [];
    return work_is_public($row, works_public_window((int)$row['voting_from'], (int)$row['voting_to'], $now));
}

/** The work page and direct video requests must use the same publication windows. */
function work_is_public(array $work, array $competition): bool {
    if (!empty($competition['release_status']['available'])) {
        return !empty($work['status_info']['release']);
    }
    return !empty($competition['voting_status']['available']) && (works_can_vote($work) || works_is_out_of_compo($work));
}

/**
 * Builds the voting list: numbered competition works first, out-of-compo works after them.
 *
 * @return array[] each item: ['work' => array, 'display_position' => int|null, 'out_of_compo' => bool]
 */
function works_voting_display_items(array $votingWorks, array $outOfCompoWorks): array {
    $items = [];
    $position = 1;
    foreach ($votingWorks as $work) {
        $items[] = [
            'work' => $work,
            'display_position' => $position++,
            'out_of_compo' => false,
        ];
    }

    foreach ($outOfCompoWorks as $work) {
        $items[] = [
            'work' => $work,
            'display_position' => null,
            'out_of_compo' => true,
        ];
    }

    return $items;
}

/**
 * Stable partition for the release list: out-of-compo works always go last.
 */
function works_release_display_items(array $works): array {
    $regular = [];
    $outOfCompo = [];
    foreach ($works as $work) {
        if (works_is_out_of_compo($work)) {
            $outOfCompo[] = $work;
        } else {
            $regular[] = $work;
        }
    }

    return array_merge($regular, $outOfCompo);
}
