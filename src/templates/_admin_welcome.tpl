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

// New activity, marked/problem prods

require_once SRC_ROOT . '/helpers/admin_work_video.inc.php';
require_once SRC_ROOT . '/helpers/admin_works_list.inc.php';

$CWorks = new works();

$unread = works_activity::unreadExplained();
$unreadID = array_keys($unread);

$unreadProds = array();
if (!empty($unreadID)) {
    $query = array(
        'SELECT' => 'e.id AS event_id, e.date_from, e.date_to, e.title AS event_title, c.title AS competition_title, w.id, w.status, w.title, w.author, w.platform, w.posted, w.posted_username',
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

$managedEventsSQL = implode(',', array_map('intval', $managedEvents));
$activeManagedEvents = array();
$query = array(
    'SELECT' => 'id',
    'FROM' => 'events',
    'WHERE' => 'id IN (' . $managedEventsSQL . ') AND date_to >= ' . intval(NFWX::i()->actual_date),
);
if (!$result = NFW::i()->db->query_build($query)) {
    echo '<div class="alert alert-danger">Unable to fetch marked or problematic prods</div>';
    return false;
}
while ($row = NFW::i()->db->fetch_assoc($result)) {
    $activeManagedEvents[] = intval($row['id']);
}

$attentionCandidates = array();
if (!empty($activeManagedEvents)) {
    $records = $CWorks->getRecords(array(
        'filter' => array(
            'event_ids' => $activeManagedEvents,
            'allow_hidden' => true,
        ),
        'fetch_manager_note' => true,
        'load_attachments' => true,
        'skip_pagination' => true,
    ));
    if ($records === false) {
        echo '<div class="alert alert-danger">Unable to fetch marked or problematic prods</div>';
        return false;
    }
    $attentionCandidates = $records;
}

$markedPastIDs = array();
$query = array(
    'SELECT' => 'w.id',
    'FROM' => 'works AS w',
    'JOINS' => array(
        array('INNER JOIN' => 'competitions AS c', 'ON' => 'c.id=w.competition_id'),
        array('INNER JOIN' => 'events AS e', 'ON' => 'e.id=c.event_id'),
        array('INNER JOIN' => 'works_managers_notes AS wmi', 'ON' => 'wmi.work_id=w.id AND wmi.user_id=' . intval(NFW::i()->user['id'])),
    ),
    'WHERE' => 'e.id IN (' . $managedEventsSQL . ') AND e.date_to < ' . intval(NFWX::i()->actual_date) . " AND wmi.comment <> ''",
);
if (!$result = NFW::i()->db->query_build($query)) {
    echo '<div class="alert alert-danger">Unable to fetch marked or problematic prods</div>';
    return false;
}
while ($row = NFW::i()->db->fetch_assoc($result)) {
    $markedPastIDs[] = intval($row['id']);
}
if (!empty($markedPastIDs)) {
    $records = $CWorks->getRecords(array(
        'filter' => array(
            'work_id' => $markedPastIDs,
            'allow_hidden' => true,
        ),
        'fetch_manager_note' => true,
        'load_attachments' => true,
        'skip_pagination' => true,
    ));
    if ($records === false) {
        echo '<div class="alert alert-danger">Unable to fetch marked or problematic prods</div>';
        return false;
    }
    $attentionCandidates = array_merge($attentionCandidates, $records);
}

works_video::preload(array_column($attentionCandidates, 'id'));
$attentionProds = array();
foreach ($attentionCandidates as $record) {
    $record['date_from'] = $record['event_from'];
    $record['date_to'] = $record['event_to'];
    $record['video_count'] = count(works_video::forWork((int)$record['id']));
    $record['review'] = admin_work_review($record, NFWX::i()->actual_date);
    $record['marked'] = (string)($record['managers_notes_comment'] ?? '') !== '';
    $record['problem'] = !empty($record['review']['problem']);
    $record['problem_status'] = admin_work_problem_status($record);
    $pastEvent = (int)$record['date_to'] < NFWX::i()->actual_date;
    if ($pastEvent && !$record['marked']) {
        continue;
    }
    if ($pastEvent) {
        $record['problem'] = false;
        $record['problem_status'] = false;
    }
    if (!$record['marked'] && !$record['problem']) {
        continue;
    }
    $attentionProds[] = $record;
}
usort($attentionProds, function ($a, $b) {
    if ((int)$a['posted'] === (int)$b['posted']) {
        return (int)$b['id'] <=> (int)$a['id'];
    }

    return (int)$b['posted'] <=> (int)$a['posted'];
});

$eventOptions = array();
foreach (array_merge($unreadProds, $attentionProds) as $record) {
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
$gapLabels = ['video' => 'No video', 'image' => 'No image', 'screenshot' => 'No screenshot', 'audio' => 'No audio', 'content' => 'No public content'];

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

    .admin-current-event {
        max-width: 520px;
        margin-bottom: 20px;
    }

    .attention-problems {
        --attention-plate-height: 24px;
        margin-top: 4px;
        display: flex;
        flex-wrap: wrap;
        align-items: flex-start;
        gap: 4px;
    }

    .attention-problems .label {
        display: inline-flex;
        align-items: center;
        height: var(--attention-plate-height);
        margin: 0;
        padding: 0 8px;
        font-size: 12px;
        line-height: 1;
        white-space: nowrap;
    }

    .attention-note {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        min-height: var(--attention-plate-height);
        max-width: 100%;
        padding: 1px 4px 1px 8px;
        border: 1px solid #b9d7f0;
        border-radius: 4px;
        background: #e8f3ff;
        color: #1d5f8f;
        font-size: 12px;
        line-height: 16px;
        overflow-wrap: anywhere;
    }

    .attention-note-text {
        min-width: 0;
    }

    .attention-note-clear {
        position: relative;
        flex: 0 0 20px;
        width: 20px;
        height: 20px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0;
        border: 0;
        border-radius: 3px;
        background: transparent;
        color: #1d5f8f;
        font-size: 0;
        line-height: 0;
        cursor: pointer;
    }

    .attention-note-clear::before,
    .attention-note-clear::after {
        content: "";
        position: absolute;
        top: 50%;
        left: 50%;
        width: 10px;
        height: 1.5px;
        border-radius: 1px;
        background: currentColor;
    }

    .attention-note-clear::before {
        transform: translate(-50%, -50%) rotate(45deg);
    }

    .attention-note-clear::after {
        transform: translate(-50%, -50%) rotate(-45deg);
    }

    .attention-note-clear:hover {
        color: #0d3f66;
        background: #d6e9fb;
    }
</style>
<?php if (!empty($eventOptions)): ?>
    <div class="form-group admin-current-event"<?php echo count($eventOptions) === 1 ? ' style="display: none;"' : '' ?>>
        <select id="admin-current-event" class="form-control" aria-label="Current event">
            <?php foreach ($eventOptions as $event): ?>
                <option value="<?php echo $event['id'] ?>"<?php echo $event['id'] == $defaultEventID ? ' selected' : '' ?>><?php echo htmlspecialchars($event['title']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
<?php endif; ?>
<div class="row unread-prods">
    <div class="col-md-6">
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
                                <small><?php echo htmlspecialchars($record['event_title'] . ' / ' . $record['competition_title'] . ($record['platform'] !== '' ? ' · ' . $record['platform'] : '')) ?></small>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="col-md-6">
        <h2>Marked / Problems</h2>
        <div id="no-attention-works" class="alert alert-success"
             style="display:<?php echo empty($attentionProds) ? 'block' : 'none' ?>">No marked or problematic prods<?php echo $emptySuffix ?></div>
        <div id="attention-works">
            <?php foreach ($attentionProds as $record) : ?>
                <div
                    class="alert alert-unread <?php echo $record['marked'] ? 'alert-dismissible ' : ''; ?>alert-<?php echo $record['status_info']['css-class'] ?>"
                    data-event-id="<?php echo intval($record['event_id']) ?>"
                    data-work-id="<?php echo intval($record['id']) ?>"
                    data-marked="<?php echo $record['marked'] ? '1' : '0' ?>"
                    data-problem="<?php echo $record['problem'] ? '1' : '0' ?>"
                    role="alert">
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
                                <small><?php echo htmlspecialchars($record['event_title'] . ' / ' . $record['competition_title'] . ($record['platform'] !== '' ? ' · ' . $record['platform'] : '')) ?></small>
                            </div>
                            <?php
                            $problemReasons = [];
                            if ($record['problem_status']) {
                                $problemReasons[] = [
                                    'label' => $record['status_info']['desc'],
                                    'class' => 'label-default',
                                    'title' => $record['status_info']['desc_full'] ?? '',
                                ];
                            }
                            if ($record['problem'] && !empty($record['review']['missing'])) {
                                foreach ($record['review']['missing'] as $gapName) {
                                    $problemReasons[] = [
                                        'label' => $gapLabels[$gapName] ?? $gapName,
                                        'class' => 'label-warning',
                                        'title' => '',
                                    ];
                                }
                            }
                            ?>
                            <?php $hasNote = $record['marked'] && $record['managers_notes_comment'] !== ''; ?>
                            <?php if (!empty($problemReasons) || $hasNote): ?>
                                <div class="attention-problems">
                                    <?php foreach ($problemReasons as $reason): ?>
                                        <span class="label <?php echo $reason['class'] ?>"<?php echo $reason['title'] !== '' ? ' title="' . htmlspecialchars($reason['title'], ENT_QUOTES) . '"' : '' ?>><?php echo htmlspecialchars($reason['label']) ?></span>
                                    <?php endforeach; ?>
                                    <?php if ($hasNote): ?>
                                        <div class="attention-note">
                                            <span class="attention-note-text"><?php echo nl2br(htmlspecialchars($record['managers_notes_comment'])) ?></span>
                                            <button id="clear-work-marked" data-id="<?php echo $record['id'] ?>"
                                                    type="button" class="attention-note-clear"
                                                    title="Clear marked" aria-label="Clear marked"></button>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<script type="text/javascript">
    const eventStorageKey = "admin.currentEvent";
    const eventSelect = document.getElementById("admin-current-event");
    const divUnreadWorks = document.getElementById("unread-works");
    const divAllWorksRead = document.getElementById("all-works-read");
    const divAttentionWorks = document.getElementById("attention-works");
    const divNoAttentionWorks = document.getElementById("no-attention-works");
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
        updateEmptyState(divAttentionWorks, divNoAttentionWorks);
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
        document.querySelectorAll('#attention-works [data-unread-badge][data-work-id="' + workID + '"]').forEach(badge => badge.remove());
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

        document.querySelectorAll('#attention-works .alert-unread[data-work-id="' + workID + '"]').forEach(row => {
            const note = row.querySelector('.attention-note');
            if (note) note.remove();
            row.classList.remove('alert-dismissible');
            row.dataset.marked = '0';
            if (row.dataset.problem !== '1') row.remove();
        });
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
                document.querySelectorAll('#attention-works .alert-unread[data-event-id="' + eventID + '"] [data-unread-badge]').forEach(badge => badge.remove());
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
