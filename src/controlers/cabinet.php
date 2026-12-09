<?php

$langMain = NFW::i()->getLang('main');

// Do action
if (isset($_GET['action'])) {
    if (NFW::i()->user['is_guest']) {
        NFWX::i()->jsonError(403, 'Authorization required');
    }
    if (NFW::i()->user['is_blocked']) {
        NFWX::i()->jsonError(403, 'Account disabled');
    }

    switch ($_GET['action']) {
        case 'work_files':
            $CWorks = new works($_GET['work_id']);
            if (!$CWorks->record['id']) {
                $this->error($CWorks->last_msg, __FILE__, __LINE__);
                NFWX::i()->jsonError(400, $this->last_msg);
            }

            if ((int) $CWorks->record['posted_by'] !== (int) NFW::i()->user['id']
                && !NFW::i()->checkPermissions('check_manage_event', $CWorks->record['event_id'])) {
                NFWX::i()->jsonError(403, 'No permissions');
            }

            $files = [];
            foreach ($CWorks->record['media_info'] as $a) {
                $file = [
                    'url' => $a['url'],
                    'basename' => $a['basename'],
                    'postedBy' => date('d.m.Y H:i', $a['posted']) . ' by ' . $a['posted_username'],
                    'isScreenshot' => $a['is_screenshot'],
                    'isImage' => $a['is_image'],
                    'isAudio' => $a['is_audio'],
                    'isVoting' => $a['is_voting'],
                    'isRelease' => $a['is_release'],
                ];
                if ($a['type'] == 'image') {
                    list($width, $height) = getimagesize($a['fullpath']);
                    $file['icon'] = $a['tmb_prefix'] . '96';
                    $file['filesize'] = $a['filesize_str'] . ' ' . '[' . $width . 'x' . $height . ']';
                } else {
                    $file['icon'] = $a['icons']['64x64'];
                    $file['filesize'] = $a['filesize_str'];
                }

                $files[] = $file;
            }

            NFWX::i()->jsonSuccess(['files' => $files]);
            break;
        case 'work_activity':
            $CWorks = new works($_GET['work_id']);
            if (!$CWorks->record['id']) {
                $this->error($CWorks->last_msg, __FILE__, __LINE__);
                NFWX::i()->jsonError(400, $this->last_msg);
            }

            if ((int) $CWorks->record['posted_by'] !== (int) NFW::i()->user['id']
                && !NFW::i()->checkPermissions('check_manage_event', $CWorks->record['event_id'])) {
                NFWX::i()->jsonError(403, 'No permissions');
            }

            $CWorksActivity = new works_activity();
            $records = $CWorksActivity->records($CWorks->record);
            if ($CWorksActivity->error) {
                NFWX::i()->jsonError(400, $CWorksActivity->last_msg);
            }

            NFWX::i()->jsonSuccess([
                'records' => $records,
                'unread' => works_activity::authorUnread(),
            ]);
            break;
        case 'activity_message':
            $req = json_decode(file_get_contents('php://input'));

            $CWorks = new works($req->workID);
            if (!$CWorks->record['id']) {
                NFWX::i()->jsonError(400, 'Bad request');
            }

            if ((int) $CWorks->record['posted_by'] !== (int) NFW::i()->user['id']
                && !NFW::i()->checkPermissions('check_manage_event', $CWorks->record['event_id'])) {
                NFWX::i()->jsonError(403, 'No permissions');
            }

            if (!$req->message) {
                $langMain = NFW::i()->getLang('main');
                NFWX::i()->jsonError(400, ['message' => $langMain['cabinet message required']]);
            }

            if (!works_activity::addMessage($CWorks->record['id'], $req->message)) {
                $this->error('Unable to save message', __FILE__, __LINE__, NFW::i()->db->error());
                NFWX::i()->jsonError(500, ['debug' => NFW::i()->db->error], 'Save message failed');
            }

            NFWX::i()->jsonSuccess([
                'message' => $req->message,
                'is_message' => true,
                'posted' => time(),
                'posted_by' => intval(NFW::i()->user['id']),
                'poster_username' => NFW::i()->user['username'],
            ]);
            break;
        case 'upload_work':
            $req = json_decode(file_get_contents('php://input'));

            $CCompetitions = new competitions($req->competition_id);
            if (!$CCompetitions->record['id']) {
                NFWX::i()->jsonError(400, 'System error: competition not found');
            }

            $CEvents = new events($CCompetitions->record['event_id']);
            if (!$CEvents->record['id']) {
                NFWX::i()->jsonError(400, 'System error: event not found');
            }

            $CWorks = new works();
            if (!$CWorks->loadEditorOptions($CEvents->record['id'], array('open_reception' => true))) {
                NFWX::i()->jsonError(400, $CWorks->last_msg);
            }

            $r = [];
            foreach (array('competition_id', 'title', 'author', 'platform', 'format', 'author_note') as $field) {
                if (isset($req->$field)) {
                    $r[$field] = $req->$field;
                }
            }
            $CWorks->formatAttributes($r);
            $CWorks->record['status'] = WORKS_STATUS_UNCHECKED;

            if ($req->author_note) {
                $CWorks->record['author_note'] = $req->author_note;
            }

            $desc = array();
            if ($req->description_refs) {
                $desc[] = 'Display additional: ' . $req->description_refs;
            }
            if ($req->description_on_cancel) {
                $desc[] = 'If compo cancelled: ' . $req->description_on_cancel;
            }
            if ($req->description) {
                $desc[] = 'Comment for organizers:' . "\n" . $req->description;
            }
            $CWorks->record['description'] = implode("\n\n", $desc);

            $validateErrors = $CWorks->validate();

            $CMedia = new media();
            $mediaError = $CMedia->countSessionFiles('works') ? "" : $langMain['works upload no file error'];

            if (!empty($validateErrors) || $mediaError != "") {
                if (empty($validateErrors)) {
                    NFWX::i()->jsonError(400, $mediaError);
                }

                NFWX::i()->jsonError(400, $validateErrors, $mediaError ?: $CWorks->last_msg);
            }

            // Begin saving

            $CWorks->saveWork();
            if ($CWorks->error) {
                NFWX::i()->jsonError(400, $CWorks->last_msg);
            }

            NFWX::i()->hook("works_add_save_success", $CEvents->record['alias'], array('record' => $CWorks->record, 'req' => $req));

            // Adding media files
            $CMedia->closeSession('works', $CWorks->record['id']);

            works_activity::authorAddWork($CWorks->record);

            NFWX::i()->jsonSuccess(['message' => $langMain['works upload success message']]);
            break;
        default:
            NFWX::i()->jsonError(400, "Unknown action");
    }
}

if (NFW::i()->user['is_guest']) {
    header('Location: ' . NFW::i()->absolute_path);
} elseif (NFW::i()->user['is_blocked']) {
    NFW::i()->stop('User\'s profile disabled by administration.', 'error-page');
}

// Determine page, disable subdirectories
$pathParts = explode(DIRECTORY_SEPARATOR, parse_url(trim($_SERVER['REQUEST_URI'], DIRECTORY_SEPARATOR), PHP_URL_PATH));
switch (count($pathParts) == 2 ? $pathParts[1] : false) {
    case 'works_list':
        $CWorks = new works();
        $records = $CWorks->getRecords(array(
            'filter' => array('posted_by' => NFW::i()->user['id'], 'allow_hidden' => true),
            'ORDER BY' => 'w.posted DESC',
            'load_attachments' => true,
            'load_attachments_icons' => false,
            'skip_pagination' => true
        ));

        $unread = [];
        if (!empty($records)) {
            $unread = works_activity::unreadExplained(true);
        }

        $content = $CWorks->renderAction([
            'records' => $records,
            'unread' => $unread,
        ], 'cabinet/list');
        NFW::i()->registerResource('cabinet');
        break;
    case 'works_view':
        $CWorks = new works($_GET['record_id']);
        if (!$CWorks->record['id'] || $CWorks->record['posted_by'] != NFW::i()->user['id']) {
            NFW::i()->stop(NFW::i()->lang['Errors']['Bad_request'], 'error-page');
        }

        $content = $CWorks->renderAction('cabinet/view');
        NFW::i()->registerResource('cabinet');
        break;
    case 'works_add':
        // Collect events with reception opened
        $events = array();
        $CCompetitions = new competitions();
        foreach ($CCompetitions->getRecords(array('filter' => array('open_reception' => true))) as $c) {
            $events[] = $c['event_alias'];
        }
        $events = array_unique($events);

        if (empty($events)) {
            NFW::i()->stop($langMain['events no open'], 'error-page');
        }

        $CWorks = new works();

        // Choose event
        if (count($events) > 1 && !isset($_GET['event'])) {
            $CEvents = new events();
            $content = $CWorks->renderAction([
                'events' => $CEvents->getRecords([
                    'load_media' => true,
                    'order' => 'date_from ASC',
                    'filter' => ['aliases' => $events],
                ])
            ], 'cabinet/add_choose_event');
        } else {
            $eventAlias = $_GET['event'] ?? reset($events);

            if (!in_array($eventAlias, $events)) {
                NFW::i()->stop(404);
            }

            $CEvents = new events();
            if (!$CEvents->loadByAlias($eventAlias)) {
                NFW::i()->stop(404);
            }

            $competition = [];
            if (isset($_GET['competition'])) {
                $CCompetitions = new competitions();
                if (!$CCompetitions->loadByAlias($_GET['competition'], $CEvents->record['id'])) {
                    NFW::i()->stop(404);
                }
                $competition = $CCompetitions->record;
            }

            if (!$CWorks->loadEditorOptions($CEvents->record['id'], array('open_reception' => true))) {
                NFW::i()->stop(404);
            }

            $content = $CWorks->renderAction([
                'event' => $CEvents->record,
                'competition' => $competition,
            ], 'cabinet/add');
        }
        break;
    default:
        NFW::i()->stop(404);
        return; // Not necessary. Linter related
}

NFW::i()->assign('page', ['path' => 'cabinet', 'content' => $content]);
NFW::i()->display('main.tpl');
