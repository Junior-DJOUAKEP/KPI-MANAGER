<?php
/**
 * KPI Manager — Settings (white-label branding, workflow and scoring rules)
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_perm('settings');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['company_name', 'company_address', 'company_phone', 'company_email'] as $k) {
        set_setting($k, mb_substr(trim((string)($_POST[$k] ?? '')), 0, 255));
    }
    $color = (string)($_POST['primary_color'] ?? '');
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $color)) set_setting('primary_color', $color);
    set_setting('default_lang', ($_POST['default_lang'] ?? '') === 'en' ? 'en' : 'fr');
    set_setting('validation_levels', ($_POST['validation_levels'] ?? '2') === '1' ? '1' : '2');
    set_setting('achievement_cap', (string)max(100, min(200, (int)($_POST['achievement_cap'] ?? 120))));
    set_setting('evidence_max_mb', (string)max(1, min(50, (int)($_POST['evidence_max_mb'] ?? 10))));

    $bands = [];
    foreach ((array)($_POST['band_min'] ?? []) as $i => $min) {
        $fr = trim((string)($_POST['band_fr'][$i] ?? ''));
        if ($fr === '' || !is_numeric($min)) continue;
        $c = (string)($_POST['band_color'][$i] ?? '#64748b');
        $bands[] = ['min' => (float)$min, 'fr' => $fr, 'en' => trim((string)($_POST['band_en'][$i] ?? '')) ?: $fr, 'color' => preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? $c : '#64748b'];
    }
    if ($bands) set_setting('rating_bands', json_encode($bands, JSON_UNESCAPED_UNICODE));

    if (!empty($_FILES['logo']['tmp_name']) && is_uploaded_file($_FILES['logo']['tmp_name'])) {
        $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
        $info = @getimagesize($_FILES['logo']['tmp_name']);
        if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true) && $info && $_FILES['logo']['size'] <= 2 * 1024 * 1024) {
            $name = 'assets/img/logo_' . time() . '.' . $ext;
            if (move_uploaded_file($_FILES['logo']['tmp_name'], ROOT_PATH . '/' . $name)) {
                $old = setting('logo', '');
                if ($old && str_starts_with($old, 'assets/img/logo_') && is_file(ROOT_PATH . '/' . $old)) @unlink(ROOT_PATH . '/' . $old);
                set_setting('logo', $name);
            }
        } else {
            flash('warning', t('Logo refusé : PNG, JPG ou WEBP de 2 Mo maximum.', 'Logo rejected: PNG, JPG or WEBP up to 2 MB.'));
        }
    }
    if (isset($_POST['remove_logo'])) set_setting('logo', '');
    audit('settings_updated');
    flash('success', t('Paramètres enregistrés.', 'Settings saved.'));
    redirect('admin/settings.php');
}
$bands = rating_bands();
$logo = setting('logo', '');
$pageTitle = t('Paramètres', 'Settings');
$activeNav = 'settings';
include ROOT_PATH . '/includes/header.php';
?>
<form method="post" enctype="multipart/form-data">
<?= csrf_field() ?>
<div class="row g-4">
  <div class="col-xl-6">
    <div class="card mb-4"><div class="card-header"><i class="bi bi-building me-1"></i><?= t('Entreprise et image de marque', 'Company and branding') ?></div><div class="card-body row g-3">
      <div class="col-12"><label class="form-label"><?= t("Nom de l'entreprise", 'Company name') ?></label><input class="form-control" name="company_name" value="<?= e(setting('company_name', '')) ?>" required></div>
      <div class="col-12"><label class="form-label"><?= t('Adresse', 'Address') ?></label><input class="form-control" name="company_address" value="<?= e(setting('company_address', '')) ?>"></div>
      <div class="col-md-6"><label class="form-label"><?= t('Téléphone', 'Phone') ?></label><input class="form-control" name="company_phone" value="<?= e(setting('company_phone', '')) ?>"></div>
      <div class="col-md-6"><label class="form-label">Email</label><input class="form-control" name="company_email" value="<?= e(setting('company_email', '')) ?>"></div>
      <div class="col-md-8"><label class="form-label">Logo</label><input class="form-control" type="file" name="logo" accept="image/png,image/jpeg,image/webp">
        <?php if ($logo): ?><div class="d-flex align-items-center gap-3 mt-2"><img src="<?= url($logo) ?>" alt="" style="max-height:48px" class="border rounded p-1 bg-white"><label class="form-check-label small"><input class="form-check-input me-1" type="checkbox" name="remove_logo"><?= t('Retirer le logo', 'Remove logo') ?></label></div><?php endif; ?></div>
      <div class="col-md-4"><label class="form-label"><?= t('Couleur principale', 'Main colour') ?></label><input class="form-control form-control-color w-100" type="color" name="primary_color" value="<?= e(setting('primary_color', '#1d4ed8')) ?>"></div>
      <div class="col-md-6"><label class="form-label"><?= t('Langue par défaut', 'Default language') ?></label><select class="form-select" name="default_lang"><option value="fr" <?= setting('default_lang') === 'fr' ? 'selected' : '' ?>>Français</option><option value="en" <?= setting('default_lang') === 'en' ? 'selected' : '' ?>>English</option></select></div>
    </div></div>
  </div>
  <div class="col-xl-6">
    <div class="card mb-4"><div class="card-header"><i class="bi bi-diagram-3 me-1"></i><?= t('Circuit de validation et calcul', 'Approval flow and scoring') ?></div><div class="card-body row g-3">
      <div class="col-12"><label class="form-label"><?= t('Niveaux de validation', 'Approval levels') ?></label>
        <select class="form-select" name="validation_levels">
          <option value="1" <?= setting('validation_levels') === '1' ? 'selected' : '' ?>><?= t('1 niveau : le manager valide définitivement', '1 level: the manager gives final approval') ?></option>
          <option value="2" <?= setting('validation_levels') !== '1' ? 'selected' : '' ?>><?= t('2 niveaux : manager puis RH / direction', '2 levels: manager then HR / management') ?></option></select></div>
      <div class="col-md-6"><label class="form-label"><?= t("Plafond d'atteinte (%)", 'Achievement cap (%)') ?></label><input class="form-control" type="number" min="100" max="200" name="achievement_cap" value="<?= e(setting('achievement_cap', '120')) ?>"><div class="form-text"><?= t('Ex. 120 : un objectif dépassé compte au maximum pour 120 %.', 'e.g. 120: an exceeded target counts for at most 120%.') ?></div></div>
      <div class="col-md-6"><label class="form-label"><?= t('Taille max. des justificatifs (Mo)', 'Max. evidence size (MB)') ?></label><input class="form-control" type="number" min="1" max="50" name="evidence_max_mb" value="<?= e(setting('evidence_max_mb', '10')) ?>"></div>
    </div></div>
    <div class="card mb-4"><div class="card-header"><i class="bi bi-award me-1"></i><?= t("Grille d'appréciation", 'Rating scale') ?></div><div class="card-body">
      <div class="row g-2 small text-muted mb-1"><div class="col-2"><?= t('Score min.', 'Min score') ?></div><div class="col-4"><?= t('Libellé FR', 'Label FR') ?></div><div class="col-4"><?= t('Libellé EN', 'Label EN') ?></div><div class="col-2"><?= t('Couleur', 'Colour') ?></div></div>
      <?php for ($i = 0; $i < 6; $i++): $b = $bands[$i] ?? ['min' => '', 'fr' => '', 'en' => '', 'color' => '#64748b']; ?>
        <div class="row g-2 mb-2"><div class="col-2"><input class="form-control form-control-sm" name="band_min[]" value="<?= e((string)$b['min']) ?>"></div><div class="col-4"><input class="form-control form-control-sm" name="band_fr[]" value="<?= e($b['fr']) ?>"></div><div class="col-4"><input class="form-control form-control-sm" name="band_en[]" value="<?= e($b['en']) ?>"></div><div class="col-2"><input class="form-control form-control-sm form-control-color w-100" type="color" name="band_color[]" value="<?= e($b['color']) ?>"></div></div>
      <?php endfor; ?>
      <div class="form-text"><?= t('Laissez une ligne vide pour la supprimer.', 'Leave a row empty to remove it.') ?></div>
    </div></div>
  </div>
</div>
<button class="btn btn-primary btn-lg"><i class="bi bi-save me-1"></i><?= t('Enregistrer les paramètres', 'Save settings') ?></button>
</form>
<div class="card mt-4"><div class="card-body small text-muted d-flex flex-wrap justify-content-between gap-2">
  <span><strong><?= e(APP_NAME) ?></strong> v<?= APP_VERSION ?> · PHP <?= PHP_VERSION ?></span>
  <span><?= t('Développé par', 'Developed by') ?> <a href="<?= APP_AUTHOR_CONTACT ?>" target="_blank" rel="noopener"><?= e(APP_AUTHOR) ?></a> · <?= t('Support et licence : WhatsApp +237 680 03 24 38', 'Support and licensing: WhatsApp +237 680 03 24 38') ?></span>
</div></div>
<?php include ROOT_PATH . '/includes/footer.php'; ?>
