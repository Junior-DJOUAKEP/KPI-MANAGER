<?php
/**
 * KPI Manager — Sign in
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('dashboard.php');

$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $email = trim((string)($_POST['email'] ?? ''));
    [$ok, $error] = attempt_login($email, (string)($_POST['password'] ?? ''));
    if ($ok) {
        $to = $_SESSION['after_login'] ?? '';
        unset($_SESSION['after_login']);
        if ($to && str_starts_with($to, '/') && !str_starts_with($to, '//')) {
            header('Location: ' . $to);
            exit;
        }
        redirect('dashboard.php');
    }
}
$color = preg_match('/^#[0-9a-fA-F]{6}$/', setting('primary_color', '#1d4ed8') ?? '') ? setting('primary_color') : '#1d4ed8';
$logo = setting('logo', '');
$company = setting('company_name', '');
?>
<!DOCTYPE html>
<html lang="<?= lang() ?>">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="author" content="<?= e(APP_AUTHOR) ?>">
  <title><?= t('Connexion', 'Sign in') ?> · <?= e(APP_NAME) ?></title>
  <link rel="icon" href="<?= url('assets/img/favicon.png') ?>">
  <link rel="stylesheet" href="<?= url('assets/vendor/bootstrap.min.css') ?>">
  <link rel="stylesheet" href="<?= url('assets/vendor/bootstrap-icons.min.css') ?>">
  <link rel="stylesheet" href="<?= url('assets/css/app.css') ?>">
  <style>:root{--brand:<?= e($color) ?>;}</style>
</head>
<body>
<div class="auth-page">
  <section class="auth-side">
    <div class="d-flex align-items-center gap-2">
      <span class="brand-mark" style="background:rgba(255,255,255,.15)"><i class="bi bi-graph-up-arrow"></i></span>
      <span class="fw-bold fs-5"><?= e(APP_NAME) ?></span>
    </div>
    <div>
      <h2 class="mb-3"><?= t('Pilotez la performance de vos équipes, mois après mois.', 'Drive your teams\' performance, month after month.') ?></h2>
      <p class="opacity-75 mb-4"><?= t('Objectifs, saisie des résultats, calcul automatique des scores et validation signée électroniquement.', 'Objectives, results entry, automatic scoring and electronically signed validation.') ?></p>
      <div class="auth-feature"><i class="bi bi-bullseye"></i><div><?= t('Fiches KPI avec formules et pondérations', 'KPI sheets with formulas and weights') ?></div></div>
      <div class="auth-feature"><i class="bi bi-diagram-3"></i><div><?= t('Circuit de validation collaborateur → manager → direction', 'Employee → manager → management approval flow') ?></div></div>
      <div class="auth-feature"><i class="bi bi-pen"></i><div><?= t('Signature électronique et fiches imprimables', 'Electronic signature and printable sheets') ?></div></div>
      <div class="auth-feature"><i class="bi bi-bar-chart"></i><div><?= t('Tableaux de bord et statistiques en temps réel', 'Real-time dashboards and statistics') ?></div></div>
    </div>
    <small class="opacity-50">© <?= date('Y') ?> — <?= t('Développé par', 'Developed by') ?> <?= e(APP_AUTHOR) ?></small>
  </section>
  <section class="auth-form">
    <div class="auth-card">
      <div class="d-flex justify-content-between align-items-start mb-4">
        <div>
          <?php if ($logo && is_file(ROOT_PATH . '/' . $logo)): ?><img src="<?= url($logo) ?>" alt="" style="max-height:56px" class="mb-3 d-block"><?php endif; ?>
          <h1 class="h3 fw-bold mb-1"><?= t('Connexion', 'Sign in') ?></h1>
          <p class="text-muted mb-0"><?= e($company) ?></p>
        </div>
        <div class="btn-group btn-group-sm"><a class="btn btn-outline-secondary<?= lang()==='fr'?' active':'' ?>" href="?lang=fr">FR</a><a class="btn btn-outline-secondary<?= lang()==='en'?' active':'' ?>" href="?lang=en">EN</a></div>
      </div>
      <?php foreach (take_flashes() as $f): ?><div class="alert alert-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div><?php endforeach; ?>
      <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
      <form method="post" autocomplete="on">
        <?= csrf_field() ?>
        <div class="mb-3"><label class="form-label" for="email"><?= t('Email professionnel', 'Work email') ?></label>
          <input class="form-control form-control-lg" type="email" id="email" name="email" value="<?= e($email) ?>" required autofocus></div>
        <div class="mb-4"><label class="form-label" for="password"><?= t('Mot de passe', 'Password') ?></label>
          <input class="form-control form-control-lg" type="password" id="password" name="password" required></div>
        <button class="btn btn-primary btn-lg w-100"><?= t('Se connecter', 'Sign in') ?></button>
      </form>
      <p class="text-muted small mt-4 mb-0"><i class="bi bi-info-circle me-1"></i><?= t('Mot de passe oublié ? Contactez votre administrateur RH.', 'Forgot your password? Contact your HR administrator.') ?></p>
    </div>
  </section>
</div>
</body>
</html>
