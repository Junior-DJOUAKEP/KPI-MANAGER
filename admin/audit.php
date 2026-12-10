<?php
/**
 * KPI Manager — Audit log (super administrator only)
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_perm('audit');
$fa = trim((string)($_GET['action'] ?? '')); $fu = (int)($_GET['user'] ?? 0);
$from = (string)($_GET['from'] ?? date('Y-m-d', strtotime('-30 days'))); $to = (string)($_GET['to'] ?? date('Y-m-d'));
$where = ['a.created_at BETWEEN ? AND ?']; $params = [$from . ' 00:00:00', $to . ' 23:59:59'];
if ($fa !== '') { $where[] = 'a.action = ?'; $params[] = $fa; }
if ($fu) { $where[] = 'a.user_id = ?'; $params[] = $fu; }
$rows = all('SELECT a.*, u.first_name, u.last_name, u.email FROM audit_log a LEFT JOIN users u ON u.id = a.user_id WHERE ' . implode(' AND ', $where) . ' ORDER BY a.id DESC LIMIT 1000', $params);
if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="audit_' . $from . '_' . $to . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Date', t('Utilisateur', 'User'), 'Action', t('Détails', 'Details'), 'IP'], ';');
    foreach ($rows as $r) fputcsv($out, [$r['created_at'], $r['email'] ?? '', $r['action'], $r['details'], $r['ip']], ';');
    exit;
}
$actions = array_column(all('SELECT DISTINCT action FROM audit_log ORDER BY action'), 'action');
$users = all('SELECT id, first_name, last_name FROM users ORDER BY last_name');
$pageTitle = t("Journal d'audit", 'Audit log');
$activeNav = 'audit';
include ROOT_PATH . '/includes/header.php';
?>
<form class="card mb-3" method="get"><div class="card-body row g-2 align-items-end">
  <div class="col-md-2"><label class="form-label small"><?= t('Du', 'From') ?></label><input class="form-control" type="date" name="from" value="<?= e($from) ?>"></div>
  <div class="col-md-2"><label class="form-label small"><?= t('Au', 'To') ?></label><input class="form-control" type="date" name="to" value="<?= e($to) ?>"></div>
  <div class="col-md-3"><label class="form-label small">Action</label><select class="form-select" name="action"><option value=""><?= t('Toutes', 'All') ?></option><?php foreach ($actions as $a): ?><option <?= $a === $fa ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label small"><?= t('Utilisateur', 'User') ?></label><select class="form-select" name="user"><option value="0"><?= t('Tous', 'All') ?></option><?php foreach ($users as $x): ?><option value="<?= $x['id'] ?>" <?= $x['id'] == $fu ? 'selected' : '' ?>><?= e($x['last_name'] . ' ' . $x['first_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2 d-flex gap-2"><button class="btn btn-primary flex-grow-1"><i class="bi bi-funnel"></i></button><a class="btn btn-outline-success" href="?<?= e(http_build_query(array_merge($_GET, ['export' => 1, 'from' => $from, 'to' => $to]))) ?>"><i class="bi bi-download"></i></a></div>
</div></form>
<div class="card"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
  <thead><tr><th>Date</th><th><?= t('Utilisateur', 'User') ?></th><th>Action</th><th><?= t('Détails', 'Details') ?></th><th>IP</th></tr></thead>
  <tbody><?php foreach ($rows as $r): ?><tr><td class="small text-nowrap"><?= fmt_date($r['created_at'], true) ?></td><td class="small"><?= $r['first_name'] ? e($r['first_name'] . ' ' . $r['last_name']) : '—' ?></td><td><code><?= e($r['action']) ?></code></td><td class="small"><?= e($r['details']) ?></td><td class="small text-muted"><?= e($r['ip']) ?></td></tr><?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-shield"></i><?= t('Aucune entrée.', 'No entries.') ?></div></td></tr><?php endif; ?></tbody>
</table></div></div>
<?php include ROOT_PATH . '/includes/footer.php'; ?>
