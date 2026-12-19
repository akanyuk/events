<?php

require_once SRC_ROOT . '/helpers/users_admin_events.inc.php';

/**
 * Class users_ext
 * @desc Расширенное управления пользователями: регистрация, авторизация, смена пароля, редактирование профиля
 */
class users_ext extends users {
    function __construct($record_id = false) {
        $this->db_table = 'users';
        return parent::__construct($record_id);
    }

    public function loadAdditionalAttributes() {
        $this->loadServicettributes();
    }

    public function findActivation(string $key): ?array {
        if ($key === "") {
            $this->error($this->lang['Errors']['Wrong key'], __FILE__, __LINE__);
            return null;
        }

        if (!$result = NFW::i()->db->query_build(array('SELECT' => '*', 'FROM' => $this->db_table, 'WHERE' => 'activate_key=\'' . NFW::i()->db->escape($key) . '\''))) {
            $this->error('Unable to fetch activation.', __FILE__, __LINE__, NFW::i()->db->error());
            return null;
        }
        if (!NFW::i()->db->num_rows($result)) {
            $this->error($this->lang['Errors']['Wrong key'], __FILE__, __LINE__);
            return null;
        }

        return NFW::i()->db->fetch_assoc($result);
    }

    public function validateEmail(string $email): bool {
        $this->errors = active_record::validate(
            ['email' => $email],
            ['email' => ['type' => 'email', 'desc' => 'E-mail', 'required' => true]],
        );

        return !count($this->errors);
    }

    public function validatePasswords(string $password, $password2): bool {
        if (strlen($password) < 4) {
            $this->errors['password'] = $this->lang['Errors']['Password too short'];
            return false;
        }

        if ($password != $password2) {
            $this->errors['password'] = $this->lang['Errors']['Passwords mismatch'];
            $this->errors['password2'] = $this->lang['Errors']['Passwords mismatch'];
            return false;
        }

        return true;
    }

    public function validateProfile(object $req): bool {
        $r = [];
        foreach ($req as $k => $v) $r[$k] = $v;
        $record = $this->formatAttributes($r, $this->attributes, true);
        $record['id'] = 0;

        $this->errors = active_record::validate($record, $this->attributes);

        // Not required on registration
        unset($this->errors['password']);

        return !count($this->errors);
    }

    public function actionRestorePassword($email): bool {
        // Fetch user matching $email
        if (!$result = NFW::i()->db->query_build(array('SELECT' => '*', 'FROM' => $this->db_table, 'WHERE' => 'email=\'' . NFW::i()->db->escape($email) . '\''))) {
            $this->error('Unable to search user account', __FILE__, __LINE__, NFW::i()->db->error());
            return false;
        }
        if (!NFW::i()->db->num_rows($result)) {
            return true; // the e-mail address was not found, but for security reasons, the user will not find out about it
        }

        $account = NFW::i()->db->fetch_assoc($result);

        // Generate a new password activation key
        $activate_key = users::random_key(8, true);
        if (!NFW::i()->db->query_build(array('UPDATE' => 'users', 'SET' => 'activate_key=\'' . $activate_key . '\'', 'WHERE' => 'id=' . $account['id']))) {
            $this->error('Restore password system error', __FILE__, __LINE__, NFW::i()->db->error());
            return false;
        }

        // Send e-mail
        if ($this->is_valid_email($account['email'])) {
            email::sendFromTemplate($account['email'], 'restore_password', [
                'activation_url' => NFW::i()->absolute_path . '/users/activate_account?key=' . $activate_key,
            ]);
        }

        return true;
    }

    function actionActivateAccount(array $account, string $password): bool {
        $salt = self::random_key(12, true);
        $query = array(
            'UPDATE' => $this->db_table,
            'SET' => 'group_id=' . NFW::i()->cfg['users_group_id'] . ', password=\'' . self::hash($password, $salt) . '\', salt=\'' . $salt . '\', activate_key=NULL',
            'WHERE' => 'id=' . $account['id']
        );
        if (!NFW::i()->db->query_build($query)) {
            $this->error('Unable to activate user', __FILE__, __LINE__, NFW::i()->db->error());
            return false;
        }

        // Auto authenticate
        if ($user = $this->authentificate($account['username'], $password)) {
            $this->cookie_update($user);
        }

        return true;
    }

    function actionRegister(object $req): bool {
        // Cleaning old unverified registration attempts - delete older than 72 hours
        NFW::i()->db->query_build([
            'DELETE' => $this->db_table,
            'WHERE' => 'group_id=' . NFW::i()->cfg['users_group_id_unverified'] . ' AND registered < ' . (time() - 259200)
        ]);

        $r = [];
        foreach ($req as $k => $v) $r[$k] = $v;
        $this->formatAttributes($r, $this->attributes);

        $this->record['group_id'] = NFW::i()->cfg['users_group_id_unverified'];
        $this->record['password'] = $this->random_key(32);
        $this->record['is_blocked'] = 0;
        $this->save();

        // Create e-mail activation
        $activate_key = users::random_key(8, true);
        $query = array(
            'UPDATE' => 'users',
            'SET' => 'activate_key=\'' . $activate_key . '\'',
            'WHERE' => 'id=' . $this->record['id']
        );
        if (!NFW::i()->db->query_build($query)) {
            $this->error('Unable to update user', __FILE__, __LINE__, NFW::i()->db->error());
            return false;
        }

        email::sendFromTemplate($this->record['email'], 'register_activate', array(
            'username' => $this->record['username'],
            'activation_url' => NFW::i()->absolute_path . '/users/activate_account?key=' . $activate_key,
        ));

        return true;
    }

    function actionUpdateProfile(object $req): bool {
        if (!$this->load(NFW::i()->user['id'])) {
            return false;
        }

        $r = [];
        foreach ($req as $k => $v) $r[$k] = $v;
        $this->formatAttributes($r, $this->attributes);

        $this->save();
        return true;
    }

    function actionUpdatePassword(string $password): bool {
        if (!$this->load(NFW::i()->user['id'])) {
            return false;
        }

        if (!NFW::i()->db->query_build(array('UPDATE' => $this->db_table, 'SET' => 'password=\'' . users::hash($password, NFW::i()->user['salt']) . '\'', 'WHERE' => 'id=' . $this->record['id']))) {
            $this->error('Unable to update record\'s address', __FILE__, __LINE__, NFW::i()->db->error());
            return false;
        }

        // Auto authenticate on change password
        if ($user = $this->authentificate($this->record['username'], $password)) {
            $this->cookie_update($user);
        }

        return true;
    }

    function actionAdminAdmin() {
        $this->loadServicettributes();

        return $this->renderAction(array('records' => $this->prepareAdminListRecords($this->getRecords())));
    }

    /**
     * Add effective roles and admin flags to the users list records
     */
    protected function prepareAdminListRecords($records) {
        if (empty($records)) {
            return array();
        }

        $userIds = array();
        $groupIds = array();
        foreach ($records as $record) {
            $userIds[] = intval($record['id']);
            if (!empty($record['group_id'])) {
                $groupIds[] = intval($record['group_id']);
            }
        }
        $userIds = array_values(array_unique($userIds));
        $groupIds = array_values(array_unique($groupIds));

        $directRoles = $this->fetchAdminListRoles($userIds);
        $groupRoles = !empty($groupIds) ? $this->fetchAdminListRoles($groupIds) : array();

        $groupNames = array();
        if (!empty($groupIds)) {
            $query = array(
                'SELECT' => 'id, username',
                'FROM' => 'users',
                'WHERE' => 'is_group=1 AND id IN (' . implode(',', $groupIds) . ')',
            );
            if ($result = NFW::i()->db->query_build($query)) {
                while ($row = NFW::i()->db->fetch_assoc($result)) {
                    $groupNames[intval($row['id'])] = $row['username'];
                }
            }
        }

        $permissionRoles = array();
        if ($result = NFW::i()->db->query_build(array('SELECT' => 'DISTINCT role', 'FROM' => 'permissions'))) {
            while ($row = NFW::i()->db->fetch_assoc($result)) {
                $permissionRoles[$row['role']] = true;
            }
        }

        $managerIds = array();
        $managedEventsByUser = array();
        $query = array(
            'SELECT' => 'em.user_id, e.title, e.is_hidden',
            'FROM' => 'events_managers AS em',
            'JOINS' => array(array('INNER JOIN' => 'events AS e', 'ON' => 'e.id=em.event_id')),
            'ORDER BY' => 'e.date_from DESC, e.id DESC',
        );
        if ($result = NFW::i()->db->query_build($query)) {
            $rows = array();
            while ($row = NFW::i()->db->fetch_assoc($result)) {
                $rows[] = $row;
                $managerIds[intval($row['user_id'])] = true;
            }
            $managedEventsByUser = users_admin_managed_events_group($rows);
        }

        $unverifiedGroupId = intval(NFW::i()->cfg['users_group_id_unverified']);

        foreach ($records as &$record) {
            $userId = intval($record['id']);
            $groupId = intval($record['group_id']);

            $roles = array();
            $seenRoles = array();
            $direct = isset($directRoles[$userId]) ? $directRoles[$userId] : array();
            $inherited = $groupId && isset($groupRoles[$groupId]) ? $groupRoles[$groupId] : array();

            foreach ($direct as $role) {
                if (isset($seenRoles[$role])) continue;
                $seenRoles[$role] = true;
                $roles[] = array('role' => $role, 'inherited' => false, 'group_name' => '');
            }
            foreach ($inherited as $role) {
                if (isset($seenRoles[$role])) continue;
                $seenRoles[$role] = true;
                $groupName = isset($groupNames[$groupId]) ? $groupNames[$groupId] : ('#' . $groupId);
                $roles[] = array('role' => $role, 'inherited' => true, 'group_name' => $groupName);
            }

            $hasRolePermissions = false;
            foreach ($roles as $role) {
                if (isset($permissionRoles[$role['role']])) {
                    $hasRolePermissions = true;
                    break;
                }
            }

            $userManagedEvents = isset($managedEventsByUser[$userId]) ? $managedEventsByUser[$userId] : array();
            $managedEventsCount = isset($userManagedEvents['count']) ? intval($userManagedEvents['count']) : 0;

            $record['_roles'] = $roles;
            $record['_managed_events_count'] = $managedEventsCount;
            $record['_managed_events_tooltip'] = $managedEventsCount > 0 ? users_admin_managed_events_tooltip($userManagedEvents) : '';
            $record['_is_admin'] = !$record['is_blocked'] && empty($record['is_group']) && ($hasRolePermissions || isset($managerIds[$userId])) ? 1 : 0;
            $record['_is_unverified'] = $groupId == $unverifiedGroupId ? 1 : 0;
        }
        unset($record);

        return $records;
    }

    protected function fetchAdminListRoles($userIds) {
        $roles = array();
        if (empty($userIds)) {
            return $roles;
        }

        $query = array(
            'SELECT' => 'user_id, role',
            'FROM' => 'users_role',
            'WHERE' => 'user_id IN (' . implode(',', $userIds) . ')',
            'ORDER BY' => 'role',
        );
        if ($result = NFW::i()->db->query_build($query)) {
            while ($row = NFW::i()->db->fetch_assoc($result)) {
                $roles[intval($row['user_id'])][] = $row['role'];
            }
        }

        return $roles;
    }
}