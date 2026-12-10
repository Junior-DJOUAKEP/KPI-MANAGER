<?php
/**
 * KPI Manager — Page layout (top)
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 *
 * Expects: $pageTitle (string), $activeNav (string)
 */
$hu = current_user();
$color = preg_match('/^#[0-9a-fA-F]{6}$/', setting('primary_color', '#1d4ed8') ?? '') ? setting('primary_color') : '#1d4ed8';
$logo  = setting('logo', '');
$company = setting('company_name', 'KPI Manager');
$unread = $hu ? (int)val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$hu['id']]) : 0;
$toReview = 0;
if ($hu && can('review_team', $hu)) {
    $toReview = (int)val("SELECT COUNT(*) FROM evaluations e WHERE e.status = 'submitted' AND e.manager_id = ?", [$hu['id']]);
    if (can('final_validate', $hu) && (int)setting('validation_levels', '2') >= 2) {
        $toReview += (int)val("SELECT COUNT(*) FROM evaluations WHERE status = 'manager_approved'");
    }
}
function nav_item(string $href, string $icon, string $label, string $key, string $active, int $badge = 0): string
{
    $cls = $key === $active ? ' active' : '';
    $b = $badge > 0 ? '<span class="badge rounded-pill text-bg-danger ms-auto">' . $badge . '</span>' : '';
    return '<a class="nav-link d-flex align-items-center gap-2' . $cls . '" href="' . url($href) . '"><i class="bi bi-' . $icon . '"></i><span>' . e($label) . '</span>' . $b . '</a>';
}
$active = $activeNav ?? '';
$qs = $_GET; unset($qs['lang']);
$self = strtok($_SERVER['REQUEST_URI'] ?? '', '?');
$langUrl = fn($l) => e($self . '?' . http_build_query(array_merge($qs, ['lang' => $l])));
?>
<!DOCTYPE html>
<html lang="<?= lang() ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="author" content="<?= e(APP_AUTHOR) ?>">
  <meta name="csrf-token" content="<?= csrf_token() ?>">
  <title><?= e(($pageTitle ?? '') . ' · ' . APP_NAME) ?></title>
  <link rel="icon" href="<?= url('assets/img/favicon.png') ?>">
  <link rel="stylesheet" href="<?= url('assets/vendor/bootstrap.min.css') ?>">
  <link rel="stylesheet" href="<?= url('assets/vendor/bootstrap-icons.min.css') ?>">
  <link rel="stylesheet" href="<?= url('assets/css/app.css') ?>">
  <style>:root{--brand:<?= e($color) ?>;}</style>
</head>
<body>
<div class="app-shell">
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
      <?php if ($logo && is_file(ROOT_PATH . '/' . $logo)): ?>
        <img src="<?= url($logo) ?>" alt="<?= e($company) ?>">
      <?php else: ?>
        <span class="brand-mark"><i class="bi bi-graph-up-arrow"></i></span>
      <?php endif; ?>
      <div class="lh-sm">
        <div class="fw-bold"><?= e(APP_NAME) ?></div>
        <small class="opacity-75"><?= e($company) ?></small>
      </div>
    </div>
    <nav class="nav flex-column px-2">
      <?= nav_item('dashboard.php', 'speedometer2', t('Tableau de bord', 'Dashboard'), 'dashboard', $active) ?>
      <?= nav_item('evaluations/my.php', 'clipboard-check', t('Mes évaluations', 'My evaluations'), 'my', $active) ?>
      <?php if (can('review_team')): ?>
        <?= nav_item('evaluations/review.php', 'check2-square', t('À valider', 'To review'), 'review', $active, $toReview) ?>
        <?= nav_item('evaluations/index.php', 'list-check', t('Suivi des évaluations', 'Evaluation tracking'), 'evaluations', $active) ?>
      <?php endif; ?>
      <?php if (can('reports')): ?>
        <?= nav_item('reports/statistics.php', 'bar-chart-line', t('Statistiques', 'Statistics'), 'stats', $active) ?>
      <?php endif; ?>
      <?php if (can('templates') || can('campaigns')): ?>
        <div class="nav-section"><?= t('Pilotage', 'Management') ?></div>
        <?= nav_item('kpi/templates.php', 'diagram-3', t('Fiches KPI', 'KPI sheets'), 'templates', $active) ?>
        <?= nav_item('kpi/campaigns.php', 'calendar-range', t('Campagnes', 'Campaigns'), 'campaigns', $active) ?>
      <?php endif; ?>
      <?php if (can('users') || can('structure')): ?>
        <div class="nav-section"><?= t('Administration', 'Administration') ?></div>
        <?= nav_item('admin/users.php', 'people', t('Utilisateurs', 'Users'), 'users', $active) ?>
        <?= nav_item('admin/structure.php', 'building', t('Entités & postes', 'Units & positions'), 'structure', $active) ?>
      <?php endif; ?>
      <?php if (can('settings')): ?>
        <?= nav_item('admin/settings.php', 'sliders', t('Paramètres', 'Settings'), 'settings', $active) ?>
        <?= nav_item('admin/audit.php', 'shield-check', t("Journal d'audit", 'Audit log'), 'audit', $active) ?>
      <?php endif; ?>
    </nav>
    <div class="sidebar-foot">
      <?= e(APP_NAME) ?> v<?= APP_VERSION ?><br>
      <?= t('Développé par', 'Developed by') ?> <a href="<?= APP_AUTHOR_CONTACT ?>" target="_blank" rel="noopener"><?= e(APP_AUTHOR) ?></a>
    </div>
  </aside>

  <div class="main">
    <header class="topbar">
      <button class="btn btn-light d-lg-none" type="button" onclick="document.getElementById('sidebar').classList.toggle('open')"><i class="bi bi-list"></i></button>
      <h1 class="h5 mb-0 text-truncate"><?= e($pageTitle ?? '') ?></h1>
      <div class="ms-auto d-flex align-items-center gap-2">
        <div class="btn-group btn-group-sm" role="group" aria-label="Language">
          <a class="btn btn-outline-secondary<?= lang() === 'fr' ? ' active' : '' ?>" href="<?= $langUrl('fr') ?>">FR</a>
          <a class="btn btn-outline-secondary<?= lang() === 'en' ? ' active' : '' ?>" href="<?= $langUrl('en') ?>">EN</a>
        </div>
        <a class="btn btn-light position-relative" href="<?= url('notifications.php') ?>" title="<?= t('Notifications', 'Notifications') ?>">
          <i class="bi bi-bell"></i>
          <?php if ($unread): ?><span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger"><?= $unread ?></span><?php endif; ?>
        </a>
        <div class="dropdown">
          <button class="btn btn-light d-flex align-items-center gap-2" data-bs-toggle="dropdown">
            <span class="avatar"><?= e(mb_strtoupper(mb_substr($hu['first_name'], 0, 1) . mb_substr($hu['last_name'], 0, 1))) ?></span>
            <span class="d-none d-md-inline text-start lh-sm"><span class="d-block small fw-semibold"><?= e(full_name($hu)) ?></span><span class="d-block text-muted" style="font-size:.72rem"><?= e(role_label($hu['role'])) ?></span></span>
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="<?= url('profile.php') ?>"><i class="bi bi-person-gear me-2"></i><?= t('Mon profil', 'My profile') ?></a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item text-danger" href="<?= url('logout.php') ?>"><i class="bi bi-box-arrow-right me-2"></i><?= t('Déconnexion', 'Sign out') ?></a></li>
          </ul>
        </div>
      </div>
    </header>
    <main class="content">
      <?php foreach (take_flashes() as $flashMsg): ?>
        <div class="alert alert-<?= e($flashMsg["type"]) ?> alert-dismissible fade show"><?= e($flashMsg["msg"]) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
      <?php endforeach; ?>
