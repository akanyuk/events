<?php

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

require_once SRC_ROOT . '/helpers/chat_sso.inc.php';
require_once SRC_ROOT . '/helpers/live_voting_stream.inc.php';
require_once SRC_ROOT . '/helpers/stream_admin_access.inc.php';
require_once SRC_ROOT . '/helpers/telegram_outbox.inc.php';
require_once SRC_ROOT . '/helpers/api_cors.inc.php';

// Browser access to the 53c endpoints. Headers are set before the switch so
// error responses carry them too; foreign origins get no headers.
if (api_cors_endpoint((string) $path)) {
    $corsOrigins = isset(NFW::i()->cfg['api']['cors_origins']) && is_array(NFW::i()->cfg['api']['cors_origins'])
        ? NFW::i()->cfg['api']['cors_origins']
        : array();
    $corsMethod = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';
    if (api_cors_apply((string) ($_SERVER['HTTP_ORIGIN'] ?? ''), $corsOrigins, $corsMethod)) {
        exit;
    }
}

if (strpos($path, 'api/v2') !== false) {
    require(SRC_ROOT . "/helpers/api_v2.inc.php");
    new apiV2($path);
}

switch ($path) {
    case '/api/sso/identity':
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        // Defensive reads mirroring sso.php: a partial local override must fail
        // closed (403/503), never raise a TypeError or a 500.
        $allowedOrigins = isset(NFW::i()->cfg['sso']['chat_origins']) && is_array(NFW::i()->cfg['sso']['chat_origins'])
            ? NFW::i()->cfg['sso']['chat_origins']
            : array();
        $secret = isset(NFW::i()->cfg['sso']['chat_secret']) && is_string(NFW::i()->cfg['sso']['chat_secret'])
            ? NFW::i()->cfg['sso']['chat_secret']
            : '';
        $ttl = isset(NFW::i()->cfg['sso']['jwt_ttl']) && is_numeric(NFW::i()->cfg['sso']['jwt_ttl'])
            ? (int) NFW::i()->cfg['sso']['jwt_ttl']
            : 300;

        if ($secret === '') {
            NFWX::i()->jsonError(503, 'SSO is not configured');
        }

        if (!chat_sso_origin_allowed($origin, $allowedOrigins)) {
            NFWX::i()->jsonError(403, 'Origin not allowed');
        }

        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Methods: GET, OPTIONS');
        header('Access-Control-Allow-Headers: Accept, Content-Type');
        header('Vary: Origin');
        header('Cache-Control: no-store');

        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(204);
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            NFWX::i()->jsonError(405, 'Method not allowed');
        }

        $user = NFW::i()->user;
        if (!chat_sso_user_allowed($user, (int) NFW::i()->cfg['users_group_id_unverified'])) {
            NFWX::i()->jsonError(401, 'Not logged in');
        }

        $claims = array(
            'iss' => rtrim(NFW::i()->absolute_path, '/'),
            'aud' => 'stream',
            'sub' => (int) $user['id'],
            'realname' => trim((string) $user['realname']) !== '' ? trim((string) $user['realname']) : $user['username'],
            'iat' => time(),
            'exp' => time() + $ttl,
            'jti' => bin2hex(random_bytes(8)),
        );

        NFWX::i()->jsonSuccess(array(
            'token' => chat_sso_sign($claims, $secret),
            'expires' => $ttl,
            'user' => array(
                'id' => $claims['sub'],
                'realname' => $claims['realname'],
            ),
        ));
        break;
    case '/api/events/upcoming-current':
        $CEvents = new events();

        $dom = newDomDocument();
        $Events = createElement($dom, 'Events');
        foreach ($CEvents->getRecords(array('filter' => array('upcoming-current' => true), 'order' => 'date_from', 'load_media' => true)) as $record) {
            $Event = createElement($dom, 'Event');
            $Event->setAttribute('ID', $record['id']);
            $Event->appendChild(createElement($dom, 'Title', $record['title']));
            $Event->appendChild(createElement($dom, 'URL', NFW::i()->absolute_path . '/' . $record['alias']));
            $Event->appendChild(createElement($dom, 'Announcement'))->appendChild($dom->createTextNode($record['announcement']));
            $Event->appendChild(createElement($dom, 'DateFrom', $record['date_from']));
            $Event->appendChild(createElement($dom, 'DateTo', $record['date_to']));
            $Event->appendChild(createElement($dom, 'IsLogo', $record['is_preview_img']));
            $Event->appendChild(createElement($dom, 'Logo', $record['preview_img']));
            $Events->appendChild($Event);
        }

        apiSuccess($dom, [$Events]);
        break;
    case '/api/events/read':
        if (!isset($_REQUEST['Alias'])) {
            apiError(400, NFW::i()->lang['Errors']['Bad_request']);
        }

        $CEvents = new events();
        if (!$CEvents->loadByAlias($_REQUEST['Alias'])) {
            apiError(400, 'event not found');
        }

        $approved_works = 0;
        $total_works = 0;
        if (!$CEvents->record['hide_works_count']) {
            $CWorks = new works();
            $records = $CWorks->getRecords(array(
                'filter' => array(
                    'event_id' => $CEvents->record['id'],
                ),
                'skip_pagination' => true,
            ));

            $total_works = count($records);
            foreach ($records as $r) {
                if ($r['status_info']['voting'] && $r['status_info']['release']) {
                    $approved_works++;
                }
            }
        }

        $dom = newDomDocument();

        $Event = createElement($dom, 'Event');
        $Event->setAttribute('ID', $CEvents->record['id']);
        $Event->appendChild(createElement($dom, 'Title', $CEvents->record['title']));
        $Event->appendChild(createElement($dom, 'URL', NFW::i()->absolute_path . '/' . ($CEvents->record['alias'])));
        $Event->appendChild(createElement($dom, 'Announcement'))->appendChild($dom->createTextNode(($CEvents->record['announcement'])));
        $Event->appendChild(createElement($dom, 'DateFrom', $CEvents->record['date_from']));
        $Event->appendChild(createElement($dom, 'DateTo', $CEvents->record['date_to']));
        $Event->appendChild(createElement($dom, 'IsLogo', $CEvents->record['is_preview_img']));
        $Event->appendChild(createElement($dom, 'Logo', $CEvents->record['preview_img']));
        $Event->appendChild(createElement($dom, 'TotalWorks', $total_works));
        $Event->appendChild(createElement($dom, 'ApprovedWorks', $approved_works));
        $dom->appendChild($Event);

        apiSuccess($dom, [$Event]);
        break;
    case '/api/competitions/get53c':
        $CCompetitions = new competitions(NFWX::i()->project_settings['53c_competition_id']);
        if (!$CCompetitions->record['id']) {
            apiError(400, '53c competition not found');
        }

        $CEvents = new events($CCompetitions->record['event_id']);
        if (!$CCompetitions->record['id']) {
            apiError(400, 'Event for 53c competition not found');
        }

        $reception_available = $CCompetitions->record['reception_from'] < NFWX::i()->actual_date && $CCompetitions->record['reception_to'] > NFWX::i()->actual_date ? 1 : 0;

        $dom = newDomDocument();
        $competition = createElement($dom, 'Competition');
        $competition->appendChild(createElement($dom, 'Title', $CCompetitions->record['title']));
        $competition->appendChild(createElement($dom, 'EventTitle', $CEvents->record['title']));
        $competition->appendChild(createElement($dom, 'ReceptionAvailable', $reception_available));
        $competition->appendChild(createElement($dom, 'ReceptionFrom', $CCompetitions->record['reception_from']));
        $competition->appendChild(createElement($dom, 'ReceptionTo', $CCompetitions->record['reception_to']));
        $competition->appendChild(createElement($dom, 'VotingFrom', $CCompetitions->record['voting_from']));
        $competition->appendChild(createElement($dom, 'VotingTo', $CCompetitions->record['voting_to']));

        apiSuccess($dom, [$competition]);
        break;
    case '/api/competitions/upload53c':
        $CWorks = new works53c();
        if (!$CWorks->loadFromUploadedFile('file53c')) {
            apiError(400, $CWorks->last_msg);
        }

        if (!$CWorks->add53c($_POST)) {
            apiError(400, $CWorks->last_msg);
        }

        $dom = newDomDocument();
        apiSuccess($dom);
        break;
    case '/api/works/get':
        $CWorks = new works();
        $options = array(
            'filter' => array('released_only' => true),
            'ORDER BY' => 'w.id DESC',
            'limit' => isset($_REQUEST['Limit']) && intval($_REQUEST['Limit']) > 0 && intval($_REQUEST['Limit']) < 100 ? intval($_REQUEST['Limit']) : 99,
            'offset' => $_REQUEST['Offset'] ?? null,
        );

        if (isset($_REQUEST['EventID']) && $_REQUEST['EventID']) {
            $options['filter']['event_id'] = $_REQUEST['EventID'];
        }

        if (isset($_REQUEST['CompetitionID']) && $_REQUEST['CompetitionID']) {
            $options['filter']['competition_id'] = $_REQUEST['CompetitionID'];
        }

        list($records, $foo, $num_filtered) = $CWorks->getRecords($options);

        $dom = newDomDocument();

        $Filtered = createElement($dom, 'Filtered', $num_filtered);
        $Fetched = createElement($dom, 'Fetched', count($records));

        $Works = createElement($dom, 'Works');
        foreach ($records as $record) {
            $Work = createElement($dom, 'Work');
            $Work->setAttribute('ID', $record['id']);
            $Work->appendChild(createElement($dom, 'Title'))->appendChild($dom->createTextNode($record['title']));
            $Work->appendChild(createElement($dom, 'Author'))->appendChild($dom->createTextNode($record['author']));
            $Work->appendChild(createElement($dom, 'URL', $record['main_link']));
            $Work->appendChild(createElement($dom, 'ReleaseURL', $record['release_link'] ? $record['release_link']['url'] : null));

            $Competition = createElement($dom, 'Competition');
            $Competition->setAttribute('ID', $record['competition_id']);
            $Competition->appendChild(createElement($dom, 'Title'))->appendChild($dom->createTextNode($record['competition_title']));
            $Competition->appendChild(createElement($dom, 'WorksType', $record['works_type']));
            $Work->appendChild($Competition);

            $Event = createElement($dom, 'Event');
            $Event->setAttribute('ID', $record['event_id']);
            $Event->appendChild(createElement($dom, 'Title'))->appendChild($dom->createTextNode($record['event_title']));
            $Event->appendChild(createElement($dom, 'DateFrom', $record['event_from']));
            $Event->appendChild(createElement($dom, 'DateTo', $record['event_to']));
            $Work->appendChild($Event);

            $Works->appendChild($Work);
        }

        apiSuccess($dom, array($Filtered, $Fetched, $Works));
        break;
    case '/api/stream/live-voting':
        // Signed server-to-server endpoint consumed by the stream frontend.
        // Deliberately accepts no browser requests: a foreign Origin is always
        // rejected, and the response must never be cached or echoed back.
        header('Cache-Control: no-store');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            NFWX::i()->jsonError(405, 'Method not allowed');
        }

        if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== '') {
            NFWX::i()->jsonError(403, 'Origin not allowed');
        }

        // Defensive reads: a partial local override must fail closed (503)
        // rather than raise a warning and sign with an empty key.
        $secret = isset(NFW::i()->cfg['sso']['chat_secret']) && is_string(NFW::i()->cfg['sso']['chat_secret'])
            ? NFW::i()->cfg['sso']['chat_secret']
            : '';
        if ($secret === '') {
            NFWX::i()->jsonError(503, 'SSO is not configured');
        }

        $signature = isset($_SERVER['HTTP_X_STREAM_SIGNATURE']) && is_string($_SERVER['HTTP_X_STREAM_SIGNATURE'])
            ? trim($_SERVER['HTTP_X_STREAM_SIGNATURE'])
            : '';
        if ($signature === '') {
            NFWX::i()->jsonError(403, 'Signature required');
        }

        $body = file_get_contents('php://input', false, null, 0, 8192);
        if (!is_string($body) || $body === '') {
            NFWX::i()->jsonError(400, 'Invalid request body');
        }

        $decoded = json_decode($body);
        if (!$decoded instanceof stdClass) {
            NFWX::i()->jsonError(400, 'Invalid request body');
        }
        $payload = (array) $decoded;

        // Validates the HMAC with hash_equals and the integer `ts` within ±300 s.
        if (!live_voting_stream_verify($body, $signature, $secret, time())) {
            NFWX::i()->jsonError(403, 'Invalid signature');
        }

        $action = isset($payload['action']) && is_string($payload['action']) ? $payload['action'] : '';
        if (!in_array($action, array('state', 'myVotes', 'vote'), true)) {
            NFWX::i()->jsonError(400, 'Unknown action');
        }

        $alias = isset($payload['alias']) && is_string($payload['alias']) ? $payload['alias'] : '';
        if (preg_match('/\A[a-z0-9_-]{1,32}\z/', $alias) !== 1) {
            NFWX::i()->jsonError(400, 'Invalid alias');
        }

        $CEvents = new events();
        if (!$CEvents->loadByAlias($alias) || empty($CEvents->record['id'])) {
            NFWX::i()->jsonError(404, 'Event not found');
        }
        $eventID = (int) $CEvents->record['id'];

        if ($action === 'state') {
            NFWX::i()->jsonSuccess(live_voting::PublicState($eventID, live_voting::GetState($eventID)));
        }

        // `myVotes` and `vote` operate on behalf of a specific events user.
        $uid = isset($payload['uid']) && is_int($payload['uid']) ? $payload['uid'] : 0;
        if ($uid <= 0) {
            NFWX::i()->jsonError(401, 'Authorization required');
        }

        $CUser = new users($uid);
        $userRecord = isset($CUser->record) && is_array($CUser->record) ? $CUser->record : array();
        $unverifiedGroupId = isset(NFW::i()->cfg['users_group_id_unverified']) && is_numeric(NFW::i()->cfg['users_group_id_unverified'])
            ? (int) NFW::i()->cfg['users_group_id_unverified']
            : 0;
        if (empty($userRecord['id']) || !chat_sso_user_allowed($userRecord, $unverifiedGroupId)) {
            NFWX::i()->jsonError(401, 'Authorization required');
        }

        $state = live_voting::GetState($eventID);
        $workIDs = array();
        if (isset($state['works']) && is_array($state['works'])) {
            foreach ($state['works'] as $work) {
                if (is_array($work) && isset($work['id']) && (int) $work['id'] > 0) {
                    $workIDs[] = (int) $work['id'];
                }
            }
        }

        if ($action === 'myVotes') {
            // Never run `IN ()`: an empty active set means no votes to report.
            if (!$workIDs) {
                NFWX::i()->jsonSuccess(array('ok' => true, 'voted' => new stdClass()));
            }

            $votekey = votekey::findOrCreateVotekey($eventID, (string) ($userRecord['email'] ?? ''));
            if ($votekey->error) {
                NFWX::i()->jsonError(503, 'Unable to load votes');
            }

            $CVote = new vote();
            $voted = $CVote->getWorksVotes($workIDs, $votekey);
            if ($CVote->error) {
                NFWX::i()->jsonError(503, 'Unable to load votes');
            }
            $voted = is_array($voted) ? array_map('intval', $voted) : array();
            NFWX::i()->jsonSuccess(array('ok' => true, 'voted' => (object) $voted));
        }

        // action === 'vote'
        $workID = isset($payload['workID']) && is_numeric($payload['workID']) ? (int) $payload['workID'] : 0;
        if ($workID <= 0) {
            NFWX::i()->jsonError(400, 'Invalid work');
        }

        $CWorks = new works($workID);
        if (empty($CWorks->record['id']) || (int) $CWorks->record['event_id'] !== $eventID) {
            NFWX::i()->jsonError(400, 'Invalid work');
        }

        $voteValue = live_voting_stream_vote_value(
            isset($payload['vote']) ? $payload['vote'] : null,
            $CEvents->votingOptions()
        );
        if ($voteValue === null) {
            NFWX::i()->jsonError(400, 'Invalid vote');
        }

        $clientIp = live_voting_stream_client_ip(isset($payload['client_ip']) ? $payload['client_ip'] : '');
        $userAgent = live_voting_stream_user_agent(isset($payload['user_agent']) ? $payload['user_agent'] : '');

        $CVote = new vote();
        if (!$CVote->addLiveVoteForUser($userRecord, $workID, $voteValue, $clientIp, $userAgent)) {
            NFWX::i()->jsonError(400, 'Vote rejected');
        }

        NFWX::i()->jsonSuccess(array('ok' => true, 'voted' => (object) array($workID => $voteValue)));
        break;
    case '/api/stream/admin-access':
        // Signed server-to-server endpoint used by the stream admin to decide
        // whether a user manages this event. Like live voting it accepts no
        // browser requests and its response is never cached.
        header('Cache-Control: no-store');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            NFWX::i()->jsonError(405, 'Method not allowed');
        }

        if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== '') {
            NFWX::i()->jsonError(403, 'Origin not allowed');
        }

        $secret = isset(NFW::i()->cfg['sso']['chat_secret']) && is_string(NFW::i()->cfg['sso']['chat_secret'])
            ? NFW::i()->cfg['sso']['chat_secret']
            : '';
        if ($secret === '') {
            NFWX::i()->jsonError(503, 'SSO is not configured');
        }

        $signature = isset($_SERVER['HTTP_X_STREAM_SIGNATURE']) && is_string($_SERVER['HTTP_X_STREAM_SIGNATURE'])
            ? trim($_SERVER['HTTP_X_STREAM_SIGNATURE'])
            : '';
        if ($signature === '') {
            NFWX::i()->jsonError(403, 'Signature required');
        }

        $body = file_get_contents('php://input', false, null, 0, 8192);
        if (!is_string($body) || $body === '') {
            NFWX::i()->jsonError(400, 'Invalid request body');
        }

        $decoded = json_decode($body);
        if (!$decoded instanceof stdClass) {
            NFWX::i()->jsonError(400, 'Invalid request body');
        }
        $payload = (array) $decoded;

        if (!stream_admin_access_verify($body, $signature, $secret, time())) {
            NFWX::i()->jsonError(403, 'Invalid signature');
        }

        $action = isset($payload['action']) && is_string($payload['action']) ? $payload['action'] : '';
        if ($action !== 'access') {
            NFWX::i()->jsonError(400, 'Unknown action');
        }

        $alias = isset($payload['alias']) && is_string($payload['alias']) ? $payload['alias'] : '';
        if (preg_match('/\A[a-z0-9_-]{1,32}\z/', $alias) !== 1) {
            NFWX::i()->jsonError(400, 'Invalid alias');
        }

        $CEvents = new events();
        if (!$CEvents->loadByAlias($alias) || empty($CEvents->record['id'])) {
            NFWX::i()->jsonError(404, 'Event not found');
        }
        $eventID = (int) $CEvents->record['id'];

        $uid = isset($payload['uid']) && is_int($payload['uid']) ? $payload['uid'] : 0;
        if ($uid <= 0) {
            NFWX::i()->jsonError(401, 'Authorization required');
        }

        $CUser = new users($uid);
        $userRecord = isset($CUser->record) && is_array($CUser->record) ? $CUser->record : array();
        $unverifiedGroupId = isset(NFW::i()->cfg['users_group_id_unverified']) && is_numeric(NFW::i()->cfg['users_group_id_unverified'])
            ? (int) NFW::i()->cfg['users_group_id_unverified']
            : 0;
        if (empty($userRecord['id']) || !chat_sso_user_allowed($userRecord, $unverifiedGroupId)) {
            NFWX::i()->jsonError(401, 'Authorization required');
        }

        $CPermissions = new permissions();
        $permissions = $CPermissions->getPermissions($userRecord);
        $operator = stream_admin_access_allows(
            is_array($permissions) ? $permissions : array(),
            events::getManagers($eventID),
            $uid
        );

        NFWX::i()->jsonSuccess(array('ok' => true, 'operator' => $operator));
        break;
    case '/api/telegram/outbox':
        // Signed server-to-server endpoint consumed by the Telegram pull
        // worker. Like the stream endpoints it accepts no browser requests.
        header('Cache-Control: no-store');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            NFWX::i()->jsonError(405, 'Method not allowed');
        }

        if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== '') {
            NFWX::i()->jsonError(403, 'Origin not allowed');
        }

        // Defensive reads: a partial local override must fail closed.
        $secret = isset(NFW::i()->cfg['telegram']['worker_secret'])
            && is_string(NFW::i()->cfg['telegram']['worker_secret'])
            ? NFW::i()->cfg['telegram']['worker_secret']
            : '';
        if ($secret === '') {
            NFWX::i()->jsonError(503, 'Telegram outbox is not configured');
        }

        $signature = isset($_SERVER['HTTP_X_TELEGRAM_SIGNATURE']) && is_string($_SERVER['HTTP_X_TELEGRAM_SIGNATURE'])
            ? trim($_SERVER['HTTP_X_TELEGRAM_SIGNATURE'])
            : '';
        if ($signature === '') {
            NFWX::i()->jsonError(403, 'Signature required');
        }

        $body = file_get_contents('php://input', false, null, 0, 8192);
        if (!is_string($body) || $body === '') {
            NFWX::i()->jsonError(400, 'Invalid request body');
        }

        $decoded = json_decode($body);
        if (!$decoded instanceof stdClass) {
            NFWX::i()->jsonError(400, 'Invalid request body');
        }
        $payload = (array) $decoded;

        if (!telegram_outbox_verify($body, $signature, $secret, time())) {
            NFWX::i()->jsonError(403, 'Invalid signature');
        }

        $action = isset($payload['action']) && is_string($payload['action']) ? $payload['action'] : '';
        if ($action === 'pull') {
            $limit = isset($payload['limit']) && is_numeric($payload['limit']) ? (int) $payload['limit'] : 10;
            $CTelegram = new telegram();
            $CTelegram->sync();
            NFWX::i()->jsonSuccess(array('ok' => true, 'posts' => $CTelegram->claim($limit)));
        }

        if ($action === 'ack') {
            $id = isset($payload['id']) && is_numeric($payload['id']) ? (int) $payload['id'] : 0;
            if ($id <= 0) {
                NFWX::i()->jsonError(400, 'Invalid post id');
            }

            $CTelegram = new telegram();
            $CTelegram->ack(
                $id,
                !empty($payload['ok']),
                isset($payload['message_id']) && is_numeric($payload['message_id']) ? (int) $payload['message_id'] : 0,
                isset($payload['error_code']) && is_numeric($payload['error_code']) ? (int) $payload['error_code'] : 0,
                isset($payload['description']) && is_string($payload['description']) ? $payload['description'] : '',
                isset($payload['retry_after']) && is_numeric($payload['retry_after']) ? (int) $payload['retry_after'] : 0
            );
            NFWX::i()->jsonSuccess(array('ok' => true));
        }

        NFWX::i()->jsonError(400, 'Unknown action');
        break;
    default:
        apiError(400, NFW::i()->lang['Errors']['Bad_request']);
}

function newDomDocument(): DomDocument {
    $dom = new DomDocument;
    $dom->preserveWhiteSpace = false;
    $dom->formatOutput = true;
    $dom->encoding = 'UTF-8';
    return $dom;
}

function createElement(DomDocument $dom, $localName, $value = ""): DOMElement {
    try {
        $element = $dom->createElement($localName, $value);
    } catch (DOMException $e) {
        NFW::i()->stop($e->getMessage());
    }

    return $element;
}

function apiError(int $errorCode, $message) {
    http_response_code($errorCode);

    if (isset($_REQUEST['ResponseType']) && $_REQUEST['ResponseType'] == 'json') {
        header('Content-Type: application/json');
        NFW::i()->stop(json_encode(['message' => $message], JSON_PRETTY_PRINT));
    } else {
        header("Content-Type: text/xml");
        NFW::i()->stop('<?xml version="1.0"?>
<Document>
    <Message>' . $message . '</Message>
</Document>');
    }
}

/**
 * @param $dom DomDocument
 * @param $children array
 */
function apiSuccess(DomDocument $dom, array $children = array()) {
    $document = createElement($dom, 'Document');
    $document->appendChild(createElement($dom, 'Status', 'success'));

    foreach ($children as $child) {
        $document->appendChild($child);
    }

    $document->appendChild(createElement($dom, 'Username', NFW::i()->user['username']));
    $document->appendChild(createElement($dom, 'IsGuest', NFW::i()->user['is_guest'] ? '1' : '0'));

    $dom->appendChild($document);

    $r = $dom->saveXML();

    if (isset($_REQUEST['ResponseType']) && $_REQUEST['ResponseType'] == 'json') {
        header('Content-Type: application/json');
        NFW::i()->stop(json_encode(simplexml_load_string($r, 'SimpleXMLElement', LIBXML_NOCDATA), JSON_PRETTY_PRINT));
    } else {
        header("Content-Type: text/xml");
        NFW::i()->stop($r);
    }
}
