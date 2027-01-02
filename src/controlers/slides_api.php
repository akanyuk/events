<?php
require_once SRC_ROOT . '/helpers/slides_sso.inc.php';
header('Cache-Control: no-store');
$app = NFW::i();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $app->jsonError(405, 'POST required');
}
if (!empty($_SERVER['HTTP_ORIGIN'])) {
    $app->jsonError(403, 'Server requests only');
}
$body = file_get_contents('php://input', false, null, 0, 8193);
$req = json_decode($body, true);
if (strlen($body) > 8192 || !is_array($req) || !is_int($req['event_id'] ?? null) || $req['event_id'] < 1) {
    $app->jsonError(400, 'Invalid slides request');
}
$eventID = $req['event_id'];
$action = $req['action'] ?? '';
$store = new SlidesGrants($app->db);
try {
    if ($action === 'exchange') {
        if (!slides_callback($req['client'] ?? null) || !is_string($req['code'] ?? null) || !is_string($req['verifier'] ?? null)) {
            $app->jsonError(400, 'Invalid authorization request');
        }
        $grant = $store->exchange($req['code'], $eventID, $req['client'], $req['verifier'], time());
        if (!$grant) {
            $app->jsonError(401, 'Invalid or expired code');
        }
        $token = $grant['token'];
    } else {
        $token = $req['token'] ?? null;
        if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            $app->jsonError(401, 'Authorization required');
        }
    }
    if ($action === 'revoke') {
        $store->revoke($token);
        $app->jsonSuccess(['ok' => true]);
    }
    $uid = $store->find($token, $eventID, time());
    if (!$uid || !$store->allowed($uid, $eventID, (int) $app->cfg['users_group_id_unverified'])) {
        if ($uid) {
            $store->revoke($token);
        }
        $app->jsonError(403, 'Access denied');
    }
    if ($action === 'exchange') {
        $app->jsonSuccess($grant);
    }
} catch (RuntimeException $e) {
    $app->jsonError(503, 'Slides unavailable');
}
if ($action === 'export') {
    define('SLIDES_EXPORT_EVENT_ID', $eventID);
    require SRC_ROOT . '/controlers/export2tmk.txt.php';
}
if ($action === 'media') {
    $workID = $req['work_id'] ?? null;
    if (!is_int($workID) || $workID < 1 || !is_string($req['url'] ?? null)) {
        $app->jsonError(400, 'Invalid media request');
    }
    $rows = (new works())->getRecords([
        'filter' => ['event_id' => $eventID, 'work_id' => [$workID], 'voting_only' => true],
        'load_attachments' => true, 'load_attachments_icons' => false, 'skip_pagination' => true,
    ]);
    $file = slides_media($rows[0] ?? [], $eventID, $workID, $req['url']);
    if (!$file || !is_file($file['fullpath']) || !is_readable($file['fullpath'])) {
        $app->jsonError(404, 'Media not found');
    }
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . filesize($file['fullpath']));
    readfile($file['fullpath']);
    $app->stop();
}
$app->jsonError(400, 'Unknown action');
