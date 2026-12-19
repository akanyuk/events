<?php
return array(
    'site_url' => 'https://events.retroscene.org',

    'zxgfx' => array(
        'output_type' => 'png',
        'output_scale' => 2,
        'palette' => 'pulsar',
        'border' => 'small',
    ),

    # Classes wrapping map
    'module_map' => array(
        'users_ext' => 'users',
        'permissions_ext' => 'permissions',
    ),

    'users_group_id_unverified' => 4,
    'users_group_id' => 3,

    // Language stuffs
    'default_language' => 'English',
    'available_languages' => array('Russian', 'English'),
    'set_language_by_cookie' => true,        # Разрешить смену языка через значение COOKIE
    'set_language_by_get' => true,           # Разрешить смену языка через GET-запрос
    'set_language_by_geoip' => true,         # Разрешить поиск подходящего языка через GeoIP
    'update_profile_language' => true,       # Обновлять язык в профиле пользователя одновременно с GET-запросом

    'db' => array(
        'type' => 'mysql',
        'host' => 'localhost',
        'name' => '',
        'username' => '',
        'password' => '',
        'prefix' => '',
        'p_connect' => false,
    ),

    'cookie' => array(
        'name' => 'e1703',
        'domain' => '',
        'path' => '/',
        'secure' => true,
        'expire' => 1209600    // The cookie expires after 14 days
    ),

    'write_logs' => true,
    'use_browscap' => true,

    'media' => array(
        'availableIcons' => [
            'ay',
            'mg2',
            'mgs',
            'mp3',
            'ogg',
            'pt2',
            'pt3',
            'scl',
            'scr',
            'sna',
            'tap',
            'trd',
            'tzx',
        ],
        'MAX_FILE_SIZE' => 67108864,    // MAX_FILE_SIZE # 64Mb
        'MAX_SESSION_SIZE' => 67108864, // MAX_SESSION_SIZE # 64Mb
        'fs_encoding' => 'utf8',        // Filesystem encoding
        'tmb_max_height' => 10240,      // increase max height special for ascii/ansi images

        'defaults' => array(
            'safe_filenames' => true,
            'force_rename' => true,
            'images_only' => false,
            'tmb_width' => 100,
            'tmb_height' => 100,
            'image_max_x' => 2048,
            'image_max_y' => 2048,
        ),
    ),

    'admin' => array(
        'title' => 'Events Control Panel',
    ),

    // Main domain. Requests to alias subdomains in its zone (`dihalt.retroscene.org` for
    // `events.retroscene.org`) redirect to the main domain (the freshest event of the alias
    // group, or the main page). Empty - feature disabled
    'main_domain' => '',

    'SceneID3' => array(
        "clientID" => "",
        "clientSecret" => "",
        "redirectURI" => "",
    ),

    // SSO handoff to the stream chat: tokens are signed with `chat_secret`
    // and only accepted from `chat_origins`
    'sso' => array(
        'chat_secret' => '',
        'chat_origins' => array('https://stream.retroscene.org'),
        'jwt_ttl' => 300,
    ),

    // Browser clients of the public API. CORS is enabled only for the 53c
    // endpoints (`/api/competitions/get53c`, `/api/competitions/upload53c`).
    // Exact origins; a local override in config.local.php replaces this block.
    'api' => array(
        'cors_origins' => array('https://53c.retroscene.org'),
    ),
);
