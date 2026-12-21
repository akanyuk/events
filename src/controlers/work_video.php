<?php
header('Cache-Control: private, no-store');
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    NFW::i()->stop();
}
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
try {
    $key = $id ? works_video::playbackKey($id) : '';
} catch (RuntimeException $error) {
    http_response_code($error->getMessage() === 'missing' ? 404 : 503);
    NFW::i()->stop();
}
if (!$key) {
    http_response_code(404);
    NFW::i()->stop();
}
header('Content-Type: video/mp4');
header('X-Accel-Redirect: /_works_video/' . $key . '.mp4');
NFW::i()->stop();
