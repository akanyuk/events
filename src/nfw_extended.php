<?php
const NFW_CLASSNAME = 'NFWX';

require_once SRC_ROOT . '/helpers/auth_cookie_migration.inc.php';

class NFWX extends NFW {
    private static NFWX $_ext_instance;
    private static bool $csrfChecked = false;
    private static bool $authCookieMigrated = false;

    // Come from `settings` DB table
    var $project_settings = array();

    var $actual_date = false;

    var array $main_og = array();             // Open Graph meta tags
    var string $mainHeaderTittle = "";
    var string $mainHeaderTittleXl = "";
    var string $mainContainerAdditionalClasses = "";
    var string $mainLayoutRightContent = "";   // The content of the right block of the page. If not specified, the right block is not displayed
    var string $mainBottomScript = "";

    function __construct($init_cfg = null) {
        // Глобально кодировка для mb-операций
        mb_internal_encoding('UTF-8');

        // Define kinds for use in logs::write
        require_once(SRC_ROOT . '/configs/logs_kinds_defines.php');

        if (is_array($init_cfg)) {
            require_once SRC_ROOT . '/helpers/request_origin.inc.php';
            $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $init_cfg['site_url'] = request_origin(
                isset($init_cfg['site_url']) ? $init_cfg['site_url'] : '',
                $scheme,
                isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '',
                isset($init_cfg['main_domain']) ? $init_cfg['main_domain'] : ''
            );
        }

        parent::__construct($init_cfg);
        self::$_ext_instance = $this;

        // Subdomain aliases: requests to `<alias_group>.<main_domain>` redirect to the main domain
        $this->subdomainAliasRedirect();

        // Same-origin checks for state-changing requests
        $this->enforceCsrfRequest();

        // Preload all available settings
        $CSettings = new settings();
        foreach ($CSettings->getConfigs() as $key => $config) {
            $this->$key = $config;
        }
        $this->project_settings = reset($this->project_settings);

        if ($this->user['is_blocked']) {
            NFW::i()->stop($this->lang['Errors']['Account_disabled'] . ' <a href=?action=logout>' . $this->lang['Logout'] . '</a>', 'error-page');
        }

        // Actual date (i.e. for debugging)
        $this->actual_date = time();
        if (isset($this->cfg['dbg']['userId']) && $this->user['id'] == $this->cfg['dbg']['userId'] && isset($this->cfg['dbg']['actualDate']) && $result = strtotime($this->cfg['dbg']['actualDate'])) {
            $this->actual_date = $result;
        }
    }

    /**
     * Rejects cross-origin state-changing requests.
     *
     * Requests from non-browser clients without Origin/Referer/Sec-Fetch-Site
     * headers are still accepted, as are signed machine-to-machine API paths.
     */
    private function enforceCsrfRequest(): void {
        if (self::$csrfChecked) {
            return;
        }
        self::$csrfChecked = true;

        $path = isset($_SERVER['REQUEST_URI']) ? parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) : '';
        if (is_string($path) && strpos($path, '/api/') === 0) {
            return;
        }

        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
        $action = isset($_GET['action']) && is_string($_GET['action']) ? $_GET['action'] : '';

        $getMutating = array(
            'delete', 'make_release', 'remove_release', 'add_vote', 'update_status',
            'set_pos', 'set_dates', 'update_state', 'sort', 'make_tmb', 'remove',
            'update_comment', 'activity_message', 'upload_work', 'add_comment',
            'deleteComment', 'requestVotekey', 'liveVote', 'vote', 'setCurrent', 'clearCurrent',
            'open_voting',
        );
        $isStateChanging = !in_array($method, array('GET', 'HEAD', 'OPTIONS'), true)
            || ($method === 'GET' && $action !== '' && in_array($action, $getMutating, true));
        if (!$isStateChanging) {
            return;
        }

        $allowedHosts = $this->csrfAllowedHosts();
        $fetchSite = isset($_SERVER['HTTP_SEC_FETCH_SITE']) ? $_SERVER['HTTP_SEC_FETCH_SITE'] : '';
        if ($fetchSite !== '' && !in_array($fetchSite, array('same-origin', 'none'), true)) {
            $this->csrfReject();
        }

        $origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';
        if ($origin !== '' && !$this->csrfHostAllowed(parse_url($origin, PHP_URL_HOST), $allowedHosts)) {
            $this->csrfReject();
        }

        $referer = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '';
        if ($referer !== '' && !$this->csrfHostAllowed(parse_url($referer, PHP_URL_HOST), $allowedHosts)) {
            $this->csrfReject();
        }
    }

    private function csrfAllowedHosts(): array {
        $hosts = array('localhost', '127.0.0.1', '::1');
        foreach (array('site_url', 'main_domain') as $key) {
            $value = isset($this->cfg[$key]) ? $this->cfg[$key] : '';
            if (!is_string($value) || $value === '') {
                continue;
            }
            $host = strpos($value, '://') !== false ? parse_url($value, PHP_URL_HOST) : $value;
            if (is_string($host) && $host !== '') {
                $hosts[] = strtolower($host);
            }
        }
        return array_values(array_unique($hosts));
    }

    private function csrfHostAllowed($host, array $allowed): bool {
        return is_string($host) && $host !== '' && in_array(strtolower($host), $allowed, true);
    }

    private function csrfReject(): void {
        $this->jsonError(403, 'Cross-origin request blocked');
    }

    /**
     * @return self instance
     */
    public static function i(): NFWX {
        return self::$_ext_instance;
    }

    /**
     * Requests to `<alias_group>.<main_domain>` (any path) redirect to the main domain:
     * to the freshest event of the alias group, or to the main page if there is no such group.
     */
    private function subdomainAliasRedirect() {
        if (empty($this->cfg['main_domain'])) {
            return;
        }

        require_once SRC_ROOT . '/helpers/subdomain_alias.inc.php';

        $label = subdomain_alias_label($_SERVER['HTTP_HOST'] ?? '', $this->cfg['main_domain']);
        if ($label === null) {
            return;
        }

        $alias = '';
        if ($result = $this->db->query_build(array(
            'SELECT' => 'alias',
            'FROM' => 'events',
            'WHERE' => 'alias_group="' . $this->db->escape($label) . '" AND is_hidden=0',
            'ORDER BY' => 'date_from DESC',
            'LIMIT' => 1,
        ))) {
            if ($record = $this->db->fetch_assoc($result)) {
                $alias = $record['alias'];
            }
        }

        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] && $_SERVER['HTTPS'] != 'off') ? 'https' : 'http';
        header('Location: ' . subdomain_alias_redirect_url($scheme, $this->cfg['main_domain'], $alias), true, 302);
        exit;
    }

    function checkPermissions($module = 1, $action = '', $additional = false): bool {
        if ($module === 'works' && $action === 'video') {
            return $this->checkPermissions('works', 'update', $additional);
        }
        if (parent::checkPermissions($module, $action, $additional)) {
            return true;
        }

        // Search
        if ($module == 'works' && $action == 'search') {
            return true;
        }

        // Voting actions
        if ($module == 'vote' && in_array($action, array('request_votekey', 'add_vote'))) {
            return true;
        }

        // Adding works comments - all registered
        if ($module == 'works_comments' && $action == 'add_comment') {
            // Guests never add comments. The module checks the work and the phase.
            return !NFW::i()->user['is_guest'];
        }

        // --- special permissions for works authors and event's managers ---

        $managed_events = events::getManaged();

        // Any operations with works files for authors and managers
        if ($module == 'works' && in_array($action, array('media_get', 'media_upload'))) {
            if ($additional == 0) {
                return true; // Session upload
            }

            $CWorks = new works($additional);
            if (!$CWorks->record['id']) {
                return false;
            }

            return $CWorks->record['posted_by'] == NFW::i()->user['id'] || in_array($CWorks->record['event_id'], $managed_events);
        }

        // --- special permissions for event's managers only ---

        // The rights are checked later by means of the module
        $bypass_module = array(
            'competitions' => array('set_pos', 'set_dates'),
            'works' => array('get_pos', 'set_pos'),
        );
        if (isset($bypass_module[$module]) && in_array($action, $bypass_module[$module])) {
            return true;
        }

        // Access rights to the control panel for all managers
        $allow_cp = array(
            'admin' => array(''),
            'profile' => array('admin'),
            'events' => array('admin'),
        );
        if (!empty($managed_events) && isset($allow_cp[$module]) && in_array($action, $allow_cp[$module])) {
            return true;
        }

        // Custom calls of checkPermissions
        if ($module == 'check_manage_event' && in_array($action, $managed_events)) {
            return true;
        }

        if ($module == 'events' && $action == 'update') {
            return isset($_GET['record_id']) && in_array($_GET['record_id'], $managed_events);
        }

        if (($module == 'events' || $module == 'events_preview' || $module == 'events_preview_large') && ($action == 'media_upload' || $action == 'media_modify')) {
            return in_array($additional, $managed_events);
        }

        if ($module == 'competitions_groups' && ($action == 'admin' || $action == 'update')) {
            return isset($_GET['event_id']) && in_array($_GET['event_id'], $managed_events);
        }

        if ($module == 'competitions' && ($action == 'admin' || $action == 'insert')) {
            return isset($_GET['event_id']) && in_array($_GET['event_id'], $managed_events);
        }

        if ($module == 'competitions' && ($action == 'update' || $action == 'delete')) {
            if (!isset($_GET['record_id'])) return false;

            $Competition = new competitions($_GET['record_id']);
            return in_array($Competition->record['event_id'], $managed_events);
        }

        if ($module == 'works' && in_array($action, array('admin', 'insert'))) {
            return isset($_GET['event_id']) && in_array($_GET['event_id'], $managed_events);
        }

        if ($module == 'works' && $action === 'competition_preview') {
            if (!isset($_GET['competition_id'])) {
                return false;
            }
            $Competition = new competitions($_GET['competition_id']);
            return !empty($Competition->record['id']) && in_array($Competition->record['event_id'], $managed_events);
        }

        if ($module == 'works' && in_array($action, ['update', 'delete', 'preview', 'update_work', 'update_status', 'update_links', 'my_status'])) {
            if (!isset($_GET['record_id'])) {
                return false;
            }

            $CWorks = new works($_GET['record_id']);
            return in_array($CWorks->record['event_id'], $managed_events);
        }

        if ($module == 'works' && in_array($action, array('media_get', 'media_upload', 'media_modify')) && $additional) {
            $CWorks = new works($additional);
            if (!$CWorks->record['id']) {
                return false;
            }

            return in_array($CWorks->record['event_id'], $managed_events);
        }

        if ($module == 'works_media' && in_array($action, ['update_properties', 'file_id_diz', 'make_release', 'remove_release', 'download_files'])) {
            if (!isset($_GET['record_id'])) {
                return false;
            }

            $CWorks = new works($_GET['record_id']);
            return in_array($CWorks->record['event_id'], $managed_events);
        }

        if ($module == 'works_media' && in_array($action, ['rename_file', 'preview_zx', 'convert_zx'])) {
            $CMedia = new media($_POST['file_id']);
            if ($CMedia->record['owner_class'] != "works") {
                return false;
            }

            $CWorks = new works($CMedia->record['owner_id']);
            return in_array($CWorks->record['event_id'], $managed_events);
        }

        if ($module == 'works_activity' && ($action == 'list' || $action == 'message')) {
            if (!isset($_GET['work_id'])) {
                return false;
            }

            $CWorks = new works($_GET['work_id']);
            return in_array($CWorks->record['event_id'], $managed_events);
        }

        if ($module == 'works_comments' && $action == 'delete') {
            if (is_array($additional) && isset($additional['work_id'])) {
                $CWorks = new works($additional['work_id']);
                return in_array($CWorks->record['event_id'], $managed_events);
            } elseif (isset($_POST['record_id'])) {
                $CWorksComments = new works_comments($_POST['record_id']);
                return in_array($CWorksComments->record['event_id'], $managed_events);
            } else {
                return false;
            }
        }

        if ($module == 'vote' && in_array($action, array('admin', 'votekeys', 'votes', 'results'))) {
            return isset($_GET['event_id']) && in_array($_GET['event_id'], $managed_events);
        }

        if ($module == 'live_voting' && in_array($action, array('admin', 'read_state', 'update_state'))) {
            return isset($_GET['event_id']) && in_array($_GET['event_id'], $managed_events);
        }

        if ($module == 'live_voting' && $action == 'open_voting') {
            if (!isset($_POST['competition_id'])) {
                return false;
            }

            $Competition = new competitions($_POST['competition_id']);
            return in_array($Competition->record['event_id'], $managed_events);
        }

        if ($module == 'timeline' && in_array($action, array('admin', 'update'))) {
            return isset($_GET['event_id']) && in_array($_GET['event_id'], $managed_events);
        }

        return false;
    }

    /**
     * Drops the legacy host-scoped auth cookie.
     *
     * Older releases set the cookie with `domain = '.' . HTTP_HOST`. After the
     * switch to host-only cookies browsers keep both values under the same
     * name, and PHP reads the first (stale) one, so logout and account
     * switching look broken. Use the newest value for this request and expire
     * the legacy cookie for the host it was created for.
     */
    private function migrateLegacyAuthCookie(): void {
        if (self::$authCookieMigrated) {
            return;
        }
        self::$authCookieMigrated = true;

        $domain = isset($this->cfg['cookie']['domain']) ? (string) $this->cfg['cookie']['domain'] : '';
        $name = isset($this->cfg['cookie']['name']) ? (string) $this->cfg['cookie']['name'] : '';
        $raw = isset($_SERVER['HTTP_COOKIE']) ? (string) $_SERVER['HTTP_COOKIE'] : '';
        if ($domain !== '' || $name === '' || !auth_cookie_migration_pending($raw, $name)) {
            return;
        }

        // The host-only cookie is the last one in the header (RFC 6265, 5.4).
        $_COOKIE[$name] = auth_cookie_effective_value($raw, $name);

        $host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
        $host = preg_replace('/:\d+$/', '', $host);
        if ($host === '' || strpos($host, '.') === false || filter_var($host, FILTER_VALIDATE_IP)) {
            return;
        }

        setcookie($name, '', [
            'expires' => time() - 3600,
            'path' => isset($this->cfg['cookie']['path']) ? (string) $this->cfg['cookie']['path'] : '/',
            'domain' => $host,
            'secure' => !empty($this->cfg['cookie']['secure']),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    // Authenticate user if possible
    function login($action = '', $login_options = array()) {
        $this->migrateLegacyAuthCookie();

        if (!isset($_GET['action']) || $_GET['action'] != 'login') {
            parent::login($action, $login_options);
            return;
        }

        // Authentication via Bootstrap v5 UI
        $this->user = $this->default_user;
        $this->user['language'] = $this->current_language;

        $classname = isset(NFW::i()->cfg['auth_class']) && NFW::i()->cfg['auth_class'] ? NFW::i()->cfg['auth_class'] : 'users';
        $CUsers = new $classname ();

        $req = json_decode(file_get_contents('php://input'));
        if (!$account = $CUsers->authentificate($req->username, $req->password)) {
            $langCookie = NFW::i()->cfg['cookie']['name'] . '_lang';
            if (isset($_COOKIE[$langCookie]) && in_array($_COOKIE[$langCookie], array('Russian', 'English')) && $_COOKIE[$langCookie] != $this->user['language']) {
                $this->user['language'] = $_COOKIE[$langCookie];
                // Reload lang file
                $this->current_language = $this->user['language'];
                $this->lang = $this->getLang('nfw_main');
            }

            $this->jsonError(400, $this->lang['Errors']['Wrong_auth']);
        }

        $this->user = $account;
        $this->user['is_guest'] = false;

        $CUsers->cookie_update($this->user);
        logs::write(logs::KIND_LOGIN);

        $this->jsonSuccess();
    }

    function paginate($num_pages, $cur_page, $link_to, $separator = ", "): string {
        $pages = array();
        $link_to_all = false;

        $first_letter = (strstr($link_to, '?')) ? '&' : '?';

        if ($cur_page == -1) {
            $cur_page = 1;
            $link_to_all = true;
        }

        if ($num_pages <= 1)
            $pages = array('<li class="page-item active"><a class="page-link">1</a></li>');
        else {
            if ($cur_page > 3) {
                $pages[] = '<li class="page-item"><a class="page-link" href="' . $link_to . $first_letter . 'p=1">1</a></li>';

                if ($cur_page != 4)
                    $pages[] = '<li class="page-item disabled"><a class="page-link">...</a></li>';
            }

            // Don't ask me how the following works. It just does, OK? :-)
            for ($current = $cur_page - 2, $stop = $cur_page + 3; $current < $stop; ++$current) {
                if ($current < 1 || $current > $num_pages)
                    continue;
                else if ($current != $cur_page || $link_to_all)
                    $pages[] = '<li class="page-item"><a class="page-link" href="' . $link_to . $first_letter . 'p=' . $current . '">' . $current . '</a></li>';
                else
                    $pages[] = '<li class="page-item active"><a class="page-link">' . $current . '</a></li>';
            }

            if ($cur_page <= ($num_pages - 3)) {
                if ($cur_page != ($num_pages - 3))
                    $pages[] = '<li class="page-item disabled"><a class="page-link">...</a></li>';

                $pages[] = '<li><a class="page-link" href="' . $link_to . $first_letter . 'p=' . $num_pages . '">' . $num_pages . '</a></li>';
            }
        }

        return '<nav><ul class="pagination">' . implode($separator, $pages) . '</ul></nav>';
    }

    function safeFilename($filename) {
        $filename = str_replace(
            array(' ', 'а', 'б', 'в', 'г', 'д', 'е', 'ё', 'ж', 'з', 'и', 'й', 'к', 'л', 'м', 'н', 'о', 'п', 'р', 'с', 'т', 'у', 'ф', 'х', 'ц', 'ч', 'ш', 'щ', 'ъ', 'ы', 'ь', 'э', 'ю', 'я'),
            array('_', 'a', 'b', 'v', 'g', 'd', 'e', 'e', 'zh', 'z', 'i', 'j', 'k', 'l', 'm', 'n', 'o', 'p', 'r', 's', 't', 'u', 'f', 'h', 'c', 'ch', 'sh', 'sch', '', 'y', '', 'e', 'yu', 'ya'),
            mb_convert_case($filename, MB_CASE_LOWER, 'UTF-8'));

        return preg_replace('/[^a-zA-Z0-9.]+/', '_', $filename);
    }

    function formatTimeDelta($time): string {
        NFW::i()->registerFunction('word_suffix');
        $lang_main = NFW::i()->getLang('main');

        $left = $time - $this->actual_date;
        if (intval($left / 86400)) {
            return intval($left / 86400) . ' ' . word_suffix(intval($left / 86400), $lang_main['days suffix']);
        } elseif (intval($left / 3600)) {
            return intval($left / 3600) . ' ' . word_suffix(intval($left / 3600), $lang_main['hours suffix']);
        } else {
            return intval($left / 60) . ' ' . word_suffix(intval($left / 60), $lang_main['minutes suffix']);
        }
    }

    function jsonError(int $errorCode, $req = array(), $generalMsg = "") {
        if (is_array($req)) {
            $response = [
                'errors' => $req,
            ];
            if ($generalMsg != "") {
                $response['errors']['general'] = $generalMsg;
            }
        } else {
            $response = [
                'errors' => [
                    'general' => $req,
                ],
            ];
        }

        http_response_code($errorCode);
        header('Content-Type: application/json');
        NFW::i()->stop(json_encode($response));
    }

    function jsonSuccess($message = array()) {
        header('Content-Type: application/json');
        NFW::i()->stop(json_encode($message));
    }

    function hook($hook_name, $alias = "", $hook_additional = array()) {
        if (function_exists($hook_name)) {
            return $hook_name($hook_additional);
        }

        if (!file_exists(SRC_ROOT . '/hooks/' . $alias . '/' . $hook_name . '.php')) {
            return "";
        }

        include(SRC_ROOT . '/hooks/' . $alias . '/' . $hook_name . '.php');
        if (function_exists($hook_name)) {
            return $hook_name($hook_additional);
        }

        return "";
    }
}
