<?php
/**
 * KPI Manager — Statistics & performance analysis
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_perm('reports');

$campaigns = all("SELECT c.id, c.name FROM campaigns c WHERE EXISTS (SELECT 1 FROM evaluations e WHERE e.campaign_id = c.id AND e.status = 'validated') ORDER BY c.start_date DESC");
$cid = (int)($_GET['campaign'] ?? (reference_campaign_id() ?: ($campaigns[0]['id'] ?? 0)));
$entityId = (int)($_GET['entity'] ?? 0);
$scope = visibility_sql($u, 'e.user_id');
$entWhere = $entityId ? ' AND u.entity_id = ' . $entityId : '';
$base = "FROM evaluations e JOIN users u ON u.id = e.user_id LEFT JOIN entities en ON en.id = u.entity_id WHERE e.status = 'validated' AND $scope $entWhere";

$kpis = one("SELECT COUNT(*) n, AVG(e.total_score) avg, MAX(e.total_score) mx, MIN(e.total_score) mn $base AND e.campaign_id = ?", [$cid]);
$ranking = all("SELECT u.id uid, u.first_name, u.last_name, u.employee_code, en.name entity, e.total_score, e.id eid $base AND e.campaign_id = ? ORDER BY e.total_score DESC", [$cid]);
$byEntity = all("SELECT en.name, ROUND(AVG(e.total_score),1) avg, COUNT(*) n $base AND e.campaign_id = ? GROUP BY en.id ORDER BY avg DESC", [$cid]);
$trend = array_reverse(all("SELECT c.name, ROUND(AVG(e.total_score),1) avg FROM evaluations e JOIN campaigns c ON c.id = e.campaign_id JOIN users u ON u.id = e.user_id WHERE e.status = 'validated' AND $scope $entWhere GROUP BY c.id ORDER BY c.start_date DESC LIMIT 12"));
$byKpi = all("SELECT ei.name, ROUND(AVG(ei.achievement),1) avg, COUNT(*) n FROM evaluation_items ei JOIN evaluations e ON e.id = ei.evaluation_id JOIN users u ON u.id = e.user_id WHERE e.status = 'validated' AND e.campaign_id = ? AND $scope $entWhere AND ei.achievement IS NOT NULL GROUP BY ei.name ORDER BY avg ASC LIMIT 15", [$cid]);
$dist = [];
foreach (rating_bands() as $b) $dist[lang() === 'en' ? $b['en'] : $b['fr']] = ['n' => 0, 'color' => $b['color']];
foreach ($ranking as $r) { $rt = rating_for((float)$r['total_score']); if (isset($dist[$rt['label']])) $dist[$rt['label']]['n']++; }

if (isset($_GET['export']) && can('export', $u)) {
    $camp = one('SELECT name FROM campaigns WHERE id = ?', [$cid]);
    audit('export_ranking', $camp['name'] ?? '');
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="classement_' . preg_replace('/[^A-Za-z0-9]+/', '_', $camp['name'] ?? '') . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [t('Rang', 'Rank'), t('Matricule', 'Employee ID'), t('Nom', 'Name'), t('Entité', 'Unit'), t('Score', 'Score'), t('Appréciation', 'Rating')], ';');
    foreach ($ranking as $i => $r) fputcsv($out, [$i + 1, $r['employee_code'], $r['first_name'] . ' ' . mb_strtoupper($r['last_name']), $r['entity'], str_replace('.', ',', (string)$r['total_score']), rating_for((float)$r['total_score'])['label']], ';');
    exit;
}
$entities = all('SELECT id, name FROM entities ORDER BY name');
$pageTitle = t('Statistiques de performance', 'Performance statistics');
$activeNav = 'stats';
include ROOT_PATH . '/includes/header.php';
?>
<form class="card mb-4" method="get"><div class="card-body row g-2 align-items-end">
  <div class="col-md-4"><label class="form-label small"><?= t('Campagne', 'Campaign') ?></label><select class="form-select" name="campaign" onchange="this.form.submit()"><?php foreach ($campaigns as $c): ?><option value="<?= $c['id'] ?>" <?= $c['id'] == $cid ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <?php if (can('view_all')): ?><div class="col-md-4"><label class="form-label small"><?= t('Entité', 'Unit') ?></label><select class="form-select" name="entity" onchange="this.form.submit()"><option value="0"><?= t('Toute l\'entreprise', 'Whole company') ?></option><?php foreach ($entities as $en): ?><option value="<?= $en['id'] ?>" <?= $en['id'] == $entityId ? 'selected' : '' ?>><?= e($en['name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
  <div class="col-md-4 text-md-end"><?php if (can('export') && $ranking): ?><a class="btn btn-outline-success" href="?<?= e(http_build_query(['campaign' => $cid, 'entity' => $entityId, 'export' => 1])) ?>"><i class="bi bi-file-earmark-excel"></i> <?= t('Exporter le classement', 'Export ranking') ?></a><?php endif; ?></div>
</div></form>

<?php if (!$campaigns): ?><div class="card"><div class="empty-state"><i class="bi bi-bar-chart"></i><?= t('Les statistiques apparaîtront dès que des évaluations seront validées.', 'Statistics will appear once evaluations are validated.') ?></div></div>
<?php else: ?>
<div class="row g-3 mb-4">
  <?php foreach ([['people', 'bg-brand-soft', (int)$kpis['n'], t('Évaluations validées', 'Validated evaluations')], ['speedometer2', 'bg-primary-subtle text-primary', fmt_num($kpis['avg'], 1), t('Score moyen', 'Average score')], ['arrow-up-circle', 'bg-success-subtle text-success', fmt_num($kpis['mx'], 1), t('Meilleur score', 'Best score')], ['arrow-down-circle', 'bg-danger-subtle text-danger', fmt_num($kpis['mn'], 1), t('Score le plus bas', 'Lowest score')]] as [$i, $c, $v, $l]): ?>
    <div class="col-sm-6 col-xl-3"><div class="card stat-card"><div class="stat-icon <?= $c ?>"><i class="bi bi-<?= $i ?>"></i></div><div><div class="stat-value"><?= $v ?></div><div class="stat-label"><?= e($l) ?></div></div></div></div>
  <?php endforeach; ?>
</div>
<div class="row g-4 mb-4">
  <div class="col-xl-4"><div class="card h-100"><div class="card-header"><?= t('Répartition des appréciations', 'Rating distribution') ?></div><div class="card-body"><canvas id="distChart" height="230"></canvas></div></div></div>
  <div class="col-xl-8"><div class="card h-100"><div class="card-header"><?= t('Évolution du score moyen', 'Average score trend') ?></div><div class="card-body"><canvas id="trendChart" height="120"></canvas></div></div></div>
  <div class="col-xl-6"><div class="card h-100"><div class="card-header"><?= t('Score moyen par entité', 'Average score by unit') ?></div><div class="card-body"><canvas id="entChart" height="170"></canvas></div></div></div>
  <div class="col-xl-6"><div class="card h-100"><div class="card-header"><?= t('Taux d\'atteinte moyen par KPI (points faibles en premier)', 'Average achievement per KPI (weakest first)') ?></div><div class="card-body"><canvas id="kpiChart" height="170"></canvas></div></div></div>
</div>
<div class="card"><div class="card-header"><?= t('Classement', 'Ranking') ?></div><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>#</th><th><?= t('Collaborateur', 'Employee') ?></th><th><?= t('Entité', 'Unit') ?></th><th style="min-width:200px"><?= t('Score', 'Score') ?></th><th><?= t('Appréciation', 'Rating') ?></th><th></th></tr></thead>
  <tbody><?php foreach ($ranking as $i => $r): $rt = rating_for((float)$r['total_score']); ?>
    <tr><td class="fw-bold text-muted"><?= $i + 1 ?></td><td class="fw-semibold"><?= e($r['first_name'] . ' ' . mb_strtoupper($r['last_name'])) ?></td><td class="small"><?= e($r['entity']) ?></td>
      <td><div class="d-flex align-items-center gap-2"><div class="progress flex-grow-1"><div class="progress-bar" style="width:<?= min(100, (float)$r['total_score']) ?>%;background:<?= e($rt['color']) ?>"></div></div><strong><?= fmt_num($r['total_score'], 1) ?></strong></div></td>
      <td><span class="badge" style="background:<?= e($rt['color']) ?>"><?= e($rt['label']) ?></span></td>
      <td class="text-end"><a class="btn btn-sm btn-light" href="<?= url('evaluations/view.php?id=' . $r['eid']) ?>"><i class="bi bi-eye"></i></a></td></tr>
  <?php endforeach; ?></tbody></table></div></div>
<?php endif;
$brand = setting('primary_color', '#1d4ed8');
$extraScripts = '<script src="' . url('assets/vendor/chart.umd.min.js') . '"></script><script>
const brand=' . json_encode($brand) . ';Chart.defaults.font.family="Segoe UI, system-ui, sans-serif";Chart.defaults.color="#64748b";
const g={color:"#eef2f7"};
const d=document.getElementById("distChart"); if(d) new Chart(d,{type:"doughnut",data:{labels:' . json_encode(array_keys($dist)) . ',datasets:[{data:' . json_encode(array_column($dist, 'n')) . ',backgroundColor:' . json_encode(array_column($dist, 'color')) . ',borderWidth:2}]},options:{cutout:"62%",plugins:{legend:{position:"bottom"}}}});
const tr=document.getElementById("trendChart"); if(tr) new Chart(tr,{type:"line",data:{labels:' . json_encode(array_column($trend, 'name')) . ',datasets:[{data:' . json_encode(array_map('floatval', array_column($trend, 'avg'))) . ',borderColor:brand,backgroundColor:brand+"22",fill:true,tension:.35,pointRadius:4}]},options:{plugins:{legend:{display:false}},scales:{y:{suggestedMin:0,suggestedMax:100,grid:g},x:{grid:{display:false}}}}});
const en=document.getElementById("entChart"); if(en) new Chart(en,{type:"bar",data:{labels:' . json_encode(array_column($byEntity, 'name')) . ',datasets:[{data:' . json_encode(array_map('floatval', array_column($byEntity, 'avg'))) . ',backgroundColor:brand,borderRadius:6,maxBarThickness:46}]},options:{plugins:{legend:{display:false}},scales:{y:{suggestedMin:0,suggestedMax:100,grid:g},x:{grid:{display:false}}}}});
const kp=document.getElementById("kpiChart"); if(kp){const v=' . json_encode(array_map('floatval', array_column($byKpi, 'avg'))) . ';new Chart(kp,{type:"bar",data:{labels:' . json_encode(array_column($byKpi, 'name')) . ',datasets:[{data:v,backgroundColor:v.map(x=>x>=100?"#16a34a":x>=80?"#ca8a04":"#dc2626"),borderRadius:6}]},options:{indexAxis:"y",plugins:{legend:{display:false}},scales:{x:{suggestedMin:0,suggestedMax:120,grid:g},y:{grid:{display:false}}}}});}
</script>';
include ROOT_PATH . '/includes/footer.php';
