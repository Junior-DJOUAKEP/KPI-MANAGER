<?php
/**
 * KPI Manager — Dashboard (adapts to the user's role)
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$pageTitle = t('Tableau de bord', 'Dashboard');
$activeNav = 'dashboard';

$current = one("SELECT * FROM campaigns WHERE status = 'open' ORDER BY start_date DESC LIMIT 1");
$vis = visibility_sql($u, 'e.user_id');
$isTeamView = can('review_team', $u);
$refCampaign = reference_campaign_id();
$refName = $refCampaign ? (string)val('SELECT name FROM campaigns WHERE id = ?', [$refCampaign]) : '';

// My own evaluations
$mine = all('SELECT e.id, e.status, e.total_score, c.name, c.deadline, c.start_date FROM evaluations e JOIN campaigns c ON c.id = e.campaign_id WHERE e.user_id = ? ORDER BY c.start_date DESC LIMIT 6', [$u['id']]);
$myCurrent = $current ? one('SELECT * FROM evaluations WHERE campaign_id = ? AND user_id = ?', [$current['id'], $u['id']]) : null;

// Scope statistics (team or organisation)
$scopeStats = null; $byStatus = []; $trend = []; $byEntity = []; $top = []; $late = [];
if ($isTeamView) {
    $teamScope = can('view_all', $u) ? '1=1' : '(e.manager_id = ' . (int)$u['id'] . ')';
    if ($current) {
        $scopeStats = one("SELECT COUNT(*) total,
                SUM(e.status = 'validated') validated,
                SUM(e.status IN ('submitted','manager_approved')) pending,
                SUM(e.status IN ('draft','returned')) todo,
                AVG(e.total_score) avg_score
            FROM evaluations e WHERE e.campaign_id = ? AND $teamScope", [$current['id']]);
        foreach (all("SELECT e.status, COUNT(*) n FROM evaluations e WHERE e.campaign_id = ? AND $teamScope GROUP BY e.status", [$current['id']]) as $r) {
            $byStatus[$r['status']] = (int)$r['n'];
        }
        $late = all("SELECT e.id, e.status, u.first_name, u.last_name, en.name entity FROM evaluations e JOIN users u ON u.id = e.user_id LEFT JOIN entities en ON en.id = u.entity_id
                     WHERE e.campaign_id = ? AND $teamScope AND e.status IN ('draft','returned') ORDER BY u.last_name LIMIT 8", [$current['id']]);
    }
    $trend = all("SELECT c.name, c.start_date, ROUND(AVG(e.total_score),1) avg_score FROM evaluations e JOIN campaigns c ON c.id = e.campaign_id
                  WHERE $teamScope AND e.status = 'validated' GROUP BY c.id ORDER BY c.start_date DESC LIMIT 6");
    $trend = array_reverse($trend);
    $byEntity = all("SELECT en.name, ROUND(AVG(e.total_score),1) avg_score FROM evaluations e JOIN users u ON u.id = e.user_id JOIN entities en ON en.id = u.entity_id
                     WHERE $teamScope AND e.status = 'validated' AND e.campaign_id = $refCampaign
                     GROUP BY en.id ORDER BY avg_score DESC");
    $top = all("SELECT u.first_name, u.last_name, en.name entity, e.total_score FROM evaluations e JOIN users u ON u.id = e.user_id LEFT JOIN entities en ON en.id = u.entity_id
                WHERE $teamScope AND e.status = 'validated' AND e.campaign_id = $refCampaign
                ORDER BY e.total_score DESC LIMIT 5");
}
$myTrend = array_reverse(array_filter($mine, fn($m) => $m['status'] === 'validated'));
include __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap align-items-center justify-content-between mb-4 gap-2">
  <div>
    <h2 class="h4 mb-0"><?= t('Bonjour', 'Hello') ?> <?= e($u['first_name']) ?> 👋</h2>
    <span class="text-muted"><?= $current ? t('Campagne en cours : ', 'Current campaign: ') . '<strong>' . e($current['name']) . '</strong> · ' . t('date limite', 'deadline') . ' ' . fmt_date($current['deadline']) : t('Aucune campagne ouverte pour le moment.', 'No open campaign at the moment.') ?></span>
  </div>
  <?php if ($myCurrent && in_array($myCurrent['status'], ['draft', 'returned'], true)): ?>
    <a class="btn btn-primary" href="<?= url('evaluations/fill.php?id=' . $myCurrent['id']) ?>"><i class="bi bi-pencil-square me-1"></i><?= t('Remplir mon évaluation', 'Fill in my evaluation') ?></a>
  <?php endif; ?>
</div>

<?php if ($isTeamView && $scopeStats): ?>
<div class="row g-3 mb-4">
  <?php
  $cards = [
      ['people', 'bg-brand-soft', (int)$scopeStats['total'], can('view_all', $u) ? t('Évaluations de la campagne', 'Campaign evaluations') : t('Évaluations de mon équipe', 'My team\'s evaluations')],
      ['check-circle', 'bg-success-subtle text-success', (int)$scopeStats['validated'], t('Validées', 'Validated')],
      ['hourglass-split', 'bg-primary-subtle text-primary', (int)$scopeStats['pending'], t('En cours de validation', 'Pending approval')],
      ['speedometer', 'bg-warning-subtle text-warning', $scopeStats['avg_score'] !== null ? fmt_num($scopeStats['avg_score'], 1) : '—', t('Score moyen', 'Average score')],
  ];
  foreach ($cards as [$icon, $cls, $value, $label]): ?>
  <div class="col-sm-6 col-xl-3"><div class="card stat-card"><div class="stat-icon <?= $cls ?>"><i class="bi bi-<?= $icon ?>"></i></div><div><div class="stat-value"><?= $value ?></div><div class="stat-label"><?= e($label) ?></div></div></div></div>
  <?php endforeach; ?>
</div>
<?php $pct = $scopeStats['total'] ? round($scopeStats['validated'] / $scopeStats['total'] * 100) : 0; ?>
<div class="card mb-4"><div class="card-body">
  <div class="d-flex justify-content-between mb-2"><strong><?= t('Avancement de la campagne', 'Campaign progress') ?></strong><span class="text-muted"><?= $pct ?> % <?= t('validées', 'validated') ?></span></div>
  <div class="progress" style="height:12px">
    <?php foreach (['validated' => 'success', 'manager_approved' => 'info', 'submitted' => 'primary', 'returned' => 'warning', 'draft' => 'secondary'] as $st => $c):
        $w = $scopeStats['total'] ? ($byStatus[$st] ?? 0) / $scopeStats['total'] * 100 : 0; if (!$w) continue; ?>
      <div class="progress-bar bg-<?= $c ?>" style="width:<?= $w ?>%" title="<?= e(status_label($st)[0]) ?> : <?= $byStatus[$st] ?>"></div>
    <?php endforeach; ?>
  </div>
  <div class="d-flex flex-wrap gap-3 mt-2 small">
    <?php foreach (['validated', 'manager_approved', 'submitted', 'returned', 'draft'] as $st): ?>
      <span><?= status_badge($st) ?> <?= (int)($byStatus[$st] ?? 0) ?></span>
    <?php endforeach; ?>
  </div>
</div></div>
<?php endif; ?>

<div class="row g-4">
  <?php if ($isTeamView): ?>
  <div class="col-xl-8">
    <div class="card h-100"><div class="card-header"><?= t('Évolution du score moyen (évaluations validées)', 'Average score trend (validated evaluations)') ?></div>
      <div class="card-body"><?php if ($trend): ?><canvas id="trendChart" height="110"></canvas><?php else: ?><div class="empty-state"><i class="bi bi-graph-up"></i><?= t('Pas encore de données validées.', 'No validated data yet.') ?></div><?php endif; ?></div></div>
  </div>
  <div class="col-xl-4">
    <div class="card h-100"><div class="card-header"><i class="bi bi-trophy text-warning me-1"></i><?= t('Meilleures performances', 'Top performers') ?><?= $refName ? ' <small class="text-muted fw-normal">— ' . e($refName) . '</small>' : '' ?></div>
      <ul class="list-group list-group-flush">
        <?php foreach ($top as $i => $tp): $r = rating_for((float)$tp['total_score']); ?>
          <li class="list-group-item d-flex align-items-center gap-2"><span class="fw-bold text-muted" style="width:1.4rem"><?= $i + 1 ?></span>
            <div class="flex-grow-1 lh-sm"><div class="fw-semibold"><?= e($tp['first_name'] . ' ' . mb_strtoupper($tp['last_name'])) ?></div><small class="text-muted"><?= e($tp['entity']) ?></small></div>
            <span class="score-pill" style="background:<?= e($r['color']) ?>"><?= fmt_num($tp['total_score'], 1) ?></span></li>
        <?php endforeach; if (!$top): ?><li class="list-group-item text-muted"><?= t('Aucune donnée.', 'No data.') ?></li><?php endif; ?>
      </ul></div>
  </div>
  <div class="col-xl-6">
    <div class="card h-100"><div class="card-header"><?= t('Score moyen par entité', 'Average score by unit') . ($refName ? ' — ' . $refName : '') ?></div>
      <div class="card-body"><?php if ($byEntity): ?><canvas id="entityChart" height="150"></canvas><?php else: ?><div class="empty-state"><i class="bi bi-building"></i><?= t('Aucune donnée.', 'No data.') ?></div><?php endif; ?></div></div>
  </div>
  <div class="col-xl-6">
    <div class="card h-100"><div class="card-header d-flex justify-content-between"><span><i class="bi bi-exclamation-triangle text-warning me-1"></i><?= t('Évaluations à remplir ou à corriger', 'Evaluations to fill in or correct') ?></span><a class="small" href="<?= url('evaluations/index.php') ?>"><?= t('Tout voir', 'See all') ?></a></div>
      <ul class="list-group list-group-flush">
        <?php foreach ($late as $l): ?>
          <li class="list-group-item d-flex align-items-center justify-content-between"><span><?= e($l['first_name'] . ' ' . mb_strtoupper($l['last_name'])) ?> <small class="text-muted">· <?= e($l['entity']) ?></small></span><?= status_badge($l['status']) ?></li>
        <?php endforeach; if (!$late): ?><li class="list-group-item text-muted"><i class="bi bi-check2-circle text-success me-1"></i><?= t('Tout le monde a soumis son évaluation.', 'Everyone has submitted their evaluation.') ?></li><?php endif; ?>
      </ul></div>
  </div>
  <?php endif; ?>

  <div class="<?= $isTeamView ? 'col-12' : 'col-xl-7' ?>">
    <div class="card h-100"><div class="card-header d-flex justify-content-between"><span><?= t('Mes évaluations', 'My evaluations') ?></span><a class="small" href="<?= url('evaluations/my.php') ?>"><?= t('Tout voir', 'See all') ?></a></div>
      <?php if (!$mine): ?><div class="empty-state"><i class="bi bi-clipboard"></i><?= t('Aucune évaluation vous concernant pour le moment.', 'No evaluation for you yet.') ?></div><?php else: ?>
      <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th><?= t('Campagne', 'Campaign') ?></th><th><?= t('Statut', 'Status') ?></th><th class="text-end"><?= t('Score', 'Score') ?></th><th></th></tr></thead>
        <tbody><?php foreach ($mine as $m): $r = rating_for($m['total_score'] !== null ? (float)$m['total_score'] : null); ?>
          <tr><td><?= e($m['name']) ?></td><td><?= status_badge($m['status']) ?></td>
            <td class="text-end"><?= $m['total_score'] !== null ? '<span class="score-pill" style="background:' . e($r['color']) . '">' . fmt_num($m['total_score'], 1) . '</span>' : '—' ?></td>
            <td class="text-end"><a class="btn btn-sm btn-light" href="<?= url((in_array($m['status'], ['draft', 'returned'], true) ? 'evaluations/fill.php' : 'evaluations/view.php') . '?id=' . $m['id']) ?>"><i class="bi bi-arrow-right"></i></a></td></tr>
        <?php endforeach; ?></tbody></table></div>
      <?php endif; ?>
    </div>
  </div>
  <?php if (!$isTeamView): ?>
  <div class="col-xl-5">
    <div class="card h-100"><div class="card-header"><?= t('Ma progression', 'My progress') ?></div>
      <div class="card-body"><?php if ($myTrend): ?><canvas id="myChart" height="180"></canvas><?php else: ?><div class="empty-state"><i class="bi bi-graph-up"></i><?= t('Vos scores validés apparaîtront ici.', 'Your validated scores will appear here.') ?></div><?php endif; ?></div></div>
  </div>
  <?php endif; ?>
</div>
<?php
$brand = setting('primary_color', '#1d4ed8');
$extraScripts = '<script src="' . url('assets/vendor/chart.umd.min.js') . '"></script><script>
const brand = ' . json_encode($brand) . ';
Chart.defaults.font.family = "Segoe UI, system-ui, sans-serif"; Chart.defaults.color = "#64748b";
function line(id, labels, data){ const el=document.getElementById(id); if(!el) return; new Chart(el,{type:"line",data:{labels,datasets:[{data,borderColor:brand,backgroundColor:brand+"22",fill:true,tension:.35,pointRadius:4,pointBackgroundColor:brand}]},options:{plugins:{legend:{display:false}},scales:{y:{suggestedMin:0,suggestedMax:100,grid:{color:"#eef2f7"}},x:{grid:{display:false}}}}}); }
line("trendChart", ' . json_encode(array_column($trend, 'name')) . ', ' . json_encode(array_map('floatval', array_column($trend, 'avg_score'))) . ');
line("myChart", ' . json_encode(array_column($myTrend, 'name')) . ', ' . json_encode(array_map('floatval', array_column($myTrend, 'total_score'))) . ');
const ent=document.getElementById("entityChart"); if(ent) new Chart(ent,{type:"bar",data:{labels:' . json_encode(array_column($byEntity, 'name')) . ',datasets:[{data:' . json_encode(array_map('floatval', array_column($byEntity, 'avg_score'))) . ',backgroundColor:brand,borderRadius:6,maxBarThickness:42}]},options:{indexAxis:"y",plugins:{legend:{display:false}},scales:{x:{suggestedMin:0,suggestedMax:100,grid:{color:"#eef2f7"}},y:{grid:{display:false}}}}});
</script>';
include __DIR__ . '/includes/footer.php';
