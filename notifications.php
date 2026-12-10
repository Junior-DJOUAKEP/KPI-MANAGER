<?php
/**
 * KPI Manager — Notifications
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();

if (isset($_GET['open'])) {
    $n = one('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [(int)$_GET['open'], $u['id']]);
    if ($n) {
        q('UPDATE notifications SET is_read = 1 WHERE id = ?', [$n['id']]);
        redirect($n['link'] ?: 'notifications.php');
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$u['id']]);
    redirect('notifications.php');
}
$items = all('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100', [$u['id']]);
$pageTitle = t('Notifications', 'Notifications');
$activeNav = '';
include __DIR__ . '/includes/header.php';
?>
<div class="page-actions">
  <span class="text-muted"><?= count($items) ?> <?= t('notification(s)', 'notification(s)') ?></span>
  <form method="post"><?= csrf_field() ?><button class="btn btn-light btn-sm"><i class="bi bi-check2-all"></i> <?= t('Tout marquer comme lu', 'Mark all as read') ?></button></form>
</div>
<div class="card">
  <?php if (!$items): ?>
    <div class="empty-state"><i class="bi bi-bell-slash"></i><?= t('Aucune notification.', 'No notifications.') ?></div>
  <?php else: ?>
  <div class="list-group list-group-flush">
    <?php foreach ($items as $n): ?>
      <a class="list-group-item list-group-item-action d-flex gap-3 align-items-start<?= $n['is_read'] ? '' : ' fw-semibold' ?>" href="?open=<?= (int)$n['id'] ?>">
        <i class="bi bi-<?= $n['is_read'] ? 'envelope-open text-muted' : 'envelope-fill text-brand' ?> mt-1"></i>
        <div class="flex-grow-1"><?= e($n['message']) ?><div class="small text-muted fw-normal"><?= fmt_date($n['created_at'], true) ?></div></div>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
