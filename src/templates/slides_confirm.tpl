<h1>Eventslides2</h1>
<p><?= htmlspecialchars($username) ?> → <?= htmlspecialchars(parse_url($callback, PHP_URL_HOST)) ?></p>
<form method="post" action="/slides_sso">
    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
    <?php if ($eventTitle !== ''): ?>
        <p><?= htmlspecialchars($eventTitle) ?></p>
        <p><?= htmlspecialchars($labels['slides grant']) ?></p>
        <button class="btn btn-primary" name="confirm" value="1"><?= htmlspecialchars($labels['slides allow']) ?></button>
    <?php else: ?>
        <p class="alert alert-warning"><?= htmlspecialchars($labels['slides denied']) ?></p>
    <?php endif; ?>
    <button class="btn btn-secondary" name="switch" value="1"><?= htmlspecialchars($labels['slides switch']) ?></button>
</form>
