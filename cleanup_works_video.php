<?php
// Run hourly as the PHP-FPM user: php /opt/www/cleanup_works_video.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    return;
}
define('SRC_ROOT', __DIR__ . '/src');
define('VAR_ROOT', __DIR__ . '/var');
require_once SRC_ROOT . '/modules/works_video.php';
works_video::cleanup();
