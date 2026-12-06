<?php

require_once SRC_ROOT . '/helpers/chat_sso.inc.php';

$ssoOrigins = isset(NFW::i()->cfg['sso']['chat_origins']) && is_array(NFW::i()->cfg['sso']['chat_origins'])
    ? NFW::i()->cfg['sso']['chat_origins']
    : array();

$returnTo = isset($_GET['return_to']) && is_string($_GET['return_to']) ? $_GET['return_to'] : '';
$returnUrl = chat_sso_return_url($returnTo, $ssoOrigins);

// Already authenticated users may go straight back to the chat
if (!NFW::i()->user['is_guest'] && chat_sso_user_allowed(NFW::i()->user, (int) NFW::i()->cfg['users_group_id_unverified'])) {
    header('Location: ' . $returnUrl, true, 302);
    exit;
}

// Remember where to return and start the SceneID login
if (isset($_GET['action']) && $_GET['action'] === 'sceneid') {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['sso_return_url'] = $returnUrl;
    header('Location: ' . NFW::i()->base_path . 'sceneid?action=performAuth', true, 302);
    exit;
}

$content = NFW::i()->fetch(SRC_ROOT . '/templates/sso_page.tpl', array(
    'returnUrl' => $returnUrl,
    'isBlocked' => !NFW::i()->user['is_guest'],
));

NFW::i()->assign('page', array(
    'path' => 'sso',
    'title' => NFW::i()->lang['Authorization'],
    'content' => $content,
));
NFW::i()->display('main.tpl');
