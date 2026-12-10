<?php
/**
 * KPI Manager — Organisation structure (units and positions)
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_perm('structure');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'entity') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $parent = (int)($_POST['parent_id'] ?? 0) ?: null;
        $head = (int)($_POST['head_user_id'] ?? 0) ?: null;
        if ($parent === $id) $parent = null;
        if ($name !== '') {
            if ($id) q('UPDATE entities SET name = ?, code = ?, parent_id = ?, head_user_id = ? WHERE id = ?', [$name, trim((string)$_POST['code']) ?: null, $parent, $head, $id]);
            else q('INSERT INTO entities (name, code, parent_id, head_user_id) VALUES (?,?,?,?)', [$name, trim((string)$_POST['code']) ?: null, $parent, $head]);
            audit('entity_saved', $name);
            flash('success', t('Entité enregistrée.', 'Unit saved.'));
        }
    } elseif ($action === 'delete_entity') {
        $id = (int)$_POST['id'];
        if (val('SELECT COUNT(*) FROM users WHERE entity_id = ?', [$id]) || val('SELECT COUNT(*) FROM entities WHERE parent_id = ?', [$id])) {
            flash('danger', t('Cette entité contient des collaborateurs ou des sous-entités.', 'This unit contains employees or sub-units.'));
        } else { q('DELETE FROM entities WHERE id = ?', [$id]); flash('success', t('Entité supprimée.', 'Unit deleted.')); }
    } elseif ($action === 'position') {
        $id = (int)($_POST['id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        if ($title !== '') {
            if ($id) q('UPDATE positions SET title = ? WHERE id = ?', [$title, $id]);
            else q('INSERT INTO positions (title) VALUES (?)', [$title]);
            flash('success', t('Poste enregistré.', 'Position saved.'));
        }
    } elseif ($action === 'delete_position') {
        $id = (int)$_POST['id'];
        if (val('SELECT COUNT(*) FROM users WHERE position_id = ?', [$id])) flash('danger', t('Ce poste est attribué à des collaborateurs.', 'This position is assigned to employees.'));
        else { q('DELETE FROM positions WHERE id = ?', [$id]); flash('success', t('Poste supprimé.', 'Position deleted.')); }
    }
    redirect('admin/structure.php');
}

$entities = all('SELECT en.*, p.name parent, h.first_name h_first, h.last_name h_last, (SELECT COUNT(*) FROM users x WHERE x.entity_id = en.id AND x.is_active = 1) staff FROM entities en LEFT JOIN entities p ON p.id = en.parent_id LEFT JOIN users h ON h.id = en.head_user_id ORDER BY COALESCE(p.name, en.name), en.parent_id IS NOT NULL, en.name');
$positions = all('SELECT p.*, (SELECT COUNT(*) FROM users x WHERE x.position_id = p.id AND x.is_active = 1) staff FROM positions p ORDER BY title');
$heads = all("SELECT id, first_name, last_name FROM users WHERE is_active = 1 AND role IN ('superadmin','admin','director','manager') ORDER BY last_name");
$editE = isset($_GET['entity']) ? one('SELECT * FROM entities WHERE id = ?', [(int)$_GET['entity']]) : null;
$editP = isset($_GET['position']) ? one('SELECT * FROM positions WHERE id = ?', [(int)$_GET['position']]) : null;
$pageTitle = t('Entités & postes', 'Units & positions');
$activeNav = 'structure';
include ROOT_PATH . '/includes/header.php';
?>
<div class="row g-4">
  <div class="col-xl-7">
    <div class="card mb-4"><div class="card-header"><i class="bi bi-building me-1"></i><?= t('Entités (directions, départements, agences)', 'Units (divisions, departments, branches)') ?></div>
      <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th><?= t('Nom', 'Name') ?></th><th><?= t('Rattachée à', 'Parent') ?></th><th><?= t('Responsable', 'Head') ?></th><th class="text-end"><?= t('Effectif', 'Staff') ?></th><th></th></tr></thead>
      <tbody><?php foreach ($entities as $en): ?>
        <tr><td class="fw-semibold"><?= $en['parent_id'] ? '<span class="text-muted">↳ </span>' : '' ?><?= e($en['name']) ?> <?= $en['code'] ? '<span class="badge text-bg-light border">' . e($en['code']) . '</span>' : '' ?></td>
          <td class="small"><?= e($en['parent'] ?? '—') ?></td><td class="small"><?= $en['h_first'] ? e($en['h_first'] . ' ' . mb_strtoupper($en['h_last'])) : '—' ?></td><td class="text-end"><?= (int)$en['staff'] ?></td>
          <td class="text-end text-nowrap"><a class="btn btn-sm btn-light" href="?entity=<?= $en['id'] ?>"><i class="bi bi-pencil"></i></a>
            <form method="post" class="d-inline" data-confirm="<?= e(t('Supprimer cette entité ?', 'Delete this unit?')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete_entity"><input type="hidden" name="id" value="<?= $en['id'] ?>"><button class="btn btn-sm btn-light text-danger"><i class="bi bi-trash"></i></button></form></td></tr>
      <?php endforeach; ?></tbody></table></div></div>
    <form class="card" method="post"><div class="card-header"><?= $editE ? t('Modifier l\'entité', 'Edit unit') : t('Ajouter une entité', 'Add a unit') ?></div><div class="card-body row g-3">
      <?= csrf_field() ?><input type="hidden" name="action" value="entity"><input type="hidden" name="id" value="<?= (int)($editE['id'] ?? 0) ?>">
      <div class="col-md-5"><label class="form-label"><?= t('Nom', 'Name') ?></label><input class="form-control" name="name" value="<?= e($editE['name'] ?? '') ?>" required></div>
      <div class="col-md-2"><label class="form-label">Code</label><input class="form-control" name="code" value="<?= e($editE['code'] ?? '') ?>"></div>
      <div class="col-md-5"><label class="form-label"><?= t('Rattachée à', 'Parent unit') ?></label><select class="form-select" name="parent_id"><option value=""></option><?php foreach ($entities as $en): if ($editE && $en['id'] == $editE['id']) continue; ?><option value="<?= $en['id'] ?>" <?= ($editE['parent_id'] ?? null) == $en['id'] ? 'selected' : '' ?>><?= e($en['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label"><?= t('Responsable', 'Head') ?></label><select class="form-select" name="head_user_id"><option value=""></option><?php foreach ($heads as $h): ?><option value="<?= $h['id'] ?>" <?= ($editE['head_user_id'] ?? null) == $h['id'] ? 'selected' : '' ?>><?= e($h['last_name'] . ' ' . $h['first_name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6 d-flex align-items-end gap-2"><button class="btn btn-primary"><?= t('Enregistrer', 'Save') ?></button><?php if ($editE): ?><a class="btn btn-light" href="structure.php"><?= t('Annuler', 'Cancel') ?></a><?php endif; ?></div>
    </div></form>
  </div>
  <div class="col-xl-5">
    <div class="card mb-4"><div class="card-header"><i class="bi bi-person-badge me-1"></i><?= t('Postes', 'Positions') ?></div>
      <ul class="list-group list-group-flush"><?php foreach ($positions as $p): ?>
        <li class="list-group-item d-flex align-items-center justify-content-between"><span><?= e($p['title']) ?> <small class="text-muted">· <?= (int)$p['staff'] ?></small></span>
          <span class="text-nowrap"><a class="btn btn-sm btn-light" href="?position=<?= $p['id'] ?>"><i class="bi bi-pencil"></i></a>
          <form method="post" class="d-inline" data-confirm="<?= e(t('Supprimer ce poste ?', 'Delete this position?')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete_position"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="btn btn-sm btn-light text-danger"><i class="bi bi-trash"></i></button></form></span></li>
      <?php endforeach; ?></ul></div>
    <form class="card" method="post"><div class="card-body d-flex gap-2 align-items-end">
      <?= csrf_field() ?><input type="hidden" name="action" value="position"><input type="hidden" name="id" value="<?= (int)($editP['id'] ?? 0) ?>">
      <div class="flex-grow-1"><label class="form-label"><?= $editP ? t('Modifier le poste', 'Edit position') : t('Nouveau poste', 'New position') ?></label><input class="form-control" name="title" value="<?= e($editP['title'] ?? '') ?>" required></div>
      <button class="btn btn-primary"><?= t('Enregistrer', 'Save') ?></button>
    </div></form>
  </div>
</div>
<?php include ROOT_PATH . '/includes/footer.php'; ?>
