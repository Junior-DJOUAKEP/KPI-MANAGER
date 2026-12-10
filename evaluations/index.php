<?php
/**
 * KPI Manager — Evaluation tracking (filters + CSV/Excel export)
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_perm('review_team');

$campaigns = all('SELECT id, name, status FROM campaigns ORDER BY start_date DESC');
$cid = isset($_GET['campaign']) ? (int)$_GET['campaign'] : (int)($campaigns[0]['id'] ?? 0);
$entityId = (int)($_GET['entity'] ?? 0);
$status = (string)($_GET['status'] ?? '');
$search = trim((string)($_GET['q'] ?? ''));

$where = ['e.campaign_id = ?', visibility_sql($u, 'e.user_id')];
$params = [$cid];
if ($entityId) { $where[] = 'u.entity_id = ?'; $params[] = $entityId; }
if ($status && in_array($status, ['draft', 'submitted', 'returned', 'manager_approved', 'validated'], true)) { $where[] = 'e.status = ?'; $params[] = $status; }
if ($search !== '') { $where[] = '(u.first_name LIKE ? OR u.last_name LIKE ? OR u.employee_code LIKE ?)'; array_push($params, "%$search%", "%$search%", "%$search%"); }
$rows = all('SELECT e.*, u.first_name, u.last_name, u.employee_code, en.name entity, p.title position, m.first_name m_first, m.last_name m_last
             FROM evaluations e JOIN users u ON u.id = e.user_id LEFT JOIN entities en ON en.id = u.entity_id LEFT JOIN positions p ON p.id = u.position_id LEFT JOIN users m ON m.id = e.manager_id
             WHERE ' . implode(' AND ', $where) . ' ORDER BY en.name, u.last_name', $params);

if (isset($_GET['export']) && can('export', $u)) {
    $camp = one('SELECT name FROM campaigns WHERE id = ?', [$cid]);
    audit('export_evaluations', $camp['name'] ?? '');
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="evaluations_' . preg_replace('/[^A-Za-z0-9]+/', '_', $camp['name'] ?? 'export') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
    fputcsv($out, [t('Référence', 'Reference'), t('Matricule', 'Employee ID'), t('Nom', 'Name'), t('Entité', 'Unit'), t('Poste', 'Position'), 'Manager', t('Statut', 'Status'), t('Score', 'Score'), t('Appréciation', 'Rating'), t('Soumise le', 'Submitted'), t('Validée le', 'Validated')], ';');
    foreach ($rows as $r) {
        $rt = rating_for($r['total_score'] !== null ? (float)$r['total_score'] : null);
        fputcsv($out, [$r['reference'], $r['employee_code'], $r['first_name'] . ' ' . mb_strtoupper($r['last_name']), $r['entity'], $r['position'],
            $r['m_first'] ? $r['m_first'] . ' ' . mb_strtoupper($r['m_last']) : '', status_label($r['status'])[0],
            $r['total_score'] !== null ? str_replace('.', lang() === 'en' ? '.' : ',', (string)$r['total_score']) : '', $r['total_score'] !== null ? $rt['label'] : '',
            $r['submitted_at'] ? fmt_date($r['submitted_at']) : '', $r['validated_at'] ? fmt_date($r['validated_at']) : ''], ';');
    }
    fclose($out);
    exit;
}

$entities = all('SELECT id, name FROM entities ORDER BY name');
$pageTitle = t('Suivi des évaluations', 'Evaluation tracking');
$activeNav = 'evaluations';
include ROOT_PATH . '/includes/header.php';
?>
<form class="card mb-3" method="get"><div class="card-body row g-2 align-items-end">
  <div class="col-md-3"><label class="form-label small"><?= t('Campagne', 'Campaign') ?></label><select class="form-select" name="campaign" onchange="this.form.submit()">
    <?php foreach ($campaigns as $c): ?><option value="<?= $c['id'] ?>" <?= $c['id'] == $cid ? 'selected' : '' ?>><?= e($c['name']) ?><?= $c['status'] === 'open' ? ' ●' : '' ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small"><?= t('Entité', 'Unit') ?></label><select class="form-select" name="entity"><option value="0"><?= t('Toutes', 'All') ?></option>
    <?php foreach ($entities as $en): ?><option value="<?= $en['id'] ?>" <?= $en['id'] == $entityId ? 'selected' : '' ?>><?= e($en['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small"><?= t('Statut', 'Status') ?></label><select class="form-select" name="status"><option value=""><?= t('Tous', 'All') ?></option>
    <?php foreach (['draft', 'submitted', 'returned', 'manager_approved', 'validated'] as $s): ?><option value="<?= $s ?>" <?= $s === $status ? 'selected' : '' ?>><?= e(status_label($s)[0]) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label small"><?= t('Recherche', 'Search') ?></label><input class="form-control" name="q" value="<?= e($search) ?>" placeholder="<?= e(t('Nom ou matricule', 'Name or employee ID')) ?>"></div>
  <div class="col-md-2 d-flex gap-2"><button class="btn btn-primary flex-grow-1"><i class="bi bi-funnel"></i></button>
    <?php if (can('export')): ?><a class="btn btn-outline-success" title="Excel / CSV" href="?<?= e(http_build_query(array_merge($_GET, ['campaign' => $cid, 'export' => 1]))) ?>"><i class="bi bi-file-earmark-excel"></i></a><?php endif; ?></div>
</div></form>
<div class="card">
  <?php if (!$rows): ?><div class="empty-state"><i class="bi bi-search"></i><?= t('Aucune évaluation pour ces critères.', 'No evaluation matches these filters.') ?></div><?php else: ?>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th><?= t('Collaborateur', 'Employee') ?></th><th><?= t('Entité', 'Unit') ?></th><th>Manager</th><th><?= t('Statut', 'Status') ?></th><th class="text-end"><?= t('Score', 'Score') ?></th><th><?= t('Appréciation', 'Rating') ?></th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): $rt = rating_for($r['total_score'] !== null ? (float)$r['total_score'] : null); ?>
      <tr><td><div class="fw-semibold"><?= e($r['first_name'] . ' ' . mb_strtoupper($r['last_name'])) ?></div><div class="small text-muted"><?= e($r['employee_code'] . ' · ' . ($r['position'] ?? '')) ?></div></td>
        <td><?= e($r['entity'] ?? '—') ?></td><td class="small"><?= $r['m_first'] ? e($r['m_first'] . ' ' . mb_strtoupper($r['m_last'])) : '—' ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td class="text-end"><?= $r['total_score'] !== null ? '<span class="score-pill" style="background:' . e($rt['color']) . '">' . fmt_num($r['total_score'], 1) . '</span>' : '—' ?></td>
        <td class="small"><?= $r['status'] === 'validated' ? e($rt['label']) : '—' ?></td>
        <td class="text-end"><a class="btn btn-sm btn-light" href="view.php?id=<?= $r['id'] ?>"><i class="bi bi-eye"></i></a></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <div class="card-body border-top small text-muted"><?= count($rows) ?> <?= t('évaluation(s)', 'evaluation(s)') ?></div>
  <?php endif; ?>
</div>
<?php include ROOT_PATH . '/includes/footer.php'; ?>
