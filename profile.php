<?php
/**
 * KPI Manager — My profile (password, saved signature, language)
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'password') {
        $cur = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['new'] ?? '');
        $hash = val('SELECT password_hash FROM users WHERE id = ?', [$u['id']]);
        if (!password_verify($cur, $hash)) {
            flash('danger', t('Mot de passe actuel incorrect.', 'Current password is incorrect.'));
        } elseif (!password_is_strong($new)) {
            flash('danger', t('Le nouveau mot de passe doit contenir au moins 8 caractères, avec lettres et chiffres.', 'The new password must have at least 8 characters, with letters and digits.'));
        } elseif ($new !== ($_POST['confirm'] ?? '')) {
            flash('danger', t('La confirmation ne correspond pas.', 'Confirmation does not match.'));
        } elseif (password_verify($new, $hash)) {
            flash('danger', t("Choisissez un mot de passe différent de l'actuel.", 'Choose a password different from the current one.'));
        } else {
            q('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
            audit('password_changed');
            flash('success', t('Mot de passe modifié.', 'Password updated.'));
            redirect('dashboard.php');
        }
    } elseif ($action === 'signature') {
        $sig = (string)($_POST['signature'] ?? '');
        if (isset($_POST['remove'])) {
            q('UPDATE users SET signature = NULL WHERE id = ?', [$u['id']]);
            flash('success', t('Signature supprimée.', 'Signature removed.'));
        } elseif (valid_signature($sig)) {
            q('UPDATE users SET signature = ? WHERE id = ?', [$sig, $u['id']]);
            audit('signature_saved');
            flash('success', t('Signature enregistrée. Elle vous sera proposée lors des validations.', 'Signature saved. It will be offered when you sign evaluations.'));
        } else {
            flash('danger', t('Veuillez dessiner votre signature.', 'Please draw your signature.'));
        }
    }
    redirect('profile.php' . (isset($_GET['force']) ? '?force=1' : ''));
}

$pageTitle = t('Mon profil', 'My profile');
$activeNav = '';
$u = one('SELECT u.*, en.name AS entity_name, p.title AS position_title, m.first_name AS m_first, m.last_name AS m_last
          FROM users u LEFT JOIN entities en ON en.id = u.entity_id LEFT JOIN positions p ON p.id = u.position_id LEFT JOIN users m ON m.id = u.manager_id WHERE u.id = ?', [$u['id']]);
include __DIR__ . '/includes/header.php';
?>
<div class="row g-4">
  <div class="col-lg-4">
    <div class="card"><div class="card-body text-center p-4">
      <div class="avatar mx-auto mb-3" style="width:72px;height:72px;font-size:1.6rem"><?= e(mb_strtoupper(mb_substr($u['first_name'], 0, 1) . mb_substr($u['last_name'], 0, 1))) ?></div>
      <h2 class="h5 mb-0"><?= e(full_name($u)) ?></h2>
      <div class="text-muted"><?= e($u['position_title'] ?? '') ?></div>
      <span class="badge bg-brand-soft mt-2"><?= e(role_label($u['role'])) ?></span>
      <hr>
      <dl class="row text-start small mb-0">
        <dt class="col-5"><?= t('Matricule', 'Employee ID') ?></dt><dd class="col-7"><?= e($u['employee_code'] ?? '—') ?></dd>
        <dt class="col-5">Email</dt><dd class="col-7 text-break"><?= e($u['email']) ?></dd>
        <dt class="col-5"><?= t('Entité', 'Unit') ?></dt><dd class="col-7"><?= e($u['entity_name'] ?? '—') ?></dd>
        <dt class="col-5"><?= t('Manager', 'Manager') ?></dt><dd class="col-7"><?= $u['m_first'] ? e($u['m_first'] . ' ' . mb_strtoupper($u['m_last'])) : '—' ?></dd>
        <dt class="col-5"><?= t('Dernière connexion', 'Last sign-in') ?></dt><dd class="col-7"><?= fmt_date($u['last_login'], true) ?></dd>
      </dl>
    </div></div>
  </div>
  <div class="col-lg-8">
    <div class="card mb-4">
      <div class="card-header"><i class="bi bi-key me-1"></i> <?= t('Changer mon mot de passe', 'Change my password') ?></div>
      <div class="card-body">
        <?php if (!empty($u['must_change_password'])): ?><div class="alert alert-warning py-2"><?= t('Vous utilisez un mot de passe provisoire. Choisissez-en un nouveau pour continuer.', 'You are using a temporary password. Choose a new one to continue.') ?></div><?php endif; ?>
        <form method="post" class="row g-3">
          <?= csrf_field() ?><input type="hidden" name="action" value="password">
          <div class="col-md-4"><label class="form-label"><?= t('Mot de passe actuel', 'Current password') ?></label><input class="form-control" type="password" name="current" required autocomplete="current-password"></div>
          <div class="col-md-4"><label class="form-label"><?= t('Nouveau', 'New') ?></label><input class="form-control" type="password" name="new" minlength="8" required autocomplete="new-password"></div>
          <div class="col-md-4"><label class="form-label"><?= t('Confirmation', 'Confirm') ?></label><input class="form-control" type="password" name="confirm" minlength="8" required autocomplete="new-password"></div>
          <div class="col-12"><button class="btn btn-primary"><?= t('Enregistrer', 'Save') ?></button></div>
        </form>
      </div>
    </div>
    <div class="card">
      <div class="card-header"><i class="bi bi-pen me-1"></i> <?= t('Ma signature électronique', 'My electronic signature') ?></div>
      <div class="card-body">
        <p class="text-muted small"><?= t('Dessinez votre signature une fois : elle vous sera proposée à chaque soumission ou validation. Vous pouvez aussi signer à la main à chaque fois.', 'Draw your signature once: it will be offered on each submission or approval. You can also sign by hand each time.') ?></p>
        <?php if ($u['signature']): ?>
          <div class="mb-3"><span class="small text-muted d-block mb-1"><?= t('Signature actuelle', 'Current signature') ?></span><img class="sig-img border rounded p-2 bg-white" src="<?= e($u['signature']) ?>" alt=""></div>
        <?php endif; ?>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="signature"><input type="hidden" name="signature">
          <div class="sig-wrap mb-2" data-target="signature"><canvas></canvas><div class="sig-hint"><?= t('Signez ici avec la souris ou le doigt', 'Sign here with your mouse or finger') ?></div></div>
          <div class="d-flex gap-2">
            <button type="button" class="btn btn-light" data-clear="signature"><i class="bi bi-eraser"></i> <?= t('Effacer', 'Clear') ?></button>
            <button class="btn btn-primary"><?= t('Enregistrer ma signature', 'Save my signature') ?></button>
            <?php if ($u['signature']): ?><button class="btn btn-outline-danger ms-auto" name="remove" value="1"><?= t('Supprimer', 'Remove') ?></button><?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
