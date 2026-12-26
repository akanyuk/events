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

function works_title_with_author(array $work): string {
    return $work['title'] . (($work['author'] ?? '') !== '' ? ' by ' . $work['author'] : '');
}

/** Live voting and admin previews can run outside the regular voting window. */
function works_voting_title(array $work): string {
    return !empty($work['show_authors']) || works_is_out_of_compo($work)
        ? works_title_with_author($work) : $work['title'];
}

function works_public_title(array $work, int $now): string {
    $window = works_public_window((int)$work['voting_from'], (int)$work['voting_to'], $now);
    if ($window['release_status']['available']) {
        return works_title_with_author($work);
    }
    return $window['voting_status']['available'] ? works_voting_title($work) : $work['title'];
}

/** Can the work be shown in the voting page and competition preview? */
function works_is_voting_previewable(array $work): bool {
    return works_can_vote($work) || works_is_out_of_compo($work);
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

/** Returns voting score options from event settings or the default language list. */
function works_voting_options(array $event): array {
    $langMain = NFW::i()->getLang('main');
    $votingOptions = $langMain['voting votes'];
    if (!empty($event['options'])) {
        $votingOptions = [];
        foreach ($event['options'] as $v) {
            $votingOptions[$v['value']] = $v['label_' . NFW::i()->user['language']] ?: $v['value'];
        }
    }
    return $votingOptions;
}

/**
 * Renders the voting list shared by the public competition page and admin preview.
 *
 * @return array{worksBlock:string,votingWorks:array}
 */
function works_voting_section(array $event, array $compo, array $options = []): array {
    NFW::i()->registerFunction('display_work_media');
    $preview = !empty($options['preview']);
    $workID = !empty($options['work_id']) ? array_map('intval', (array)$options['work_id']) : null;
    $single = !empty($options['single']);
    $votingOptions = works_voting_options($event);

    $CWorks = new works();
    $votingFilter = [
        'voting_only' => true,
        'competition_id' => $compo['id'],
    ];
    if ($workID) {
        $votingFilter['work_id'] = $workID;
    }
    if ($preview) {
        $votingFilter['allow_hidden'] = true;
    }
    $votingWorks = $CWorks->getRecords(array(
        'load_attachments' => true,
        'load_attachments_icons' => false,
        'filter' => $votingFilter,
        'ORDER BY' => 'w.position',
        'skip_pagination' => true,
    ));

    $outFilter = [
        'statuses' => [WORKS_STATUS_OUT_OF_COMPO],
        'competition_id' => $compo['id'],
    ];
    if ($workID) {
        $outFilter['work_id'] = $workID;
    }
    if ($preview) {
        $outFilter['allow_hidden'] = true;
    }
    $outOfCompoWorks = $CWorks->getRecords(array(
        'load_attachments' => true,
        'load_attachments_icons' => false,
        'filter' => $outFilter,
        'ORDER BY' => 'w.position',
        'skip_pagination' => true,
    ));

    $votingWorks = is_array($votingWorks) ? $votingWorks : [];
    $outOfCompoWorks = is_array($outOfCompoWorks) ? $outOfCompoWorks : [];
    works_video::preload(array_column(array_merge($votingWorks, $outOfCompoWorks), 'id'));

    $worksBlock = '';
    foreach (works_voting_display_items($votingWorks, $outOfCompoWorks) as $item) {
        $work = $item['work'];
        if ($item['display_position'] !== null) {
            $work['position'] = $item['display_position'];
        }
        $displayOptions = [
            'rel' => 'voting',
            'single' => $single,
            'vote_options' => $item['out_of_compo'] ? [] : $votingOptions,
            'voting_system' => $event['voting_system'] ?? 'avg',
            'out_of_compo' => $item['out_of_compo'],
        ];
        if ($preview) {
            $work['main_link'] = NFW::i()->absolute_path . '/admin/works?action=update&record_id=' . (int)$work['id'];
            $displayOptions['hide_actions'] = true;
            $displayOptions['link_target'] = '_blank';
            $displayOptions['protected_media'] = true;
        }
        $worksBlock .= display_work_media($work, $displayOptions);
    }

    return [
        'worksBlock' => $worksBlock,
        'votingWorks' => $votingWorks,
    ];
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
