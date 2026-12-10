<?php
/**
 * KPI Manager — Edit a KPI sheet and its indicators (formulas, targets, weights)
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_perm('templates');
$tid = (int)($_GET['id'] ?? 0);
$tpl = one('SELECT * FROM kpi_templates WHERE id = ?', [$tid]);
if (!$tpl) { flash('danger', t('Fiche introuvable.', 'Sheet not found.')); redirect('kpi/templates.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'sheet') {
        $period = in_array($_POST['period_type'] ?? '', ['monthly', 'quarterly', 'semiannual', 'annual'], true) ? $_POST['period_type'] : 'monthly';
        q('UPDATE kpi_templates SET name = ?, description = ?, period_type = ? WHERE id = ?', [trim((string)$_POST['name']) ?: $tpl['name'], trim((string)($_POST['description'] ?? '')) ?: null, $period, $tid]);
        flash('success', t('Fiche mise à jour.', 'Sheet updated.'));
    } elseif ($action === 'item') {
        $iid = (int)($_POST['item_id'] ?? 0);
        $type = in_array($_POST['measure_type'] ?? '', ['direct', 'formula', 'qualitative'], true) ? $_POST['measure_type'] : 'direct';
        $formula = trim((string)($_POST['formula'] ?? ''));
        $variables = trim((string)($_POST['variables'] ?? ''));
        $data = [
            'name' => trim((string)($_POST['name'] ?? '')),
            'description' => trim((string)($_POST['description'] ?? '')) ?: null,
            'unit' => trim((string)($_POST['unit'] ?? '')) ?: null,
            'measure_type' => $type,
            'formula' => $type === 'formula' ? $formula : null,
            'variables' => null,
            'target' => (float)str_replace([',', ' '], ['.', ''], (string)($_POST['target'] ?? '0')),
            'weight' => (float)str_replace(',', '.', (string)($_POST['weight'] ?? '0')),
            'direction' => ($_POST['direction'] ?? '') === 'lower' ? 'lower' : 'higher',
            'requires_evidence' => isset($_POST['requires_evidence']) ? 1 : 0,
        ];
        $err = null;
        if ($data['name'] === '') $err = t('Le nom du KPI est obligatoire.', 'KPI name is required.');
        elseif ($data['weight'] <= 0) $err = t('Le poids doit être supérieur à 0.', 'Weight must be greater than 0.');
        elseif ($type === 'qualitative') { $data['target'] = $data['target'] > 0 && $data['target'] <= 5 ? $data['target'] : 4; $data['unit'] = '/5'; }
        if (!$err && $type === 'formula') {
            if ($formula === '') $err = t('Saisissez la formule.', 'Enter the formula.');
            elseif ($fe = Formula::validate($formula)) $err = t('Formule invalide : ', 'Invalid formula: ') . $fe;
            else {
                // Keep labels typed by the user, add missing variables automatically
                $given = parse_variables($variables);
                $lines = [];
                foreach (Formula::variables($formula) as $code) $lines[] = $code . '|' . ($given[$code] ?? ucfirst($code));
                $data['variables'] = implode("\n", $lines);
            }
        }
        if ($err) { flash('danger', $err); redirect('kpi/template.php?id=' . $tid . ($iid ? '&edit=' . $iid : '')); }
        if ($iid && val('SELECT id FROM kpi_items WHERE id = ? AND template_id = ?', [$iid, $tid])) {
            $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
            q("UPDATE kpi_items SET $sets WHERE id = ?", [...array_values($data), $iid]);
            flash('success', t('Indicateur mis à jour.', 'Indicator updated.'));
        } else {
            $data['template_id'] = $tid;
            $data['sort_order'] = (int)val('SELECT COALESCE(MAX(sort_order),0)+1 FROM kpi_items WHERE template_id = ?', [$tid]);
            q('INSERT INTO kpi_items (' . implode(',', array_keys($data)) . ') VALUES (' . implode(',', array_fill(0, count($data), '?')) . ')', array_values($data));
            flash('success', t('Indicateur ajouté.', 'Indicator added.'));
        }
        audit('template_item_saved', $tpl['name'] . ' / ' . $data['name']);
    } elseif ($action === 'delete_item') {
        q('DELETE FROM kpi_items WHERE id = ? AND template_id = ?', [(int)$_POST['item_id'], $tid]);
        flash('success', t('Indicateur supprimé.', 'Indicator deleted.'));
    } elseif ($action === 'move') {
        $items = all('SELECT id FROM kpi_items WHERE template_id = ? ORDER BY sort_order, id', [$tid]);
        $ids = array_column($items, 'id');
        $pos = array_search((int)$_POST['item_id'], array_map('intval', $ids), true);
        $to = $pos + (($_POST['dir'] ?? '') === 'up' ? -1 : 1);
        if ($pos !== false && isset($ids[$to])) { [$ids[$pos], $ids[$to]] = [$ids[$to], $ids[$pos]]; }
        foreach ($ids as $i => $id) q('UPDATE kpi_items SET sort_order = ? WHERE id = ?', [$i, $id]);
    }
    redirect('kpi/template.php?id=' . $tid);
}

$items = all('SELECT * FROM kpi_items WHERE template_id = ? ORDER BY sort_order, id', [$tid]);
$totalWeight = array_sum(array_map(fn($i) => (float)$i['weight'], $items));
$edit = isset($_GET['edit']) ? one('SELECT * FROM kpi_items WHERE id = ? AND template_id = ?', [(int)$_GET['edit'], $tid]) : null;
$f = $edit ?: ['id' => 0, 'name' => '', 'description' => '', 'unit' => '', 'measure_type' => 'direct', 'formula' => '', 'variables' => '', 'target' => '', 'weight' => max(0, 100 - $totalWeight) ?: 10, 'direction' => 'higher', 'requires_evidence' => 0];
$pageTitle = $tpl['name'];
$activeNav = 'templates';
include ROOT_PATH . '/includes/header.php';
?>
<div class="page-actions"><a href="templates.php" class="btn btn-light btn-sm"><i class="bi bi-arrow-left"></i> <?= t('Fiches KPI', 'KPI sheets') ?></a>
  <span class="badge fs-6 <?= abs($totalWeight - 100) < 0.01 ? 'text-bg-success' : 'text-bg-warning' ?>"><?= t('Total des poids', 'Total weight') ?> : <?= fmt_num($totalWeight, 0) ?> / 100</span></div>
<?php if (abs($totalWeight - 100) >= 0.01 && $items): ?><div class="alert alert-warning py-2 small"><i class="bi bi-info-circle"></i> <?= t('Conseil : faites en sorte que la somme des poids fasse 100. Sinon, les scores sont recalculés proportionnellement.', 'Tip: make the weights add up to 100. Otherwise scores are scaled proportionally.') ?></div><?php endif; ?>
<div class="row g-4">
  <div class="col-xl-7">
    <div class="card mb-4"><div class="card-header"><?= t('Indicateurs', 'Indicators') ?> (<?= count($items) ?>)</div>
      <?php if (!$items): ?><div class="empty-state"><i class="bi bi-bullseye"></i><?= t('Ajoutez le premier indicateur avec le formulaire.', 'Add the first indicator with the form.') ?></div><?php else: ?>
      <ul class="list-group list-group-flush">
        <?php foreach ($items as $i => $it): ?>
          <li class="list-group-item<?= $edit && $edit['id'] == $it['id'] ? ' bg-primary-subtle' : '' ?>">
            <div class="d-flex gap-3">
              <div class="d-flex flex-column">
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="move"><input type="hidden" name="item_id" value="<?= $it['id'] ?>"><button class="btn btn-link btn-sm p-0" name="dir" value="up" <?= $i === 0 ? 'disabled' : '' ?>><i class="bi bi-chevron-up"></i></button><button class="btn btn-link btn-sm p-0 d-block" name="dir" value="down" <?= $i === count($items) - 1 ? 'disabled' : '' ?>><i class="bi bi-chevron-down"></i></button></form>
              </div>
              <div class="flex-grow-1">
                <div class="fw-semibold"><?= e($it['name']) ?> <?php if ($it['requires_evidence']): ?><i class="bi bi-paperclip text-muted" title="<?= e(t('Justificatif requis', 'Evidence required')) ?>"></i><?php endif; ?></div>
                <div class="small text-muted"><?= e(measure_label($it['measure_type'])) ?><?= $it['measure_type'] === 'formula' ? ' · <code>' . e($it['formula']) . '</code>' : '' ?></div>
                <div class="small"><?= t('Objectif', 'Target') ?> <strong><?= fmt_num($it['target'], $it['target'] == floor((float)$it['target']) ? 0 : 2) ?> <?= e($it['unit']) ?></strong> · <?= $it['direction'] === 'lower' ? '↓ ' . t('plus bas = mieux', 'lower is better') : '↑ ' . t('plus haut = mieux', 'higher is better') ?></div>
              </div>
              <div class="text-end"><span class="badge bg-brand-soft fs-6"><?= fmt_num($it['weight'], 0) ?></span>
                <div class="mt-2 d-flex gap-1 justify-content-end"><a class="btn btn-sm btn-light" href="?id=<?= $tid ?>&edit=<?= $it['id'] ?>#form"><i class="bi bi-pencil"></i></a>
                  <form method="post" data-confirm="<?= e(t('Supprimer cet indicateur ?', 'Delete this indicator?')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete_item"><input type="hidden" name="item_id" value="<?= $it['id'] ?>"><button class="btn btn-sm btn-light text-danger"><i class="bi bi-trash"></i></button></form></div></div>
            </div>
          </li>
        <?php endforeach; ?>
      </ul><?php endif; ?>
    </div>
    <form class="card" method="post"><div class="card-header"><?= t('Informations de la fiche', 'Sheet details') ?></div><div class="card-body row g-3">
      <?= csrf_field() ?><input type="hidden" name="action" value="sheet">
      <div class="col-md-8"><label class="form-label"><?= t('Nom', 'Name') ?></label><input class="form-control" name="name" value="<?= e($tpl['name']) ?>" required></div>
      <div class="col-md-4"><label class="form-label"><?= t('Périodicité', 'Frequency') ?></label><select class="form-select" name="period_type"><?php foreach (['monthly', 'quarterly', 'semiannual', 'annual'] as $p): ?><option value="<?= $p ?>" <?= $p === $tpl['period_type'] ? 'selected' : '' ?>><?= e(period_label($p)) ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><label class="form-label"><?= t('Description', 'Description') ?></label><textarea class="form-control" name="description" rows="2"><?= e($tpl['description']) ?></textarea></div>
      <div class="col-12"><button class="btn btn-light"><?= t('Enregistrer', 'Save') ?></button></div>
    </div></form>
  </div>
  <div class="col-xl-5">
    <form class="card position-sticky" style="top:80px" method="post" id="form">
      <div class="card-header"><?= $edit ? t('Modifier l\'indicateur', 'Edit indicator') : t('Ajouter un indicateur', 'Add an indicator') ?></div>
      <div class="card-body">
        <?= csrf_field() ?><input type="hidden" name="action" value="item"><input type="hidden" name="item_id" value="<?= (int)$f['id'] ?>">
        <div class="mb-3"><label class="form-label"><?= t('Nom du KPI', 'KPI name') ?></label><input class="form-control" name="name" value="<?= e($f['name']) ?>" required></div>
        <div class="mb-3"><label class="form-label"><?= t('Description / mode de calcul', 'Description / how it is measured') ?></label><input class="form-control" name="description" value="<?= e($f['description']) ?>"></div>
        <div class="mb-3"><label class="form-label"><?= t('Type de mesure', 'Measure type') ?></label>
          <select class="form-select" name="measure_type" id="mtype"><?php foreach (['direct', 'formula', 'qualitative'] as $m): ?><option value="<?= $m ?>" <?= $m === $f['measure_type'] ? 'selected' : '' ?>><?= e(measure_label($m)) ?></option><?php endforeach; ?></select></div>
        <div id="formulaBox" class="mb-3 p-3 rounded bg-light border">
          <label class="form-label"><?= t('Formule', 'Formula') ?></label>
          <input class="form-control font-monospace" name="formula" value="<?= e($f['formula']) ?>" placeholder="resolus / recus * 100">
          <div class="form-text"><?= t('Opérateurs : + - * / ( ) et min(), max(), abs(), round(). Les noms utilisés deviennent les champs à saisir.', 'Operators: + - * / ( ) and min(), max(), abs(), round(). Names used become the input fields.') ?></div>
          <label class="form-label mt-2"><?= t('Libellés des champs (un par ligne : code|libellé)', 'Field labels (one per line: code|label)') ?></label>
          <textarea class="form-control font-monospace small" name="variables" rows="2" placeholder="resolus|Tickets résolus&#10;recus|Tickets reçus"><?= e($f['variables']) ?></textarea>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-5"><label class="form-label"><?= t('Objectif', 'Target') ?></label><input class="form-control" name="target" value="<?= e((string)$f['target']) ?>" required></div>
          <div class="col-3"><label class="form-label"><?= t('Unité', 'Unit') ?></label><input class="form-control" name="unit" value="<?= e($f['unit']) ?>" placeholder="%"></div>
          <div class="col-4"><label class="form-label"><?= t('Poids', 'Weight') ?></label><input class="form-control" name="weight" value="<?= e((string)(float)$f['weight']) ?>" required></div>
        </div>
        <div class="mb-3"><label class="form-label"><?= t('Sens', 'Direction') ?></label>
          <select class="form-select" name="direction"><option value="higher" <?= $f['direction'] === 'higher' ? 'selected' : '' ?>>↑ <?= t('Plus haut = mieux (ventes, taux…)', 'Higher is better (sales, rates…)') ?></option><option value="lower" <?= $f['direction'] === 'lower' ? 'selected' : '' ?>>↓ <?= t('Plus bas = mieux (délais, erreurs, coûts…)', 'Lower is better (delays, errors, costs…)') ?></option></select></div>
        <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="requires_evidence" id="req" <?= $f['requires_evidence'] ? 'checked' : '' ?>><label class="form-check-label" for="req"><?= t('Pièce justificative obligatoire', 'Supporting document required') ?></label></div>
        <div class="d-flex gap-2"><button class="btn btn-primary flex-grow-1"><?= $edit ? t('Mettre à jour', 'Update') : t('Ajouter', 'Add') ?></button><?php if ($edit): ?><a class="btn btn-light" href="?id=<?= $tid ?>"><?= t('Annuler', 'Cancel') ?></a><?php endif; ?></div>
      </div>
    </form>
  </div>
</div>
<?php
$extraScripts = '<script>const mt=document.getElementById("mtype"),fb=document.getElementById("formulaBox");function sync(){fb.style.display=mt.value==="formula"?"":"none";}mt.addEventListener("change",sync);sync();</script>';
include ROOT_PATH . '/includes/footer.php';
