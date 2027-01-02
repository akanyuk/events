<?php
require_once SRC_ROOT . '/helpers/slides_sso.inc.php';
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$app = NFW::i();
$lang = $app->getLang('main');
$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'GET' && isset($_GET['client'])) {
    $eventID = filter_var($_GET['event_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $client = $_GET['client'];
    $state = $_GET['state'] ?? null;
    $challenge = $_GET['challenge'] ?? null;
    if (!$eventID || !slides_callback($client) || !is_string($state) || !preg_match('/\A[a-f0-9]{64}\z/', $state)
        || !is_string($challenge) || !preg_match('/\A[A-Za-z0-9_-]{43}\z/', $challenge)) {
        $app->stop(404);
    }
    $_SESSION['slides_request'] = compact('client', 'eventID', 'state', 'challenge') + ['expires' => time() + 600];
    header('Location: /slides_sso', true, 303);
    $app->stop();
}
$request = $_SESSION['slides_request'] ?? [];
if (($request['expires'] ?? 0) <= time() || !in_array($method, ['GET', 'POST'], true)) {
    $app->stop(404);
}
$eventID = $request['eventID'];
$callback = slides_callback($request['client']);
$uid = (int) $app->user['id'];
if ($method === 'POST') {
    if (empty($request['csrf']) || $request['uid'] !== $uid || !is_string($_POST['csrf'] ?? null)
        || !hash_equals($request['csrf'], $_POST['csrf'])) {
        $app->stop(404);
    }
    unset($_SESSION['slides_request']);
    if (isset($_POST['switch'])) {
        (new users())->cookie_logout();
        unset($request['csrf'], $request['uid']);
        $_SESSION['slides_request'] = $request;
        header('Location: /slides_sso', true, 303);
        $app->stop();
    }
}
if ($app->user['is_guest']) {
    if (isset($_GET['sceneid'])) {
        $_SESSION['sso_return_url'] = '/slides_sso';
        header('Location: /sceneid?action=performAuth', true, 303);
        $app->stop();
    }
    $content = $app->fetch(SRC_ROOT . '/templates/sso_page.tpl', [
        'returnUrl' => '/slides_sso', 'sceneIdUrl' => '/slides_sso?sceneid=1', 'isBlocked' => false,
    ]);
} else {
    $event = new events($eventID);
    $store = new SlidesGrants($app->db);
    try {
        $allowed = !empty($event->record['id']) && $store->allowed($uid, $eventID, (int) $app->cfg['users_group_id_unverified']);
    } catch (RuntimeException $e) {
        $app->jsonError(503, 'Slides unavailable');
    }
    if ($method === 'POST') {
        if (!$allowed || !isset($_POST['confirm'])) {
            $app->stop(404);
        }
        try {
            $code = $store->issue($uid, $eventID, $request['client'], $request['challenge'], time());
        } catch (RuntimeException $e) {
            $app->jsonError(503, 'Slides unavailable');
        }
        header('Location: ' . $callback . '&code=' . $code . '&state=' . $request['state'], true, 303);
        $app->stop();
    }
    $csrf = bin2hex(random_bytes(32));
    $_SESSION['slides_request']['csrf'] = $csrf;
    $_SESSION['slides_request']['uid'] = $uid;
    $content = $app->fetch(SRC_ROOT . '/templates/slides_confirm.tpl', [
        'username' => $app->user['username'], 'callback' => $callback, 'csrf' => $csrf,
        'eventTitle' => $allowed ? '#' . $eventID . ' ' . $event->record['title'] : '',
        'labels' => $lang,
    ]);
}
$app->assign('page', ['path' => 'slides_sso', 'title' => 'Eventslides2', 'content' => $content]);
$app->display('main.tpl');
