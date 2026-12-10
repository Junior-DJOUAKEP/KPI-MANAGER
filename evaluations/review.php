<?php
/**
 * KPI Manager — Evaluations waiting for my decision
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_perm('review_team');
$levels = (int)setting('validation_levels', '2');

$sql = "SELECT e.*, c.name campaign, u.first_name, u.last_name, en.name entity, p.title position
        FROM evaluations e JOIN campaigns c ON c.id = e.campaign_id JOIN users u ON u.id = e.user_id
        LEFT JOIN entities en ON en.id = u.entity_id LEFT JOIN positions p ON p.id = u.position_id
        WHERE e.user_id <> ? AND ((e.status = 'submitted' AND (e.manager_id = ?" . (in_array($u['role'], ['superadmin', 'admin'], true) ? " OR 1=1" : '') . "))";
$params = [$u['id'], $u['id']];
if (can('final_validate', $u) && $levels >= 2) {
    $sql .= " OR e.status = 'manager_approved'";
}
$sql .= ") ORDER BY e.submitted_at";
$rows = all($sql, $params);
$pageTitle = t('Évaluations à valider', 'Evaluations to review');
$activeNav = 'review';
include ROOT_PATH . '/includes/header.php';
?>
<div class="card">
  <?php if (!$rows): ?>
    <div class="empty-state"><i class="bi bi-check2-all"></i><?= t('Rien à valider pour le moment. Beau travail !', 'Nothing to review right now. Well done!') ?></div>
  <?php else: ?>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th><?= t('Collaborateur', 'Employee') ?></th><th><?= t('Campagne', 'Campaign') ?></th><th><?= t('Étape', 'Step') ?></th><th><?= t('Soumise le', 'Submitted on') ?></th><th class="text-end"><?= t('Score', 'Score') ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $rt = rating_for($r['total_score'] !== null ? (float)$r['total_score'] : null); ?>
      <tr>
        <td><div class="fw-semibold"><?= e($r['first_name'] . ' ' . mb_strtoupper($r['last_name'])) ?></div><div class="small text-muted"><?= e(($r['position'] ?? '') . ' · ' . ($r['entity'] ?? '')) ?></div></td>
        <td><?= e($r['campaign']) ?></td>
        <td><?= $r['status'] === 'submitted' ? '<span class="badge text-bg-primary">' . t('Avis du manager', 'Manager review') . '</span>' : '<span class="badge text-bg-info">' . t('Validation finale', 'Final validation') . '</span>' ?></td>
        <td><?= fmt_date($r['submitted_at'], true) ?></td>
        <td class="text-end"><?= $r['total_score'] !== null ? '<span class="score-pill" style="background:' . e($rt['color']) . '">' . fmt_num($r['total_score'], 1) . '</span>' : '—' ?></td>
        <td class="text-end"><a class="btn btn-sm btn-primary" href="view.php?id=<?= $r['id'] ?>"><?= t('Examiner', 'Review') ?> <i class="bi bi-arrow-right"></i></a></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>
<?php include ROOT_PATH . '/includes/footer.php'; ?>
