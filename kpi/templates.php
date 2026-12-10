<?php
/**
 * KPI Manager — KPI sheets (list, create, duplicate, archive)
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_perm('templates');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $name = trim((string)($_POST['name'] ?? ''));
        $period = in_array($_POST['period_type'] ?? '', ['monthly', 'quarterly', 'semiannual', 'annual'], true) ? $_POST['period_type'] : 'monthly';
        if ($name === '') { flash('danger', t('Le nom est obligatoire.', 'Name is required.')); redirect('kpi/templates.php'); }
        q('INSERT INTO kpi_templates (name, description, period_type, created_by) VALUES (?,?,?,?)', [$name, trim((string)($_POST['description'] ?? '')) ?: null, $period, $u['id']]);
        $tid = (int)db()->lastInsertId();
        audit('template_created', $name);
        flash('success', t('Fiche créée. Ajoutez maintenant ses indicateurs.', 'Sheet created. Now add its indicators.'));
        redirect('kpi/template.php?id=' . $tid);
    }
    $tid = (int)($_POST['id'] ?? 0);
    $tpl = one('SELECT * FROM kpi_templates WHERE id = ?', [$tid]);
    if ($tpl && $action === 'duplicate') {
        q('INSERT INTO kpi_templates (name, description, period_type, created_by) VALUES (?,?,?,?)', [$tpl['name'] . ' (' . t('copie', 'copy') . ')', $tpl['description'], $tpl['period_type'], $u['id']]);
        $new = (int)db()->lastInsertId();
        q('INSERT INTO kpi_items (template_id, name, description, unit, measure_type, formula, variables, target, weight, direction, requires_evidence, sort_order)
           SELECT ?, name, description, unit, measure_type, formula, variables, target, weight, direction, requires_evidence, sort_order FROM kpi_items WHERE template_id = ?', [$new, $tid]);
        audit('template_duplicated', $tpl['name']);
        flash('success', t('Fiche dupliquée.', 'Sheet duplicated.'));
        redirect('kpi/template.php?id=' . $new);
    }
    if ($tpl && $action === 'toggle') {
        q('UPDATE kpi_templates SET is_active = 1 - is_active WHERE id = ?', [$tid]);
        flash('success', $tpl['is_active'] ? t('Fiche archivée.', 'Sheet archived.') : t('Fiche réactivée.', 'Sheet reactivated.'));
    }
    if ($tpl && $action === 'delete') {
        if (val('SELECT COUNT(*) FROM evaluations WHERE template_id = ?', [$tid])) {
            flash('danger', t('Cette fiche est utilisée par des évaluations : archivez-la plutôt.', 'This sheet is used by evaluations: archive it instead.'));
        } else {
            q('DELETE FROM kpi_items WHERE template_id = ?', [$tid]);
            q('DELETE FROM kpi_templates WHERE id = ?', [$tid]);
            audit('template_deleted', $tpl['name']);
            flash('success', t('Fiche supprimée.', 'Sheet deleted.'));
        }
    }
    redirect('kpi/templates.php');
}

$rows = all('SELECT t.*, COUNT(i.id) nb, COALESCE(SUM(i.weight),0) weights,
             (SELECT COUNT(*) FROM evaluations e WHERE e.template_id = t.id) used
             FROM kpi_templates t LEFT JOIN kpi_items i ON i.template_id = t.id GROUP BY t.id ORDER BY t.is_active DESC, t.name');
$pageTitle = t('Fiches KPI', 'KPI sheets');
$activeNav = 'templates';
include ROOT_PATH . '/includes/header.php';
?>
<div class="page-actions">
  <p class="text-muted mb-0"><?= t('Une fiche regroupe les indicateurs d\'un poste ou d\'une équipe, avec leurs objectifs, formules et pondérations.', 'A sheet groups the indicators of a position or team, with their targets, formulas and weights.') ?></p>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newTpl"><i class="bi bi-plus-lg"></i> <?= t('Nouvelle fiche', 'New sheet') ?></button>
</div>
<div class="row g-3">
  <?php foreach ($rows as $r): ?>
  <div class="col-md-6 col-xl-4">
    <div class="card h-100<?= $r['is_active'] ? '' : ' opacity-75' ?>"><div class="card-body d-flex flex-column">
      <div class="d-flex justify-content-between align-items-start mb-2">
        <h3 class="h6 mb-0"><a class="text-decoration-none" href="template.php?id=<?= $r['id'] ?>"><?= e($r['name']) ?></a></h3>
        <?php if (!$r['is_active']): ?><span class="badge text-bg-secondary"><?= t('Archivée', 'Archived') ?></span><?php endif; ?>
      </div>
      <p class="small text-muted flex-grow-1"><?= e($r['description'] ?: '—') ?></p>
      <div class="d-flex flex-wrap gap-2 small mb-3">
        <span class="badge bg-brand-soft"><?= e(period_label($r['period_type'])) ?></span>
        <span class="badge text-bg-light border"><?= (int)$r['nb'] ?> KPI</span>
        <span class="badge <?= abs((float)$r['weights'] - 100) < 0.01 ? 'text-bg-success' : 'text-bg-warning' ?>"><?= t('Poids', 'Weights') ?> <?= fmt_num($r['weights'], 0) ?>/100</span>
        <span class="badge text-bg-light border"><?= (int)$r['used'] ?> <?= t('évaluations', 'evaluations') ?></span>
      </div>
      <div class="d-flex gap-2">
        <a class="btn btn-sm btn-outline-primary" href="template.php?id=<?= $r['id'] ?>"><i class="bi bi-pencil"></i> <?= t('Modifier', 'Edit') ?></a>
        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-light" name="action" value="duplicate" title="<?= e(t('Dupliquer', 'Duplicate')) ?>"><i class="bi bi-copy"></i></button></form>
        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-light" name="action" value="toggle" title="<?= e($r['is_active'] ? t('Archiver', 'Archive') : t('Réactiver', 'Reactivate')) ?>"><i class="bi bi-<?= $r['is_active'] ? 'archive' : 'arrow-counterclockwise' ?>"></i></button></form>
        <?php if (!$r['used']): ?><form method="post" class="d-inline ms-auto" data-confirm="<?= e(t('Supprimer définitivement cette fiche ?', 'Permanently delete this sheet?')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-outline-danger" name="action" value="delete"><i class="bi bi-trash"></i></button></form><?php endif; ?>
      </div>
    </div></div>
  </div>
  <?php endforeach; if (!$rows): ?><div class="col-12"><div class="card"><div class="empty-state"><i class="bi bi-diagram-3"></i><?= t('Aucune fiche. Créez la première !', 'No sheet yet. Create the first one!') ?></div></div></div><?php endif; ?>
</div>

<div class="modal fade" id="newTpl" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="create">
  <div class="modal-header"><h5 class="modal-title"><?= t('Nouvelle fiche KPI', 'New KPI sheet') ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <div class="mb-3"><label class="form-label"><?= t('Nom', 'Name') ?></label><input class="form-control" name="name" required placeholder="<?= e(t('Ex. Fiche Commercial terrain', 'e.g. Field sales sheet')) ?>"></div>
    <div class="mb-3"><label class="form-label"><?= t('Périodicité', 'Frequency') ?></label><select class="form-select" name="period_type"><?php foreach (['monthly', 'quarterly', 'semiannual', 'annual'] as $p): ?><option value="<?= $p ?>"><?= e(period_label($p)) ?></option><?php endforeach; ?></select></div>
    <div><label class="form-label"><?= t('Description', 'Description') ?></label><textarea class="form-control" name="description" rows="2"></textarea></div>
  </div>
  <div class="modal-footer"><button class="btn btn-primary"><?= t('Créer', 'Create') ?></button></div>
</form></div></div>
<?php include ROOT_PATH . '/includes/footer.php'; ?>
