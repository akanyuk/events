<?php
/** @var array $monitorLang */
NFW::i()->assign('page_title', 'Monitoring');
$h = static function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$formatSize = static function ($bytes) {
    $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
    $size = (int) $bytes;
    for ($i = 0; $size >= 1024 && $i < count($units) - 1; $i++) {
        $size /= 1024;
    }
    return number_format($size, $i === 0 ? 0 : 2, '.', ' ') . ' ' . $units[$i];
};
$sortLink = static function ($key) use ($filters, $monitorLang, $h) {
    $active = $filters['sort'] === $key;
    $dir = $active && $filters['dir'] === 'desc' ? 'asc' : 'desc';
    $url = '/admin/monitoring?' . http_build_query(['sort' => $key, 'dir' => $dir] + $filters);
    $arrow = $active ? ($filters['dir'] === 'desc' ? ' &darr;' : ' &uarr;') : '';
    return '<a href="' . $h($url) . '">' . $h($monitorLang[$key]) . $arrow . '</a>';
};
?>
<h1>Monitoring</h1>
<h2><?php echo $monitorLang['videos'] ?> <small><?php echo (int) $summary['total'] ?> &middot; <?php echo $formatSize($summary['total_size']) ?></small></h2>
<form class="form-inline" method="get" action="/admin/monitoring">
    <input type="hidden" name="sort" value="<?php echo $h($filters['sort']) ?>">
    <input type="hidden" name="dir" value="<?php echo $h($filters['dir']) ?>">
    <div class="form-group">
        <label for="monitor-event"><?php echo $monitorLang['event'] ?></label>
        <select id="monitor-event" name="event_id" class="form-control">
            <option value="0"<?php echo $filters['event_id'] === 0 ? ' selected' : '' ?>><?php echo $monitorLang['all events'] ?></option>
            <?php foreach ($events as $event): ?>
                <option value="<?php echo (int) $event['id'] ?>"<?php echo $filters['event_id'] === (int) $event['id'] ? ' selected' : '' ?>><?php echo $h($event['title']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button class="btn btn-primary" type="submit"><?php echo $monitorLang['apply'] ?></button>
    <a class="btn btn-link" href="/admin/monitoring"><?php echo $monitorLang['reset'] ?></a>
</form>
<hr>
<?php if (!$videos): ?>
    <div class="alert alert-info"><?php echo $monitorLang['no videos'] ?></div>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-condensed table-striped" style="overflow-wrap:anywhere">
            <thead>
            <tr>
                <th><?php echo $monitorLang['event'] ?></th>
                <th><?php echo $monitorLang['competition'] ?></th>
                <th><?php echo $monitorLang['work'] ?></th>
                <th><?php echo $monitorLang['file'] ?></th>
                <th><?php echo $monitorLang['caption'] ?></th>
                <th class="text-nowrap"><?php echo $sortLink('size') ?></th>
                <th><?php echo $monitorLang['uploaded by'] ?></th>
                <th class="text-nowrap"><?php echo $sortLink('date') ?></th>
                <th><?php echo $monitorLang['actions'] ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($videos as $video): ?>
                <tr>
                    <td><?php echo $h($video['event_title']) ?></td>
                    <td><?php echo $h($video['competition_title']) ?></td>
                    <td>
                        <?php if ($video['work_url']): ?>
                            <a href="<?php echo $h($video['work_url']) ?>"><?php echo $h($video['work_title']) ?></a>
                        <?php else: ?>
                            <?php echo $h($video['work_title']) ?>
                        <?php endif; ?>
                    </td>
                    <td><?php echo $h($video['filename']) ?></td>
                    <td><?php echo $h($video['title']) ?></td>
                    <td class="text-nowrap"><?php echo $formatSize($video['filesize']) ?></td>
                    <td><?php echo $h($video['username'] ?? '#' . (int) $video['user_id']) ?></td>
                    <td><?php echo date('d.m.Y H:i', (int) $video['created_at']) ?></td>
                    <td class="text-nowrap">
                        <a class="btn btn-xs btn-default" href="/work_video?id=<?php echo (int) $video['id'] ?>" target="_blank" rel="noopener noreferrer"><?php echo $monitorLang['watch'] ?></a>
                        <?php if ($canDelete): ?>
                            <button type="button" class="btn btn-xs btn-danger" data-delete-video="<?php echo (int) $video['id'] ?>"><?php echo $monitorLang['delete'] ?></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php echo $pagination ?>
    <?php if ($canDelete): ?>
        <script>
            document.querySelectorAll('[data-delete-video]').forEach(button => {
                button.addEventListener('click', async () => {
                    if (!window.confirm(<?php echo json_encode($monitorLang['confirm delete'], JSON_HEX_TAG) ?>)) return;
                    button.disabled = true;
                    try {
                        const response = await fetch('/admin/monitoring?action=delete', {
                            method: 'POST',
                            headers: {'X-Requested-With': 'XMLHttpRequest'},
                            body: new URLSearchParams({id: button.dataset.deleteVideo})
                        });
                        const result = await response.json();
                        if (response.ok && result.ok) {
                            window.location.reload();
                            return;
                        }
                    } catch (error) {
                        // Network errors and non-JSON responses use the same safe message.
                    }
                    button.disabled = false;
                    window.alert(<?php echo json_encode($monitorLang['delete failed'], JSON_HEX_TAG) ?>);
                });
            });
        </script>
    <?php endif; ?>
<?php endif; ?>
<?php if ($telegramPosts !== null) require __DIR__ . '/_telegram.tpl'; ?>
