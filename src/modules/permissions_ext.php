<?php
/**
 * @desc Расширение модуля управления правами пользователей.
 */
class permissions_ext extends permissions {
    static $action_aliases = array(
        'update' => array(
            array('module' => 'permissions', 'action' => 'remove_manager'),
        ),
    );

    /**
     * Return existing events where user is explicitly listed as a manager
     */
    public function getManagedEvents($userId) {
        $userId = intval($userId);
        if (!$userId) {
            return array();
        }

        $query = array(
            'SELECT' => 'e.id, e.title, e.is_hidden, e.date_from, e.date_to',
            'FROM' => 'events_managers AS em',
            'JOINS' => array(
                array('INNER JOIN' => 'events AS e', 'ON' => 'e.id=em.event_id'),
            ),
            'WHERE' => 'em.user_id=' . $userId,
            'ORDER BY' => 'e.date_from DESC, e.id DESC',
        );
        if (!$result = NFW::i()->db->query_build($query)) {
            return array();
        }

        $events = array();
        while ($record = NFW::i()->db->fetch_assoc($result)) {
            $events[] = $record;
        }

        return $events;
    }

    public function actionAdminRemoveManager() {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            NFWX::i()->jsonError(405, 'Method not allowed');
        }

        $eventId = intval($_POST['event_id'] ?? 0);
        $userId = intval($_POST['user_id'] ?? 0);
        if (!$eventId || !$userId) {
            NFWX::i()->jsonError(400, 'Invalid request');
        }

        $query = array(
            'SELECT' => 'id',
            'FROM' => 'events',
            'WHERE' => 'id=' . $eventId,
        );
        if (!$result = NFW::i()->db->query_build($query)) {
            NFWX::i()->jsonError(500, 'Unable to fetch event');
        }
        if (!NFW::i()->db->fetch_assoc($result)) {
            NFWX::i()->jsonError(404, 'Event not found');
        }

        $query = array(
            'DELETE' => 'events_managers',
            'WHERE' => 'event_id=' . $eventId . ' AND user_id=' . $userId,
        );
        if (!NFW::i()->db->query_build($query)) {
            NFWX::i()->jsonError(500, 'Unable to remove event manager');
        }

        NFWX::i()->jsonSuccess(array('result' => 'success'));
    }
}
