<?php
/**
 * KPI Manager — Evaluation campaigns (periods) and KPI sheet assignment
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_perm('campaigns');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $cid = (int)($_POST['id'] ?? 0);
    $camp = $cid ? one('SELECT * FROM campaigns WHERE id = ?', [$cid]) : null;

    if ($action === 'create') {
        $name = trim((string)($_POST['name'] ?? ''));
        $start = (string)($_POST['start_date'] ?? ''); $end = (string)($_POST['end_date'] ?? ''); $deadline = (string)($_POST['deadline'] ?? '');
        $period = in_array($_POST['period_type'] ?? '', ['monthly', 'quarterly', 'semiannual', 'annual'], true) ? $_POST['period_type'] : 'monthly';
        if ($name === '' || !strtotime($start) || !strtotime($end) || !strtotime($deadline) || $end < $start) {
            flash('danger', t('Vérifiez le nom et les dates de la campagne.', 'Check the campaign name and dates.'));
        } else {
            q("INSERT INTO campaigns (name, period_type, start_date, end_date, deadline, status, created_by) VALUES (?,?,?,?,?,'open',?)", [$name, $period, $start, $end, $deadline, $u['id']]);
            $cid = (int)db()->lastInsertId();
            audit('campaign_created', $name);
            flash('success', t('Campagne créée. Affectez maintenant les fiches KPI aux collaborateurs.', 'Campaign created. Now assign KPI sheets to employees.'));
            redirect('kpi/campaigns.php?id=' . $cid);
        }
    } elseif ($camp && $action === 'assign') {
        $tid = (int)($_POST['template_id'] ?? 0);
        $scope = (string)($_POST['scope'] ?? 'all');
        $where = "is_active = 1 AND role <> 'superadmin'";
        $params = [];
        if ($scope === 'entity') { $where .= ' AND entity_id = ?'; $params[] = (int)$_POST['entity_id']; }
        elseif ($scope === 'position') { $where .= ' AND position_id = ?'; $params[] = (int)$_POST['position_id']; }
        elseif ($scope === 'users') {
            $ids = array_map('intval', (array)($_POST['user_ids'] ?? []));
            $where .= ' AND id IN (' . (implode(',', $ids ?: [0])) . ')';
        }
        if (!val('SELECT id FROM kpi_templates WHERE id = ? AND is_active = 1', [$tid])) {
            flash('danger', t('Choisissez une fiche KPI active.', 'Choose an active KPI sheet.'));
        } else {
            $created = 0; $skipped = 0;
            foreach (all("SELECT id FROM users WHERE $where", $params) as $usr) {
                $eid = create_evaluation($cid, (int)$usr['id'], $tid);
                if ($eid) {
                    $created++;
                    notify((int)$usr['id'], sprintf(t('Nouvelle évaluation à remplir : %s (avant le %s)', 'New evaluation to fill in: %s (due %s)'), $camp['name'], fmt_date($camp['deadline'])), 'evaluations/fill.php?id=' . $eid);
                } else $skipped++;
            }
            audit('campaign_assigned', $camp['name'] . " : $created");
            flash('success', sprintf(t('%d évaluation(s) créée(s). %d collaborateur(s) avaient déjà une évaluation dans cette campagne.', '%d evaluation(s) created. %d employee(s) already had an evaluation in this campaign.'), $created, $skipped));
        }
        redirect('kpi/campaigns.php?id=' . $cid);
    } elseif ($camp && $action === 'status') {
        $new = $camp['status'] === 'open' ? 'closed' : 'open';
        q('UPDATE campaigns SET status = ? WHERE id = ?', [$new, $cid]);
        audit('campaign_' . $new, $camp['name']);
        flash('success', $new === 'closed' ? t('Campagne clôturée : la saisie est fermée.', 'Campaign closed: data entry is locked.') : t('Campagne rouverte.', 'Campaign reopened.'));
        redirect('kpi/campaigns.php?id=' . $cid);
    } elseif ($camp && $action === 'remind') {
        $n = 0;
        foreach (all("SELECT id, user_id FROM evaluations WHERE campaign_id = ? AND status IN ('draft','returned')", [$cid]) as $ev) {
            notify((int)$ev['user_id'], sprintf(t('Rappel : votre évaluation « %s » est à remplir avant le %s.', 'Reminder: your evaluation "%s" is due by %s.'), $camp['name'], fmt_date($camp['deadline'])), 'evaluations/fill.php?id=' . $ev['id']);
            $n++;
        }
        flash('success', sprintf(t('%d rappel(s) envoyé(s).', '%d reminder(s) sent.'), $n));
        redirect('kpi/campaigns.php?id=' . $cid);
    } elseif ($camp && $action === 'delete') {
        if (val("SELECT COUNT(*) FROM evaluations WHERE campaign_id = ? AND status <> 'draft'", [$cid])) {
            flash('danger', t('Impossible : des évaluations ont déjà été soumises. Clôturez la campagne à la place.', 'Not possible: evaluations have already been submitted. Close the campaign instead.'));
        } else {
            foreach (all('SELECT id FROM evaluations WHERE campaign_id = ?', [$cid]) as $ev) {
                q('DELETE FROM evaluation_items WHERE evaluation_id = ?', [$ev['id']]);
                q('DELETE FROM evaluation_history WHERE evaluation_id = ?', [$ev['id']]);
            }
            q('DELETE FROM evaluations WHERE campaign_id = ?', [$cid]);
            q('DELETE FROM campaigns WHERE id = ?', [$cid]);
            audit('campaign_deleted', $camp['name']);
            flash('success', t('Campagne supprimée.', 'Campaign deleted.'));
        }
        redirect('kpi/campaigns.php');
    } elseif ($camp && $action === 'remove_eval') {
        $eid = (int)($_POST['evaluation_id'] ?? 0);
        if (val("SELECT id FROM evaluations WHERE id = ? AND campaign_id = ? AND status = 'draft'", [$eid, $cid])) {
            foreach (all('SELECT stored_name FROM evidences WHERE evaluation_id = ?', [$eid]) as $f) @unlink(UPLOAD_PATH . basename($f['stored_name']));
            q('DELETE FROM evidences WHERE evaluation_id = ?', [$eid]);
            q('DELETE FROM evaluation_items WHERE evaluation_id = ?', [$eid]);
            q('DELETE FROM evaluation_history WHERE evaluation_id = ?', [$eid]);
            q('DELETE FROM evaluations WHERE id = ?', [$eid]);
            flash('success', t('Affectation retirée.', 'Assignment removed.'));
        }
        redirect('kpi/campaigns.php?id=' . $cid);
    }
    redirect('kpi/campaigns.php');
}

$detail = isset($_GET['id']) ? one('SELECT * FROM campaigns WHERE id = ?', [(int)$_GET['id']]) : null;
$pageTitle = $detail ? $detail['name'] : t('Campagnes d\'évaluation', 'Evaluation campaigns');
$activeNav = 'campaigns';
include ROOT_PATH . '/includes/header.php';

if (!$detail):
    $rows = all("SELECT c.*, COUNT(e.id) total, SUM(e.status = 'validated') validated, SUM(e.status IN ('draft','returned')) todo, AVG(CASE WHEN e.status='validated' THEN e.total_score END) avg_score
                 FROM campaigns c LEFT JOIN evaluations e ON e.campaign_id = c.id GROUP BY c.id ORDER BY c.start_date DESC");
    $start = date('Y-m-01'); $end = date('Y-m-t');
?>
<div class="page-actions"><p class="text-muted mb-0"><?= t('Une campagne correspond à une période évaluée (ex. « Évaluation janvier »). Vous y affectez les fiches KPI aux collaborateurs.', 'A campaign is an evaluated period (e.g. "January evaluation"). You assign KPI sheets to employees in it.') ?></p>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newCamp"><i class="bi bi-plus-lg"></i> <?= t('Nouvelle campagne', 'New campaign') ?></button></div>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th><?= t('Campagne', 'Campaign') ?></th><th><?= t('Période', 'Period') ?></th><th><?= t('Date limite', 'Deadline') ?></th><th><?= t('Statut', 'Status') ?></th><th style="min-width:180px"><?= t('Avancement', 'Progress') ?></th><th class="text-end"><?= t('Score moyen', 'Avg score') ?></th><th></th></tr></thead>
  <tbody><?php foreach ($rows as $r): $pct = $r['total'] ? round($r['validated'] / $r['total'] * 100) : 0; ?>
    <tr><td class="fw-semibold"><a class="text-decoration-none" href="?id=<?= $r['id'] ?>"><?= e($r['name']) ?></a><div class="small text-muted"><?= e(period_label($r['period_type'])) ?></div></td>
      <td class="small"><?= fmt_date($r['start_date']) ?> → <?= fmt_date($r['end_date']) ?></td><td class="small"><?= fmt_date($r['deadline']) ?></td>
      <td><?= $r['status'] === 'open' ? '<span class="badge text-bg-success">' . t('Ouverte', 'Open') . '</span>' : '<span class="badge text-bg-secondary">' . t('Clôturée', 'Closed') . '</span>' ?></td>
      <td><div class="d-flex justify-content-between small"><span><?= (int)$r['validated'] ?>/<?= (int)$r['total'] ?> <?= t('validées', 'validated') ?></span><span><?= $pct ?> %</span></div><div class="progress"><div class="progress-bar bg-success" style="width:<?= $pct ?>%"></div></div></td>
      <td class="text-end"><?= $r['avg_score'] !== null ? fmt_num($r['avg_score'], 1) : '—' ?></td>
      <td class="text-end"><a class="btn btn-sm btn-light" href="?id=<?= $r['id'] ?>"><i class="bi bi-gear"></i></a></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-calendar-range"></i><?= t('Aucune campagne.', 'No campaign.') ?></div></td></tr><?php endif; ?></tbody>
</table></div></div>

<div class="modal fade" id="newCamp" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="create">
  <div class="modal-header"><h5 class="modal-title"><?= t('Nouvelle campagne', 'New campaign') ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <div class="col-12"><label class="form-label"><?= t('Nom', 'Name') ?></label><input class="form-control" name="name" required placeholder="<?= e(t('Ex. Évaluation janvier 2027', 'e.g. January 2027 evaluation')) ?>"></div>
    <div class="col-12"><label class="form-label"><?= t('Périodicité', 'Frequency') ?></label><select class="form-select" name="period_type"><?php foreach (['monthly', 'quarterly', 'semiannual', 'annual'] as $p): ?><option value="<?= $p ?>"><?= e(period_label($p)) ?></option><?php endforeach; ?></select></div>
    <div class="col-6"><label class="form-label"><?= t('Début', 'Start') ?></label><input class="form-control" type="date" name="start_date" value="<?= $start ?>" required></div>
    <div class="col-6"><label class="form-label"><?= t('Fin', 'End') ?></label><input class="form-control" type="date" name="end_date" value="<?= $end ?>" required></div>
    <div class="col-12"><label class="form-label"><?= t('Date limite de saisie', 'Entry deadline') ?></label><input class="form-control" type="date" name="deadline" value="<?= date('Y-m-d', strtotime($end . ' +7 days')) ?>" required></div>
  </div>
  <div class="modal-footer"><button class="btn btn-primary"><?= t('Créer', 'Create') ?></button></div>
</form></div></div>
<?php else:
    $cid = (int)$detail['id'];
    $evals = all('SELECT e.id, e.status, e.total_score, u.first_name, u.last_name, en.name entity, t.name template FROM evaluations e JOIN users u ON u.id = e.user_id LEFT JOIN entities en ON en.id = u.entity_id JOIN kpi_templates t ON t.id = e.template_id WHERE e.campaign_id = ? ORDER BY en.name, u.last_name', [$cid]);
    $templates = all('SELECT id, name FROM kpi_templates WHERE is_active = 1 ORDER BY name');
    $entities = all('SELECT id, name FROM entities ORDER BY name');
    $positions = all('SELECT id, title FROM positions ORDER BY title');
    $people = all("SELECT u.id, u.first_name, u.last_name, en.name entity FROM users u LEFT JOIN entities en ON en.id = u.entity_id WHERE u.is_active = 1 AND u.role <> 'superadmin' AND u.id NOT IN (SELECT user_id FROM evaluations WHERE campaign_id = ?) ORDER BY u.last_name", [$cid]);
    $counts = array_count_values(array_column($evals, 'status'));
?>
<div class="page-actions">
  <a href="campaigns.php" class="btn btn-light btn-sm"><i class="bi bi-arrow-left"></i> <?= t('Campagnes', 'Campaigns') ?></a>
  <div class="d-flex gap-2">
    <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><button class="btn btn-sm btn-outline-primary" name="action" value="remind"><i class="bi bi-bell"></i> <?= t('Relancer les retardataires', 'Remind late employees') ?> (<?= ($counts['draft'] ?? 0) + ($counts['returned'] ?? 0) ?>)</button></form>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><button class="btn btn-sm <?= $detail['status'] === 'open' ? 'btn-outline-secondary' : 'btn-outline-success' ?>" name="action" value="status"><i class="bi bi-<?= $detail['status'] === 'open' ? 'lock' : 'unlock' ?>"></i> <?= $detail['status'] === 'open' ? t('Clôturer', 'Close') : t('Rouvrir', 'Reopen') ?></button></form>
    <form method="post" data-confirm="<?= e(t('Supprimer cette campagne et ses évaluations non soumises ?', 'Delete this campaign and its unsubmitted evaluations?')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><button class="btn btn-sm btn-outline-danger" name="action" value="delete"><i class="bi bi-trash"></i></button></form>
  </div>
</div>
<div class="row g-4">
  <div class="col-xl-4">
    <div class="card mb-4"><div class="card-body small">
      <div class="d-flex justify-content-between mb-1"><span class="text-muted"><?= t('Période', 'Period') ?></span><strong><?= fmt_date($detail['start_date']) ?> → <?= fmt_date($detail['end_date']) ?></strong></div>
      <div class="d-flex justify-content-between mb-1"><span class="text-muted"><?= t('Date limite', 'Deadline') ?></span><strong><?= fmt_date($detail['deadline']) ?></strong></div>
      <div class="d-flex justify-content-between mb-3"><span class="text-muted"><?= t('Statut', 'Status') ?></span><?= $detail['status'] === 'open' ? '<span class="badge text-bg-success">' . t('Ouverte', 'Open') . '</span>' : '<span class="badge text-bg-secondary">' . t('Clôturée', 'Closed') . '</span>' ?></div>
      <?php foreach (['draft', 'submitted', 'returned', 'manager_approved', 'validated'] as $s): ?><div class="d-flex justify-content-between mb-1"><?= status_badge($s) ?><strong><?= (int)($counts[$s] ?? 0) ?></strong></div><?php endforeach; ?>
    </div></div>
    <?php if ($detail['status'] === 'open'): ?>
    <form class="card" method="post"><div class="card-header"><i class="bi bi-person-plus me-1"></i><?= t('Affecter une fiche KPI', 'Assign a KPI sheet') ?></div><div class="card-body">
      <?= csrf_field() ?><input type="hidden" name="action" value="assign"><input type="hidden" name="id" value="<?= $cid ?>">
      <div class="mb-3"><label class="form-label"><?= t('Fiche KPI', 'KPI sheet') ?></label><select class="form-select" name="template_id" required><option value=""></option><?php foreach ($templates as $tp): ?><option value="<?= $tp['id'] ?>"><?= e($tp['name']) ?></option><?php endforeach; ?></select></div>
      <div class="mb-3"><label class="form-label"><?= t('À qui ?', 'To whom?') ?></label>
        <select class="form-select" name="scope" id="scope"><option value="entity"><?= t('Une entité', 'A unit') ?></option><option value="position"><?= t('Un poste', 'A position') ?></option><option value="users"><?= t('Des collaborateurs choisis', 'Selected employees') ?></option><option value="all"><?= t('Tous les collaborateurs', 'All employees') ?></option></select></div>
      <div class="mb-3 scope-box" data-scope="entity"><select class="form-select" name="entity_id"><?php foreach ($entities as $en): ?><option value="<?= $en['id'] ?>"><?= e($en['name']) ?></option><?php endforeach; ?></select></div>
      <div class="mb-3 scope-box" data-scope="position"><select class="form-select" name="position_id"><?php foreach ($positions as $p): ?><option value="<?= $p['id'] ?>"><?= e($p['title']) ?></option><?php endforeach; ?></select></div>
      <div class="mb-3 scope-box" data-scope="users"><select class="form-select" name="user_ids[]" multiple size="8"><?php foreach ($people as $p): ?><option value="<?= $p['id'] ?>"><?= e($p['last_name'] . ' ' . $p['first_name'] . ' — ' . ($p['entity'] ?? '')) ?></option><?php endforeach; ?></select><div class="form-text"><?= t('Ctrl + clic pour en choisir plusieurs.', 'Ctrl + click to select several.') ?></div></div>
      <button class="btn btn-primary w-100"><?= t('Créer les évaluations', 'Create evaluations') ?></button>
      <p class="small text-muted mt-2 mb-0"><?= t('Chaque collaborateur reçoit une notification. Les objectifs sont figés au moment de l\'affectation.', 'Each employee gets a notification. Targets are frozen at assignment time.') ?></p>
    </div></form>
    <?php endif; ?>
  </div>
  <div class="col-xl-8">
    <div class="card"><div class="card-header d-flex justify-content-between"><span><?= t('Collaborateurs évalués', 'Evaluated employees') ?> (<?= count($evals) ?>)</span><a class="small" href="<?= url('evaluations/index.php?campaign=' . $cid) ?>"><?= t('Suivi détaillé', 'Detailed tracking') ?></a></div>
      <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th><?= t('Collaborateur', 'Employee') ?></th><th><?= t('Fiche', 'Sheet') ?></th><th><?= t('Statut', 'Status') ?></th><th class="text-end"><?= t('Score', 'Score') ?></th><th></th></tr></thead>
      <tbody><?php foreach ($evals as $ev): ?>
        <tr><td><?= e($ev['first_name'] . ' ' . mb_strtoupper($ev['last_name'])) ?><div class="small text-muted"><?= e($ev['entity']) ?></div></td><td class="small"><?= e($ev['template']) ?></td><td><?= status_badge($ev['status']) ?></td><td class="text-end"><?= fmt_num($ev['total_score'], 1) ?></td>
          <td class="text-end text-nowrap"><a class="btn btn-sm btn-light" href="<?= url('evaluations/view.php?id=' . $ev['id']) ?>"><i class="bi bi-eye"></i></a>
            <?php if ($ev['status'] === 'draft'): ?><form method="post" class="d-inline" data-confirm="<?= e(t('Retirer ce collaborateur de la campagne ?', 'Remove this employee from the campaign?')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="evaluation_id" value="<?= $ev['id'] ?>"><button class="btn btn-sm btn-light text-danger" name="action" value="remove_eval"><i class="bi bi-x-lg"></i></button></form><?php endif; ?></td></tr>
      <?php endforeach; if (!$evals): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-people"></i><?= t('Personne n\'est encore affecté. Utilisez le formulaire « Affecter une fiche KPI ».', 'Nobody is assigned yet. Use the "Assign a KPI sheet" form.') ?></div></td></tr><?php endif; ?></tbody></table></div></div>
  </div>
</div>
<?php
$extraScripts = '<script>const sc=document.getElementById("scope");function s(){document.querySelectorAll(".scope-box").forEach(b=>b.style.display=b.dataset.scope===sc.value?"":"none");}if(sc){sc.addEventListener("change",s);s();}</script>';
endif;
include ROOT_PATH . '/includes/footer.php';
