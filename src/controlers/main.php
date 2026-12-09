<?php
$pathParts = explode('/', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

require_once SRC_ROOT . '/helpers/works_display.inc.php';
require_once SRC_ROOT . '/helpers/event_display.inc.php';

NFW::i()->registerFunction('tmb');

$CPages = new pages();
$CEvents = new events();
$CCompetitions = new competitions();

$lang_main = NFW::i()->getLang('main');

$eventAlias = count($pathParts) > 1 ? $pathParts[1] : '';
$competitionAlias = count($pathParts) > 2 ? $pathParts[2] : '';
$workID = count($pathParts) > 3 ? intval($pathParts[3]) : 0;

if (!$eventAlias || !$CEvents->loadByAlias($eventAlias)) {
    // Normal page
    if (!$page = $CPages->loadPage()) {
        NFW::i()->stop(404);
    } elseif (!$page['is_active']) {
        NFW::i()->stop('inactive');
    }

    NFW::i()->assign('page', $page);
    NFW::i()->display('main.tpl');
}

// Any `event` page can store votekey from request
$votekey = new votekey($CEvents->record['id']);
NFW::i()->assign('votekey', $votekey); // Empty votekey by default

if (!NFW::i()->user['is_guest']) {
    $votekey = votekey::findOrCreateVotekey($CEvents->record['id'], NFW::i()->user['email']);
    if (!$votekey->error) {
        $votekey->cookieStore();
        NFW::i()->assign('votekey', $votekey);
    }
} else if (isset($_GET['key'])) {
    $votekey = votekey::getVotekey($_GET['key'], $CEvents->record['id']);
    if (!$votekey->error) {
        $votekey->cookieStore();
        NFW::i()->assign('votekey', $votekey);
    }
} else {
    $votekey = votekey::cookieRestore($CEvents->record['id']);
    if (!$votekey->error) {
        NFW::i()->assign('votekey', $votekey);
    }
}

// Page with event, competition or work
$page = $CPages->record;
$page['path'] = "foo";  // Unnecessary. Preventing `index` page

if (!$competitionAlias && !$workID) {
    // Event page
    NFWX::i()->mainHeaderTittle = $CEvents->record['title'];
    $page['title'] = $CEvents->record['title'];

    NFWX::i()->main_og['title'] = $CEvents->record['title'];
    NFWX::i()->main_og['description'] = $CEvents->record['announcement_og'] ?: strip_tags($CEvents->record['announcement']);
    if ($CEvents->record['preview_img_large']) {
        NFWX::i()->main_og['image'] = tmb($CEvents->record['preview_large'], 500, 500, array('complementary' => true));
    }

    $competitions = $CCompetitions->getRecords(array('filter' => array('event_id' => $CEvents->record['id'])));

    $CCompetitionsGroups = new competitions_groups();
    $competitionsGroups = $CCompetitionsGroups->getRecords($CEvents->record['id']);

    $worksBlock = '';
    $votingBlock = '';

    // Special render - event with only one compo
    if (count($competitions) == 1) {
        $c = reset($competitions);
        $CCompetitions->reload($c['id']);
        list($worksBlock, $votingBlock) = renderWorksBlock($CEvents->record, $CCompetitions->record);
    }

    $page['content'] = $CEvents->renderAction(array(
        'event' => $CEvents->record,
        'competitions' => $competitions,
        'competitionsGroups' => $competitionsGroups,
        'worksBlock' => $worksBlock,
        'votingBlock' => $votingBlock,
    ), 'record');

    NFW::i()->assign('page', $page);
    NFW::i()->display('main.tpl');
}

if (!$CCompetitions->loadByAlias($competitionAlias, $CEvents->record['id'])) {
    NFW::i()->stop(404);
}

if (!$workID) {
    // Competition page
    $competitions = $CCompetitions->getRecords(array('filter' => array('event_id' => $CEvents->record['id'])));
    if (count($competitions) == 1) {
        header('Location: ' . NFW::i()->absolute_path . '/' . $CEvents->record['alias']);
    }

    NFW::i()->breadcrumb = array(
        array('url' => $CEvents->record['alias'], 'desc' => $CEvents->record['title']),
        array('desc' => $CCompetitions->record['title'])
    );
    if ($CCompetitions->record['voting_status']['available'] && $CCompetitions->record['voting_works']) {
        NFW::i()->breadcrumb_status = '<span class="badge text-bg-danger">' . $lang_main['voting to'] . ': ' . date('d.m.Y H:i', $CCompetitions->record['voting_to']) . '</span>';
    }

    $page['title'] = $CCompetitions->record['title'];
    NFWX::i()->mainHeaderTittle = $CCompetitions->record['title'];
    NFWX::i()->mainHeaderTittleXl = $CEvents->record['title'] . ' / ' . $CCompetitions->record['title'];

    NFWX::i()->main_og['title'] = $CCompetitions->record['title'];
    NFWX::i()->main_og['description'] = $CEvents->record['title'];
    if ($CEvents->record['preview_img_large']) {
        NFWX::i()->main_og['image'] = tmb($CEvents->record['preview_large'], 500, 500, array('complementary' => true));
    }

    list($worksBlock, $votingBlock) = renderWorksBlock($CEvents->record, $CCompetitions->record);

    $CCompetitionsGroups = new competitions_groups();

    $page['content'] = NFW::i()->fetch(NFW::i()->findTemplatePath('competitions/main/record.tpl'), [
        'announcement' => $CCompetitions->record['announcement'],
        'competitions' => $CCompetitions->getRecords(array('filter' => array('event_id' => $CEvents->record['id']))),
        'competitionsGroups' => $CCompetitionsGroups->getRecords($CEvents->record['id']),
        'competitionID' => $CCompetitions->record['id'],
        'hideWorksCount' => $CEvents->record['hide_works_count'],
        'worksBlock' => $worksBlock,
        'votingBlock' => $votingBlock,
        'workComments' => '',
    ]);

    NFW::i()->assign('page', $page);
    NFW::i()->display('main.tpl');
}

// Work page
$CWorks = new works($workID);
if (!$CWorks->record['id'] || $CWorks->record['competition_id'] != $CCompetitions->record['id']) {
    NFW::i()->stop(404);
}

if (!$CCompetitions->record['voting_status']['available'] && !$CCompetitions->record['release_status']['available']) {
    NFW::i()->stop(404);
}

if ($CCompetitions->record['voting_status']['available'] && !$CWorks->record['status_info']['voting'] && !works_is_out_of_compo($CWorks->record)) {
    NFW::i()->stop(404);
}

if ($CCompetitions->record['release_status']['available'] && !$CWorks->record['status_info']['release']) {
    NFW::i()->stop(404);
}

$competitions = $CCompetitions->getRecords(array('filter' => array('event_id' => $CEvents->record['id'])));

NFW::i()->breadcrumb = [
    ['url' => $CEvents->record['alias'], 'desc' => $CEvents->record['title']],
];
if (count($competitions) > 1) {
    NFW::i()->breadcrumb[] = ['url' => $CEvents->record['alias'] . '/' . $CCompetitions->record['alias'], 'desc' => $CCompetitions->record['title']];

}

$page['title'] = $CWorks->record['display_title'];
NFWX::i()->mainHeaderTittle = $CWorks->record['title'];
NFWX::i()->mainHeaderTittleXl = $CWorks->record['display_title'];

NFWX::i()->main_og['title'] = $CWorks->record['display_title'];
NFWX::i()->main_og['description'] = $CEvents->record['title'] . ' / ' . $CCompetitions->record['title'];
if ($CWorks->record['screenshot']) {
    NFW::i()->registerFunction('cache_media');
    NFWX::i()->main_og['image'] = cache_media($CWorks->record['screenshot'], 640);
}

list($worksBlock, $votingBlock) = renderWorksBlock($CEvents->record, $CCompetitions->record, $workID);

$CCompetitionsGroups = new competitions_groups();
$competitionsGroups = $CCompetitionsGroups->getRecords($CEvents->record['id']);

$worksComments = NFW::i()->fetch(NFW::i()->findTemplatePath('works_comments/_work_comments.tpl'), [
    'workID' => $CWorks->record['id'],
]);

$page['content'] = NFW::i()->fetch(NFW::i()->findTemplatePath('competitions/main/record.tpl'), [
    'announcement' => $CCompetitions->record['announcement'],
    'competitions' => $competitions,
    'competitionsGroups' => $competitionsGroups,
    'competitionID' => $CCompetitions->record['id'],
    'hideWorksCount' => $CEvents->record['hide_works_count'],
    'worksBlock' => $worksBlock,
    'votingBlock' => $votingBlock,
    'workComments' => $worksComments,
]);

NFW::i()->assign('page', $page);
NFW::i()->display('main.tpl');

function renderWorksBlock(array $event, array $compo, $workID = 0): array {
    NFW::i()->registerFunction('display_work_media');
    $CWorks = new works();
    $worksBlock = '';
    if ($compo['release_status']['available'] && $compo['release_works']) {
        $filter = [
            'release_only' => true,
            'competition_id' => $compo['id'],
            'work_id' => $workID ? [$workID] : null,
        ];
        $releaseWorks = $CWorks->getRecords(array(
            'load_attachments' => true,
            'load_attachments_icons' => false,
            'filter' => $filter,
            'ORDER BY' => 'sorting_place, w.average_vote DESC, w.total_scores DESC, w.position',
            'skip_pagination' => true,
        ));
        $releaseWorks = works_release_display_items(is_array($releaseWorks) ? $releaseWorks : []);
        foreach ($releaseWorks as $work) {
            $worksBlock .= display_work_media($work, [
                'rel' => 'release',
                'single' => (bool)$workID,
                'voting_system' => $event['voting_system'],
                'out_of_compo' => works_is_out_of_compo($work),
            ]);
        }
        return [$worksBlock, ""];
    } elseif ($compo['voting_status']['available'] && ($compo['voting_works'] || $workID)) {
        $langMain = NFW::i()->getLang('main');
        $votingOptions = $langMain['voting votes'];
        if (!empty($event['options'])) {
            $votingOptions = [];
            foreach ($event['options'] as $v) {
                $votingOptions[$v['value']] = $v['label_' . NFW::i()->user['language']] ? $v['label_' . NFW::i()->user['language']] : $v['value'];
            }
        }

        $filter = [
            'voting_only' => true,
            'competition_id' => $compo['id'],
            'work_id' => $workID ? [$workID] : null,
        ];
        $votingWorks = $CWorks->getRecords(array(
            'load_attachments' => true,
            'load_attachments_icons' => false,
            'filter' => $filter,
            'ORDER BY' => 'w.position',
            'skip_pagination' => true,
        ));

        $outOfCompoWorks = $CWorks->getRecords(array(
            'load_attachments' => true,
            'load_attachments_icons' => false,
            'filter' => [
                'statuses' => [WORKS_STATUS_OUT_OF_COMPO],
                'competition_id' => $compo['id'],
                'work_id' => $workID ? [$workID] : null,
            ],
            'ORDER BY' => 'w.position',
            'skip_pagination' => true,
        ));

        $votingWorks = is_array($votingWorks) ? $votingWorks : [];
        $outOfCompoWorks = is_array($outOfCompoWorks) ? $outOfCompoWorks : [];

        foreach (works_voting_display_items($votingWorks, $outOfCompoWorks) as $item) {
            $work = $item['work'];
            if ($item['display_position'] !== null) {
                $work['position'] = $item['display_position'];
            }

            $worksBlock .= display_work_media($work, [
                'rel' => 'voting',
                'single' => (bool)$workID,
                'vote_options' => $item['out_of_compo'] ? [] : $votingOptions,
                'voting_system' => $event['voting_system'],
                'out_of_compo' => $item['out_of_compo'],
            ]);
        }

        $votingBlock = NFW::i()->fetch(NFW::i()->findTemplatePath('competitions/main/_voting.tpl'), [
            'eventID' => $event['id'],
            'works' => $votingWorks,
        ]);

        return [$worksBlock, $votingBlock];
    }

    return ["", ""];
}
