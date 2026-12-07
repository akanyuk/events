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
