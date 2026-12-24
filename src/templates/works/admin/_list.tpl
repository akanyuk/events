<?php
/**
 * @var works $Module
 * @var array $event
 * @var array $records
 */
$h = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$filterLabels = ['all' => 'All', 'approved' => 'Verified', 'issues' => 'Problems', 'marks' => 'Marked', 'new' => 'Unread', 'missing' => 'No release'];
$typeLabels = ['audio' => 'Audio', 'image' => 'Image', 'video' => 'Video', 'youtube' => 'YouTube', 'rutube' => 'RuTube', 'file' => 'File', 'link' => 'Link', 'html' => 'HTML', 'music' => 'Music', 'picture' => 'Picture', 'demo' => 'Demo', 'other' => 'Other'];
$gapLabels = ['video' => 'No video', 'image' => 'No image', 'screenshot' => 'No screenshot', 'audio' => 'No audio', 'content' => 'No public content'];
$groups = [];
foreach ($records as $r) {
    $groups[$r['competition_id']]['title'] = $r['competition_title'];
    $groups[$r['competition_id']]['works'][] = $r;
}
$releaseDisabled = !empty($event['is_release_disabled']);
$releaseBase = NFW::i()->base_path . 'admin/works_media?action=make_release&record_id=';
?>
<div id="event-works" class="works-list" data-release-disabled="<?php echo $releaseDisabled ? '1' : '0' ?>">
    <div class="wa-heading">
        <div>
            <h1>Works <small>/ <?php echo $h($event['title']) ?></small></h1>
        </div>
        <div class="wa-toolbar">
            <button type="button" class="btn btn-default wa-batch"<?php echo $releaseDisabled ? ' disabled' : '' ?> title="Create releases">
                <span class="fas fa-file-archive" aria-hidden="true"></span>
                <span class="hidden-xs wa-batch-long">Create releases</span>
                <span class="visible-xs-inline">Create ZIP</span>
                <span class="badge wa-batch-count">0</span>
            </button>
            <button type="button" class="btn btn-primary wa-insert" id="works-insert">
                <span class="fas fa-plus" aria-hidden="true"></span>
                <span class="hidden-xs">Insert work</span>
                <span class="visible-xs-inline sr-only">Insert work</span>
            </button>
        </div>
    </div>
    <div class="wa-filters">
        <select id="filter-compo" class="form-control" aria-label="All competitions">
            <option value="0">All competitions</option>
            <?php foreach ($groups as $id => $group): ?>
                <option value="<?php echo (int)$id ?>"<?php echo isset($_GET['filter_competition']) && (int)$_GET['filter_competition'] === (int)$id ? ' selected' : '' ?>><?php echo $h($group['title']) ?></option>
            <?php endforeach; ?>
        </select>
        <div class="wa-tabs" role="group" aria-label="Filters">
            <?php $tabIcons = ['all' => '', 'approved' => 'fa-check-circle', 'issues' => 'fa-exclamation-triangle', 'marks' => 'fa-bookmark', 'new' => 'fa-bell', 'missing' => 'fa-archive'];
            foreach ($tabIcons as $key => $icon): ?>
                <button type="button" class="wa-tab" data-filter="<?php echo $key ?>" aria-pressed="0">
                    <?php if ($icon): ?><span class="fas <?php echo $icon ?>" aria-hidden="true"></span><?php endif; ?>
                    <?php echo $h($filterLabels[$key]) ?>
                    <span class="badge wa-count" data-count="<?php echo $key ?>">0</span>
                </button>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="wa-report" role="status" hidden></div>
    <div class="wa-columns" aria-hidden="true">
        <span></span><span></span><span>Work / Author</span><span>Platform / Format</span>
        <span>Status</span><span>Media</span>
        <span><span class="fas fa-bookmark"></span></span><span>Release</span>
    </div>
    <div class="wa-content">
    <?php foreach ($groups as $competitionId => $group):
        $verified = 0;
        foreach ($group['works'] as $work) {
            if ($work['status_info']['voting'] && $work['status_info']['release']) $verified++;
        }
        $problems = 0;
        foreach ($group['works'] as $work) if ($work['review']['problem']) $problems++;
    ?>
        <section class="wa-group" data-id="<?php echo (int)$competitionId ?>">
            <div class="wa-compo">
                <h2><?php echo $h($group['title']) ?></h2>
                <span class="wa-ratio" data-total="<?php echo count($group['works']) ?>" data-verified="<?php echo $verified ?>"><?php echo $verified . '/' . count($group['works']) ?> <span class="wa-ratio-word">verified</span></span>
                <?php if ($problems): ?>
                    <span class="wa-problems"><span class="fas fa-exclamation-triangle" aria-hidden="true"></span><?php echo $problems ?> <span class="hidden-xs"><?php echo $problems === 1 ? 'problem' : 'problems' ?></span></span>
                <?php endif; ?>
                <?php if ($verified > 1): ?>
                    <button type="button" class="wa-sort pull-right"><span class="fas fa-sort" aria-hidden="true"></span> Sort</button>
                <?php endif; ?>
            </div>
            <?php foreach ($group['works'] as $work):
                $review = $work['review'];
                $eligible = !empty($work['status_info']['release']);
                $archive = !empty($work['release_link']);
                $canCreate = !$releaseDisabled && !$archive && !empty($work['release_files']);
                $unread = (int)$work['unread'];
                $note = (string)($work['managers_notes_comment'] ?? '');
                $cardUrl = $Module->formatURL('update') . '&record_id=' . (int)$work['id'];
                $hasScreenshot = !empty($work['screenshot']);
                $type = $work['works_type'];
                $emptyOther = $type === 'other' && in_array('content', $review['missing'], true) && !$archive;
                $statusClass = ['warning', 'success', 'danger', 'danger', 'info', 'info', 'muted'];
                $statusIcon = ['fa-clock', 'fa-check-circle', 'fa-ban', 'fa-comment', 'fa-minus-circle', 'fa-hourglass-half', 'fa-ban'];
                $statusId = (int)$work['status'];
            ?>
            <article class="wa-row" data-id="<?php echo (int)$work['id'] ?>" data-group="<?php echo (int)$competitionId ?>" data-voting="<?php echo !empty($work['status_info']['voting']) ? '1' : '0' ?>" data-eligible="<?php echo $eligible ? '1' : '0' ?>" data-issue="<?php echo $review['problem'] ? '1' : '0' ?>" data-missing="<?php echo $review['no_release'] ? '1' : '0' ?>" data-files="<?php echo !empty($work['release_files']) ? '1' : '0' ?>" data-empty-other="<?php echo $emptyOther ? '1' : '0' ?>" data-unread="<?php echo $unread ?>" data-marked="<?php echo $note !== '' ? '1' : '0' ?>" data-comment="<?php echo $h($note) ?>" data-search="<?php echo $h($work['title']) ?>">
                <span class="wa-num"></span>
                <a class="wa-thumb<?php echo !$hasScreenshot && in_array($type, ['picture', 'demo'], true) ? ' wa-thumb-missing' : '' ?>" href="<?php echo $h($cardUrl) ?>" data-card-link aria-label="<?php echo $h($work['title']) ?>" title="<?php echo $h($hasScreenshot ? 'Screenshot' : ($typeLabels[$type] ?? $type)) ?>">
                    <?php if ($hasScreenshot): ?>
                        <img src="<?php echo $h($work['screenshot']['tmb_prefix'] . '64') ?>" alt="" loading="lazy">
                    <?php else: ?>
                        <span class="fas <?php echo $type === 'music' ? 'fa-music' : ($type === 'picture' ? 'fa-image' : ($type === 'demo' ? 'fa-film' : 'fa-cube')) ?>" aria-hidden="true"></span>
                    <?php endif; ?>
                </a>
                <div class="wa-identity">
                    <div>
                        <a class="wa-name" href="<?php echo $h($cardUrl) ?>" data-card-link><?php echo $h($work['title']) ?></a>
                        <?php if ($unread): ?>
                            <span class="wa-unread-group">
                                <a class="wa-unread" href="<?php echo $h($cardUrl) ?>#activity" data-card-link title="Open new activities" aria-label="Open new activities: <?php echo $unread ?>">
                                    <span class="fas fa-bell" aria-hidden="true"></span> <?php echo $unread ?>
                                </a>
                                <button type="button" class="wa-read" data-work-id="<?php echo (int)$work['id'] ?>" title="Mark as read" aria-label="Mark as read">
                                    <span class="fas fa-check" aria-hidden="true"></span>
                                </button>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="wa-author"><?php echo $h($work['author']) ?></div>
                </div>
                <div class="platform-format">
                    <span class="wa-platform"><?php echo $h($work['platform']) ?></span>
                    <span class="wa-format"><?php echo $h($work['format']) ?></span>
                </div>
                <span class="wa-status wa-status-<?php echo $statusId ?>">
                    <span class="fas <?php echo $statusIcon[$statusId] ?>" aria-hidden="true"></span>
                    <?php echo $h($work['status_info']['desc']) ?>
                </span>
                <div class="video-indicators">
                    <?php if (in_array('audio', $review['media'], true)): ?><span class="wa-media-ok" title="Audio"><span class="fas fa-headphones" aria-hidden="true"></span><span class="wa-media-text">Audio</span></span><?php endif; ?>
                    <?php if (in_array('image', $review['media'], true)): ?><span class="wa-media-ok" title="Image"><span class="fas fa-image" aria-hidden="true"></span><span class="wa-media-text">Image</span></span><?php endif; ?>
                    <?php if (!empty($work['video_count'])): ?><span class="wa-media-ok" title="Video"><span class="fas fa-video" aria-hidden="true"></span><span class="wa-media-text">Video</span></span><?php endif; ?>
                    <?php if (!empty($work['has_youtube'])): ?><span class="wa-youtube" title="YouTube"><span class="fab fa-youtube" aria-hidden="true"></span><span class="wa-media-text">YouTube</span></span><?php endif; ?>
                    <?php if (in_array('rutube', $review['media'], true)): ?><span class="wa-rutube" title="RuTube"><span class="fas fa-play-circle" aria-hidden="true"></span><span class="wa-media-text">RuTube</span></span><?php endif; ?>
                    <?php foreach (['file', 'link', 'html'] as $kind): if (in_array($kind, $review['media'], true)): ?>
                        <span class="wa-media-ok" title="<?php echo $h($typeLabels[$kind]) ?>"><span class="fas fa-link" aria-hidden="true"></span><span class="wa-media-text"><?php echo $h($typeLabels[$kind]) ?></span></span>
                    <?php endif; endforeach; ?>
                    <?php foreach ($review['missing'] as $gapName): ?>
                        <span class="wa-gap<?php echo $eligible ? ' wa-gap-issue' : '' ?>">
                            <?php if ($eligible): ?><span class="fas fa-exclamation-triangle" aria-hidden="true"></span><?php endif; ?>
                            <?php echo $h($gapLabels[$gapName]) ?>
                        </span>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="wa-note<?php echo $note !== '' ? ' wa-note-on' : '' ?>" data-note="<?php echo (int)$work['id'] ?>" title="<?php echo $note !== '' ? 'Edit personal note' : 'Add personal note' ?>" aria-label="<?php echo $note !== '' ? 'Edit personal note' : 'Add personal note' ?>">
                    <span class="fas fa-bookmark" aria-hidden="true"></span>
                </button>
                <?php if ($archive): ?>
                    <a class="wa-release wa-ready" href="<?php echo $h($work['release_link']['url']) ?>" title="Download" aria-label="Download"><span class="fas fa-download" aria-hidden="true"></span><span>Download</span></a>
                <?php elseif ($canCreate): ?>
                    <a class="wa-release" href="#" title="Create — Release" aria-label="Create — Release"><span class="fas fa-file-archive" aria-hidden="true"></span><span>Create</span></a>
                <?php else: ?>
                    <span class="wa-release wa-none" title="<?php echo $releaseDisabled ? 'Archive creation disabled' : 'No files marked for release' ?>">
                        <span class="fas <?php echo $releaseDisabled ? 'fa-lock' : 'fa-ban' ?>" aria-hidden="true"></span><span><?php echo $releaseDisabled ? 'Archive creation disabled' : 'No files' ?></span>
                    </span>
                <?php endif; ?>
            </article>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
        <div class="wa-empty" hidden>
            <h3>No matching works</h3>
            <button type="button" class="btn btn-default" data-filter="all">Show all works</button>
        </div>
        <div class="wa-total text-muted"></div>
    </div>
</div>
<div id="wa-note-dialog" class="wa-dialog" role="dialog" aria-modal="true" hidden>
    <div class="wa-dialog-box">
        <label for="wa-note-text">Personal note (only for you)</label>
        <textarea id="wa-note-text" class="form-control" rows="4" maxlength="5000"></textarea>
        <div id="wa-note-error" class="text-danger" role="alert" hidden></div>
        <div class="wa-dialog-actions">
            <button type="button" class="btn btn-danger pull-left" id="wa-note-clear">Clear note</button>
            <button type="button" class="btn btn-default" id="wa-note-cancel">Cancel</button>
            <button type="button" class="btn btn-primary" id="wa-note-save">Save</button>
        </div>
    </div>
</div>
