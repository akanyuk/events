<?php
/** @var array $telegramPosts */
$statusClasses = ['sent' => 'label-success', 'failed' => 'label-danger', 'pending' => 'label-info'];
?>
<h2><?php echo $monitorLang['telegram posts'] ?></h2>
<?php if (!$telegramPosts): ?>
    <div class="alert alert-info"><?php echo $monitorLang['no posts'] ?></div>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-condensed table-striped">
            <thead>
            <tr>
                <th><?php echo $monitorLang['event'] ?></th>
                <th><?php echo $monitorLang['competition'] ?></th>
                <th><?php echo $monitorLang['kind'] ?></th>
                <th><?php echo $monitorLang['status'] ?></th>
                <th><?php echo $monitorLang['created'] ?></th>
                <th><?php echo $monitorLang['sent'] ?></th>
                <th><?php echo $monitorLang['message'] ?></th>
                <th><?php echo $monitorLang['error'] ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($telegramPosts as $post): ?>
                <tr>
                    <td><?php echo $h($post['event_title'] ?? '') ?></td>
                    <td><?php echo $h($post['competition_title'] ?? '') ?></td>
                    <td><?php echo $h($post['kind']) ?></td>
                    <td><span class="label <?php echo $statusClasses[$post['status']] ?? 'label-default' ?>"><?php echo $h($post['status']) ?></span></td>
                    <td><?php echo $post['created_at'] > 0 ? date('d.m.Y H:i', (int) $post['created_at']) : '-' ?></td>
                    <td><?php echo $post['sent_at'] > 0 ? date('d.m.Y H:i', (int) $post['sent_at']) : '-' ?></td>
                    <td><?php echo $post['message_id'] ? (int) $post['message_id'] : '-' ?></td>
                    <td><?php echo $h(mb_substr((string) ($post['error'] ?? ''), 0, 200)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
