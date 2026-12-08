<?php

$managedEvents = events::getManaged();
if (empty($managedEvents)) {
    echo '<h2>Welcome</h2>';
    return;
}

// local actions

if (isset($_GET['action']) && $_GET['action'] == 'mark_work_read') {
    $req = json_decode(file_get_contents('php://input'));
    if (!works_activity::markRead($req->workID)) {
        NFWX::i()->jsonError(400, 'Mark work read failed');
    }
    NFWX::i()->jsonSuccess(['unread' => works_activity::adminUnread()]);
}

if (isset($_GET['action']) && $_GET['action'] == 'clear_work_marked') {
    $req = json_decode(file_get_contents('php://input'));
    if (!NFW::i()->db->query_build(array('DELETE' => 'works_managers_notes', 'WHERE' => 'work_id=' . $req->workID . ' AND user_id=' . NFW::i()->user['id']))) {
        NFWX::i()->jsonError(400, 'Clear work marked failed');
    }

    NFWX::i()->jsonSuccess();
}

if (isset($_GET['action']) && $_GET['action'] == 'mark_event_read') {
    $req = json_decode(file_get_contents('php://input'));
    $eventID = isset($req->eventID) ? intval($req->eventID) : 0;
    if (!$eventID || !in_array($eventID, array_map('intval', events::getManaged()), true)) {
        NFWX::i()->jsonError(400, 'Invalid event');
    }
    if (!works_activity::markEventRead($eventID)) {
        NFWX::i()->jsonError(400, 'Mark event read failed');
    }

    NFWX::i()->jsonSuccess(['unread' => works_activity::adminUnread()]);
}

// New activity, marked prods

$CWorks = new works();

$unread = works_activity::unreadExplained();
$unreadID = array_keys($unread);

$unreadProds = array();
if (!empty($unreadID)) {
    $query = array(
        'SELECT' => 'e.id AS event_id, e.date_from, e.date_to, e.title AS event_title, c.title AS competition_title, w.id, w.status, w.title, w.author, w.posted, w.posted_username',
        'FROM' => 'works AS w',
        'JOINS' => array(
            array('INNER JOIN' => 'competitions AS c', 'ON' => 'c.id=w.competition_id'),
            array('INNER JOIN' => 'events AS e', 'ON' => 'e.id=c.event_id'),
        ),
        'WHERE' => 'e.id IN(' . implode(',', $managedEvents) . ') AND w.id IN(' . implode(',', $unreadID) . ')',
        'ORDER BY' => 'w.posted DESC',
    );
    if (!$result = NFW::i()->db->query_build($query)) {
        echo '<div class="alert alert-danger">Unable to fetch unread prods</div>';
        return false;
    }
    while ($r = NFW::i()->db->fetch_assoc($result)) {
        $r['status_info'] = $CWorks->attributes['status']['options'][$r['status']];
        $unreadProds[] = $r;
    }
}

$markedProds = array();
$query = array(
    'SELECT' => 'e.id AS event_id, e.date_from, e.date_to, e.title AS event_title, c.title AS competition_title, w.id, w.status, w.title, w.author, w.posted, w.posted_username, wmi.comment AS managers_notes_comment',
    'FROM' => 'works AS w',
    'JOINS' => array(
        array('INNER JOIN' => 'competitions AS c', 'ON' => 'c.id=w.competition_id'),
        array('INNER JOIN' => 'events AS e', 'ON' => 'e.id=c.event_id'),
        array('INNER JOIN' => 'works_managers_notes AS wmi', 'ON' => 'wmi.work_id=w.id AND wmi.user_id=' . NFW::i()->user['id'])
    ),
    'WHERE' => 'e.id IN(' . implode(',', $managedEvents) . ')',
    'ORDER BY' => 'w.posted DESC',
);
if (!$result = NFW::i()->db->query_build($query)) {
    echo '<div class="alert alert-danger">Unable to fetch marked prods</div>';
    return false;
}
while ($r = NFW::i()->db->fetch_assoc($result)) {
    $r['status_info'] = $CWorks->attributes['status']['options'][$r['status']];
    $markedProds[] = $r;
}

$uncheckedProds = array();
$query = array(
    'SELECT' => 'e.id AS event_id, e.date_from, e.date_to, e.title AS event_title, c.title AS competition_title, w.id, w.status, w.title, w.author, w.posted, w.posted_username',
    'FROM' => 'works AS w',
    'JOINS' => array(
        array('INNER JOIN' => 'competitions AS c', 'ON' => 'c.id=w.competition_id'),
        array('INNER JOIN' => 'events AS e', 'ON' => 'e.id=c.event_id'),
    ),
    'WHERE' => 'e.id IN(' . implode(',', $managedEvents) . ') AND w.status=' . WORKS_STATUS_UNCHECKED,
    'ORDER BY' => 'w.posted DESC',
);
if (!$result = NFW::i()->db->query_build($query)) {
    echo '<div class="alert alert-danger">Unable to fetch marked prods</div>';
    return false;
}
while ($r = NFW::i()->db->fetch_assoc($result)) {
    $r['status_info'] = $CWorks->attributes['status']['options'][$r['status']];
    $uncheckedProds[] = $r;
}

$eventOptions = array();
foreach (array_merge($unreadProds, $markedProds, $uncheckedProds) as $record) {
    $eventID = intval($record['event_id']);
    if (!isset($eventOptions[$eventID])) {
        $eventOptions[$eventID] = array(
            'id' => $eventID,
            'title' => $record['event_title'],
            'date_from' => intval($record['date_from']),
            'date_to' => intval($record['date_to']),
        );
    }
}
usort($eventOptions, function ($a, $b) {
    if ($a['date_from'] == $b['date_from']) {
        return strcmp($a['title'], $b['title']);
    }

    return $b['date_from'] <=> $a['date_from'];
});
$eventOptions = array_values($eventOptions);

$defaultEventID = 0;
foreach ($eventOptions as $event) {
    if ($event['date_from'] <= NFWX::i()->actual_date && $event['date_to'] >= NFWX::i()->actual_date) {
        $defaultEventID = $event['id'];
        break;
    }
}
if (!$defaultEventID && !empty($eventOptions)) {
    $defaultEventID = $eventOptions[0]['id'];
}
$emptySuffix = empty($eventOptions) ? '' : ' for this event';

NFW::i()->registerResource('jquery.jgrowl');

echo '<div style="display: none;">' . NFW::i()->fetch(NFW::i()->findTemplatePath('_common_status_icons.tpl')) . '</div>';
?>
<style>
    .alert-unread {
        margin-bottom: 8px;
        padding-left: 10px;
        padding-top: 10px;
        padding-bottom: 10px;
    }

    .alert-unread .inner {
        display: flex;
        gap: 0.5em;
    }

    .unread-prods .lead {
        margin-bottom: 0;
    }

    .admin-current-event {
        max-width: 520px;
        margin-bottom: 20px;
    }
</style>
<?php if (!empty($eventOptions)): ?>
    <div class="form-group admin-current-event">
        <label for="admin-current-event">Current event</label>
        <select id="admin-current-event" class="form-control">
            <?php foreach ($eventOptions as $event): ?>
                <option value="<?php echo $event['id'] ?>"<?php echo $event['id'] == $defaultEventID ? ' selected' : '' ?>><?php echo htmlspecialchars($event['title']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
<?php endif; ?>
<div class="row unread-prods">
    <div class="col-md-4">
        <h2>New activities <button id="mark-event-read" type="button" class="btn btn-default btn-xs"
                                   style="display: none; margin-left: 10px;">Mark all as read</button></h2>
        <div id="all-works-read" class="alert alert-success"
             style="display:<?php echo empty($unreadProds) ? 'block' : 'none' ?>">No new activities<?php echo $emptySuffix ?></div>
        <div id="unread-works">
            <?php foreach ($unreadProds as $record): ?>
                <div
                    class="alert alert-unread alert-dismissible alert-<?php echo $record['status_info']['css-class'] ?>"
                    data-event-id="<?php echo intval($record['event_id']) ?>"
                    data-work-id="<?php echo intval($record['id']) ?>"
                    role="alert">
                    <button id="mark-work-read" data-id="<?php echo $record['id'] ?>"
                            type="button" class="close"
                            data-dismiss="alert" aria-label="Mark as read"><span aria-hidden="true"
                                                                                 title="Mark as read">&times;</span>
                    </button>
                    <div class="inner">
                        <div style="padding-top: 5px;" data-toggle="tooltip" data-html="true"
                             title="<?php echo '<strong>' . $record['status_info']['desc'] . '</strong><br />Voting: ' . ($record['status_info']['voting'] ? 'On' : 'Off') . '<br />Release: ' . ($record['status_info']['release'] ? 'On' : 'Off') ?>">
                            <svg width="1.5em" height="1.5em" style="fill: currentColor">
                                <use xlink:href="#<?php echo $record['status_info']['svg-icon'] ?>"/>
                            </svg>
                        </div>
                        <div>
                            <strong>
                                <a class="alert-link"
                                   href="<?php echo NFW::i()->absolute_path . '/admin/works?action=update&record_id=' . $record['id'] ?>#activity"><?php echo htmlspecialchars($record['title'] . ' by ' . $record['author']) ?></a>
                                <span class="label label-warning"><?php echo $unread[$record['id']] ?></span>
                            </strong>
                            <div class="text-muted">
                                <small><?php echo htmlspecialchars($record['event_title'] . ' / ' . $record['competition_title']) ?></small>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="col-md-4">
        <h2>Marked prods</h2>
        <div id="no-marked-works" class="alert alert-success"
             style="display:<?php echo empty($markedProds) ? 'block' : 'none' ?>">You have no marked prods<?php echo $emptySuffix ?>
        </div>
        <div id="marked-works">
            <?php foreach ($markedProds as $record) : ?>
                <div
                    class="alert alert-unread alert-dismissible alert-<?php echo $record['status_info']['css-class'] ?>"
                    data-event-id="<?php echo intval($record['event_id']) ?>"
                    data-work-id="<?php echo intval($record['id']) ?>"
                    role="alert">
                    <button id="clear-work-marked" data-id="<?php echo $record['id'] ?>"
                            type="button" class="close"
                            data-dismiss="alert" aria-label="Clear marked"><span aria-hidden="true"
                                                                                 title="Clear marked">&times;</span>
                    </button>
                    <div class="inner">
                        <div style="padding-top: 5px;" data-toggle="tooltip" data-html="true"
                             title="<?php echo '<strong>' . $record['status_info']['desc'] . '</strong><br />Voting: ' . ($record['status_info']['voting'] ? 'On' : 'Off') . '<br />Release: ' . ($record['status_info']['release'] ? 'On' : 'Off') ?>">
                            <svg width="1.5em" height="1.5em" style="fill: currentColor">
                                <use xlink:href="#<?php echo $record['status_info']['svg-icon'] ?>"/>
                            </svg>
                        </div>
                        <div>
                            <strong>
                                <a class="alert-link"
                                   href="<?php echo NFW::i()->absolute_path . '/admin/works?action=update&record_id=' . $record['id'] ?>"><?php echo htmlspecialchars($record['title'] . ' by ' . $record['author']) ?></a>
                                <?php if (isset($unread[$record['id']]) && $unread[$record['id']] > 0): ?>
                                    <span class="label label-warning" data-unread-badge
                                          data-work-id="<?php echo intval($record['id']) ?>"><?php echo $unread[$record['id']] ?></span>
                                <?php endif; ?>
                            </strong>
                            <div class="text-muted">
                                <small><?php echo htmlspecialchars($record['event_title'] . ' / ' . $record['competition_title']) ?></small>
                            </div>
                            <?php if ($record['managers_notes_comment']): ?>
                                <div
                                    class="lead"><?php echo htmlspecialchars(nl2br($record['managers_notes_comment'])) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="col-md-4">
        <h2>Unchecked prods</h2>
        <div id="no-unchecked-works" class="alert alert-success"
             style="display:<?php echo empty($uncheckedProds) ? 'block' : 'none' ?>">You have no unchecked prods<?php echo $emptySuffix ?></div>
        <div id="unchecked-works">
            <?php foreach ($uncheckedProds as $record) : ?>
                <div
                    class="alert alert-unread alert-<?php echo $record['status_info']['css-class'] ?>"
                    data-event-id="<?php echo intval($record['event_id']) ?>"
                    data-work-id="<?php echo intval($record['id']) ?>" role="alert">
                    <div class="inner">
                        <div>
                            <strong>
                                <a class="alert-link"
                                   href="<?php echo NFW::i()->absolute_path . '/admin/works?action=update&record_id=' . $record['id'] ?>"><?php echo htmlspecialchars($record['title'] . ' by ' . $record['author']) ?></a>
                            </strong>
                            <div class="text-muted">
                                <small><?php echo htmlspecialchars($record['event_title'] . ' / ' . $record['competition_title']) ?></small>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php
$CTelegram = new telegram();
$telegramPosts = $CTelegram->lastPosts($managedEvents, 10);
?>
<?php if ($CTelegram->isInstalled()): ?>
    <h2>Telegram posts</h2>
    <?php if (empty($telegramPosts)): ?>
        <div class="alert alert-info">No Telegram posts yet</div>
    <?php else: ?>
        <table class="table table-condensed table-striped">
            <thead>
            <tr>
                <th>Event</th>
                <th>Competition</th>
                <th>Kind</th>
                <th>Status</th>
                <th>Created</th>
                <th>Sent</th>
                <th>Message</th>
                <th>Error</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($telegramPosts as $post): ?>
                <?php
                $statusClass = 'label-default';
                if ($post['status'] === 'sent') $statusClass = 'label-success';
                elseif ($post['status'] === 'failed') $statusClass = 'label-danger';
                elseif ($post['status'] === 'pending') $statusClass = 'label-info';
                ?>
                <tr>
                    <td><?php echo htmlspecialchars((string) ($post['event_title'] ?? '')) ?></td>
                    <td><?php echo htmlspecialchars((string) ($post['competition_title'] ?? '')) ?></td>
                    <td><?php echo htmlspecialchars((string) $post['kind']) ?></td>
                    <td><span class="label <?php echo $statusClass ?>"><?php echo htmlspecialchars((string) $post['status']) ?></span></td>
                    <td><?php echo $post['created_at'] > 0 ? date('d.m.Y H:i', (int) $post['created_at']) : '-' ?></td>
                    <td><?php echo $post['sent_at'] > 0 ? date('d.m.Y H:i', (int) $post['sent_at']) : '-' ?></td>
                    <td><?php echo $post['message_id'] ? (int) $post['message_id'] : '-' ?></td>
                    <td><?php echo htmlspecialchars(mb_substr((string) ($post['error'] ?? ''), 0, 200)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
<?php endif; ?>
<script type="text/javascript">
    const eventStorageKey = "admin.currentEvent";
    const eventSelect = document.getElementById("admin-current-event");
    const divUnreadWorks = document.getElementById("unread-works");
    const divAllWorksRead = document.getElementById("all-works-read");
    const divMarkedWorks = document.getElementById("marked-works");
    const divNoWorksMarked = document.getElementById("no-marked-works");
    const divUncheckedWorks = document.getElementById("unchecked-works");
    const divNoUncheckedWorks = document.getElementById("no-unchecked-works");
    const btnMarkEventRead = document.getElementById("mark-event-read");

    function selectedEventID() {
        return eventSelect ? eventSelect.value : "";
    }

    function visibleRows(container) {
        if (!container) return 0;
        return Array.from(container.children).filter(row => row.style.display !== "none").length;
    }

    function updateEmptyState(container, message) {
        if (!container || !message) return;
        message.style.display = visibleRows(container) === 0 ? "block" : "none";
    }

    function updateMarkEventReadButton() {
        if (!btnMarkEventRead) return;
        const eventID = selectedEventID();
        const hasUnread = eventID !== "" && Array.from(divUnreadWorks.children).some(row => row.getAttribute("data-event-id") === eventID);
        btnMarkEventRead.style.display = hasUnread ? "" : "none";
    }

    function applyEventFilter() {
        const eventID = selectedEventID();
        document.querySelectorAll(".alert-unread[data-event-id]").forEach(row => {
            row.style.display = (eventID === "" || row.getAttribute("data-event-id") === eventID) ? "" : "none";
        });

        updateEmptyState(divUnreadWorks, divAllWorksRead);
        updateEmptyState(divMarkedWorks, divNoWorksMarked);
        updateEmptyState(divUncheckedWorks, divNoUncheckedWorks);
        updateMarkEventReadButton();
    }

    function initEventFilter() {
        if (!eventSelect) return;

        let storedEventID = null;
        try {
            storedEventID = window.localStorage.getItem(eventStorageKey);
        } catch (e) {
            storedEventID = null;
        }

        const hasStoredOption = storedEventID !== null && Array.from(eventSelect.options).some(option => option.value === storedEventID);
        if (hasStoredOption) {
            eventSelect.value = storedEventID;
        }

        try {
            window.localStorage.setItem(eventStorageKey, eventSelect.value);
        } catch (e) {
            // localStorage can be unavailable, keep the server default
        }

        eventSelect.addEventListener("change", function () {
            try {
                window.localStorage.setItem(eventStorageKey, eventSelect.value);
            } catch (e) {
                // ignore unavailable localStorage
            }
            applyEventFilter();
        });
    }

    document.querySelectorAll("#mark-work-read").forEach(btn => {
        btn.onclick = function () {
            markWorkRead(btn)
        };
    });

    async function markWorkRead(btn) {
        const workID = btn.getAttribute("data-id");
        const response = await fetch("?action=mark_work_read", {
            method: "POST",
            body: JSON.stringify({
                workID: workID,
            }),
            headers: {
                "Content-type": "application/json; charset=UTF-8"
            }
        });

        const resp = await response.json();

        if (!response.ok) {
            $.jGrowl(resp['errors']['general'], {theme: 'error'});
            return;
        }

        document.querySelectorAll('#unread-works .alert-unread[data-work-id="' + workID + '"]').forEach(row => row.remove());
        document.querySelectorAll('#marked-works [data-unread-badge][data-work-id="' + workID + '"]').forEach(badge => badge.remove());
        applyEventFilter();

        UpdateHeaderUnread(resp['unread']);
    }

    document.querySelectorAll("#clear-work-marked").forEach(btn => {
        btn.onclick = function () {
            clearWorkMarked(btn)
        };
    });

    async function clearWorkMarked(btn) {
        const workID = btn.getAttribute("data-id");
        const response = await fetch("?action=clear_work_marked", {
            method: "POST",
            body: JSON.stringify({
                workID: workID,
            }),
            headers: {
                "Content-type": "application/json; charset=UTF-8"
            }
        });

        const resp = await response.json();

        if (!response.ok) {
            $.jGrowl(resp['errors']['general'], {theme: 'error'});
            return;
        }

        document.querySelectorAll('#marked-works .alert-unread[data-work-id="' + workID + '"]').forEach(row => row.remove());
        applyEventFilter();
    }

    if (btnMarkEventRead) {
        btnMarkEventRead.onclick = async function () {
            const eventID = selectedEventID();
            if (!eventID) return;

            const option = eventSelect.options[eventSelect.selectedIndex];
            const eventTitle = option ? option.text : eventID;
            if (!confirm('Mark all activities as read for "' + eventTitle + '"?')) return;

            btnMarkEventRead.disabled = true;
            try {
                const response = await fetch("?action=mark_event_read", {
                    method: "POST",
                    body: JSON.stringify({
                        eventID: eventID,
                    }),
                    headers: {
                        "Content-type": "application/json; charset=UTF-8"
                    }
                });

                const resp = await response.json();

                if (!response.ok) {
                    $.jGrowl(resp['errors']['general'], {theme: 'error'});
                    return;
                }

                document.querySelectorAll('#unread-works .alert-unread[data-event-id="' + eventID + '"]').forEach(row => row.remove());
                document.querySelectorAll('#marked-works .alert-unread[data-event-id="' + eventID + '"] [data-unread-badge]').forEach(badge => badge.remove());
                applyEventFilter();

                UpdateHeaderUnread(resp['unread']);
            } catch (e) {
                $.jGrowl('Unable to mark activities as read', {theme: 'error'});
            } finally {
                btnMarkEventRead.disabled = false;
            }
        };
    }

    initEventFilter();
    applyEventFilter();
</script>
