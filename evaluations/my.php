<?php
/**
 * KPI Manager — My evaluations
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login();
$rows = all('SELECT e.*, c.name campaign, c.deadline, c.status campaign_status, t.name template
             FROM evaluations e JOIN campaigns c ON c.id = e.campaign_id JOIN kpi_templates t ON t.id = e.template_id
             WHERE e.user_id = ? ORDER BY c.start_date DESC', [$u['id']]);
$pageTitle = t('Mes évaluations', 'My evaluations');
$activeNav = 'my';
include ROOT_PATH . '/includes/header.php';
?>
<div class="card">
  <?php if (!$rows): ?>
    <div class="empty-state"><i class="bi bi-clipboard"></i><?= t("Aucune évaluation ne vous a encore été affectée. Elle apparaîtra ici à l'ouverture de la prochaine campagne.", 'No evaluation has been assigned to you yet. It will appear here when the next campaign opens.') ?></div>
  <?php else: ?>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th><?= t('Campagne', 'Campaign') ?></th><th><?= t('Fiche KPI', 'KPI sheet') ?></th><th><?= t('Date limite', 'Deadline') ?></th><th><?= t('Statut', 'Status') ?></th><th class="text-end"><?= t('Score', 'Score') ?></th><th><?= t('Appréciation', 'Rating') ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $rt = rating_for($r['total_score'] !== null ? (float)$r['total_score'] : null);
        $editable = in_array($r['status'], ['draft', 'returned'], true) && $r['campaign_status'] === 'open'; ?>
      <tr>
        <td class="fw-semibold"><?= e($r['campaign']) ?><div class="small text-muted"><?= e($r['reference']) ?></div></td>
        <td><?= e($r['template']) ?></td>
        <td><?= fmt_date($r['deadline']) ?><?php if ($editable && $r['deadline'] < date('Y-m-d')): ?> <span class="badge text-bg-danger"><?= t('En retard', 'Late') ?></span><?php endif; ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td class="text-end"><?= $r['total_score'] !== null ? '<span class="score-pill" style="background:' . e($rt['color']) . '">' . fmt_num($r['total_score'], 1) . '</span>' : '—' ?></td>
        <td><?= e($r['status'] === 'validated' ? $rt['label'] : '—') ?></td>
        <td class="text-end text-nowrap">
          <?php if ($editable): ?><a class="btn btn-sm btn-primary" href="fill.php?id=<?= $r['id'] ?>"><i class="bi bi-pencil-square"></i> <?= t('Remplir', 'Fill in') ?></a><?php endif; ?>
          <a class="btn btn-sm btn-light" href="view.php?id=<?= $r['id'] ?>"><i class="bi bi-eye"></i></a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>
<?php include ROOT_PATH . '/includes/footer.php'; ?>
