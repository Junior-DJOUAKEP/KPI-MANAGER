<?php
/**
 * KPI Manager — User management (create, edit, reset password, deactivate, CSV import)
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_perm('users');

function temp_password(): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
    $p = '';
    for ($i = 0; $i < 10; $i++) $p .= $chars[random_int(0, strlen($chars) - 1)];
    return $p . random_int(10, 99);
}
/** Roles the current user may assign */
function assignable_roles(array $u): array
{
    return $u['role'] === 'superadmin' ? ROLES : array_values(array_diff(ROLES, ['superadmin']));
}

if (isset($_GET['template'])) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="modele_import_utilisateurs.csv"');
    echo "\xEF\xBB\xBF" . "matricule;prenom;nom;email;role;entite;poste;email_manager;date_embauche\n";
    echo "EMP-500;Jean;Dupont;jean.dupont@entreprise.cm;employee;Commercial;Commercial terrain;manager@entreprise.cm;2024-03-01\n";
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $target = $id ? one('SELECT * FROM users WHERE id = ?', [$id]) : null;
        if ($target && $target['role'] === 'superadmin' && $u['role'] !== 'superadmin') { flash('danger', t('Accès refusé.', 'Access denied.')); redirect('admin/users.php'); }
        $data = [
            'employee_code' => trim((string)($_POST['employee_code'] ?? '')) ?: null,
            'first_name' => trim((string)($_POST['first_name'] ?? '')),
            'last_name' => trim((string)($_POST['last_name'] ?? '')),
            'email' => mb_strtolower(trim((string)($_POST['email'] ?? ''))),
            'role' => in_array($_POST['role'] ?? '', assignable_roles($u), true) ? $_POST['role'] : 'employee',
            'entity_id' => (int)($_POST['entity_id'] ?? 0) ?: null,
            'position_id' => (int)($_POST['position_id'] ?? 0) ?: null,
            'manager_id' => (int)($_POST['manager_id'] ?? 0) ?: null,
            'hire_date' => strtotime((string)($_POST['hire_date'] ?? '')) ? $_POST['hire_date'] : null,
            'phone' => trim((string)($_POST['phone'] ?? '')) ?: null,
        ];
        if ($id && $data['manager_id'] === $id) $data['manager_id'] = null;
        if ($data['first_name'] === '' || $data['last_name'] === '' || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            flash('danger', t('Prénom, nom et email valide sont obligatoires.', 'First name, last name and a valid email are required.'));
            redirect('admin/users.php?edit=' . ($id ?: 'new'));
        }
        if (val('SELECT id FROM users WHERE email = ? AND id <> ?', [$data['email'], $id])) { flash('danger', t('Cet email est déjà utilisé.', 'This email is already in use.')); redirect('admin/users.php?edit=' . ($id ?: 'new')); }
        if ($data['employee_code'] && val('SELECT id FROM users WHERE employee_code = ? AND id <> ?', [$data['employee_code'], $id])) { flash('danger', t('Ce matricule est déjà utilisé.', 'This employee ID is already in use.')); redirect('admin/users.php?edit=' . ($id ?: 'new')); }
        if ($target && (int)$target['id'] === (int)$u['id']) $data['role'] = $u['role']; // cannot change own role
        if ($target) {
            $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
            q("UPDATE users SET $sets WHERE id = ?", [...array_values($data), $id]);
            // Keep open evaluations pointing to the current manager
            q("UPDATE evaluations SET manager_id = ? WHERE user_id = ? AND status IN ('draft','returned','submitted')", [$data['manager_id'], $id]);
            audit('user_updated', $data['email']);
            flash('success', t('Utilisateur mis à jour.', 'User updated.'));
        } else {
            $pwd = temp_password();
            $data['password_hash'] = password_hash($pwd, PASSWORD_DEFAULT);
            $data['must_change_password'] = 1;
            $data['lang'] = setting('default_lang', 'fr');
            q('INSERT INTO users (' . implode(',', array_keys($data)) . ') VALUES (' . implode(',', array_fill(0, count($data), '?')) . ')', array_values($data));
            audit('user_created', $data['email']);
            $_SESSION['temp_pwd'] = [$data['email'], $pwd];
            flash('success', t('Utilisateur créé.', 'User created.'));
        }
        redirect('admin/users.php');
    }
    $id = (int)($_POST['id'] ?? 0);
    $target = one('SELECT * FROM users WHERE id = ?', [$id]);
    if ($target && ($target['role'] !== 'superadmin' || $u['role'] === 'superadmin') && (int)$target['id'] !== (int)$u['id']) {
        if ($action === 'reset') {
            $pwd = temp_password();
            q('UPDATE users SET password_hash = ?, must_change_password = 1, failed_logins = 0, locked_until = NULL WHERE id = ?', [password_hash($pwd, PASSWORD_DEFAULT), $id]);
            audit('password_reset', $target['email']);
            $_SESSION['temp_pwd'] = [$target['email'], $pwd];
        } elseif ($action === 'toggle') {
            q('UPDATE users SET is_active = 1 - is_active WHERE id = ?', [$id]);
            audit($target['is_active'] ? 'user_deactivated' : 'user_activated', $target['email']);
            flash('success', $target['is_active'] ? t('Compte désactivé.', 'Account deactivated.') : t('Compte réactivé.', 'Account reactivated.'));
        }
    }
    if ($action === 'import' && !empty($_FILES['csv']['tmp_name']) && is_uploaded_file($_FILES['csv']['tmp_name'])) {
        $fh = fopen($_FILES['csv']['tmp_name'], 'r');
        $first = fgets($fh); rewind($fh);
        $sep = substr_count((string)$first, ';') >= substr_count((string)$first, ',') ? ';' : ',';
        $header = array_map(fn($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$h))), fgetcsv($fh, 0, $sep) ?: []);
        $map = array_flip($header);
        $need = ['prenom', 'nom', 'email'];
        if (array_diff($need, $header)) {
            flash('danger', t('Colonnes obligatoires : prenom, nom, email. Téléchargez le modèle.', 'Required columns: prenom, nom, email. Download the template.'));
            redirect('admin/users.php');
        }
        $created = 0; $updated = 0; $errors = []; $pending = []; $passwords = [];
        $line = 1;
        while (($row = fgetcsv($fh, 0, $sep)) !== false) {
            $line++;
            $g = fn($k) => isset($map[$k]) ? trim((string)($row[$map[$k]] ?? '')) : '';
            $email = mb_strtolower($g('email'));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $g('prenom') === '' || $g('nom') === '') { $errors[] = t('Ligne ', 'Line ') . $line; continue; }
            $entity = $g('entite') !== '' ? (val('SELECT id FROM entities WHERE name = ?', [$g('entite')]) ?: null) : null;
            if ($g('entite') !== '' && !$entity) { q('INSERT INTO entities (name) VALUES (?)', [$g('entite')]); $entity = (int)db()->lastInsertId(); }
            $pos = $g('poste') !== '' ? (val('SELECT id FROM positions WHERE title = ?', [$g('poste')]) ?: null) : null;
            if ($g('poste') !== '' && !$pos) { q('INSERT INTO positions (title) VALUES (?)', [$g('poste')]); $pos = (int)db()->lastInsertId(); }
            $role = in_array($g('role'), assignable_roles($u), true) ? $g('role') : 'employee';
            $hire = strtotime($g('date_embauche')) ? date('Y-m-d', strtotime($g('date_embauche'))) : null;
            $existing = val('SELECT id FROM users WHERE email = ?', [$email]);
            if ($existing) {
                q('UPDATE users SET employee_code = COALESCE(NULLIF(?,""), employee_code), first_name = ?, last_name = ?, entity_id = COALESCE(?, entity_id), position_id = COALESCE(?, position_id), hire_date = COALESCE(?, hire_date) WHERE id = ? AND role <> "superadmin"',
                  [$g('matricule'), $g('prenom'), $g('nom'), $entity, $pos, $hire, $existing]);
                $updated++;
            } else {
                $pwd = temp_password();
                try {
                    q('INSERT INTO users (employee_code, first_name, last_name, email, password_hash, role, entity_id, position_id, hire_date, must_change_password, lang) VALUES (?,?,?,?,?,?,?,?,?,1,?)',
                      [$g('matricule') ?: null, $g('prenom'), $g('nom'), $email, password_hash($pwd, PASSWORD_DEFAULT), $role, $entity, $pos, $hire, setting('default_lang', 'fr')]);
                    $created++;
                    $passwords[] = [$email, $pwd];
                } catch (Throwable $e) { $errors[] = t('Ligne ', 'Line ') . $line; continue; }
            }
            if ($g('email_manager') !== '') $pending[$email] = mb_strtolower($g('email_manager'));
        }
        fclose($fh);
        foreach ($pending as $email => $mgr) {
            $mid = val('SELECT id FROM users WHERE email = ?', [$mgr]);
            if ($mid) q('UPDATE users SET manager_id = ? WHERE email = ? AND id <> ?', [$mid, $email, $mid]);
        }
        audit('users_imported', "$created / $updated");
        $_SESSION['import_pwds'] = $passwords;
        flash('success', sprintf(t('Import terminé : %d créé(s), %d mis à jour.', 'Import complete: %d created, %d updated.'), $created, $updated) . ($errors ? ' ' . t('Lignes ignorées : ', 'Skipped lines: ') . implode(', ', $errors) : ''));
    }
    redirect('admin/users.php');
}

if (isset($_GET['download_pwds']) && !empty($_SESSION['import_pwds'])) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="mots_de_passe_provisoires.csv"');
    echo "\xEF\xBB\xBF" . "email;mot_de_passe_provisoire\n";
    foreach ($_SESSION['import_pwds'] as [$em, $pw]) echo "$em;$pw\n";
    unset($_SESSION['import_pwds']);
    exit;
}

$entities = all('SELECT id, name FROM entities ORDER BY name');
$positions = all('SELECT id, title FROM positions ORDER BY title');
$editing = null;
if (isset($_GET['edit'])) {
    $editing = $_GET['edit'] === 'new' ? ['id' => 0, 'employee_code' => '', 'first_name' => '', 'last_name' => '', 'email' => '', 'role' => 'employee', 'entity_id' => null, 'position_id' => null, 'manager_id' => null, 'hire_date' => '', 'phone' => '']
        : one('SELECT * FROM users WHERE id = ?', [(int)$_GET['edit']]);
}
$fq = trim((string)($_GET['q'] ?? '')); $fe = (int)($_GET['entity'] ?? 0); $fr = (string)($_GET['role'] ?? '');
$where = ['1=1']; $params = [];
if ($fq !== '') { $where[] = '(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.employee_code LIKE ?)'; array_push($params, "%$fq%", "%$fq%", "%$fq%", "%$fq%"); }
if ($fe) { $where[] = 'u.entity_id = ?'; $params[] = $fe; }
if ($fr && in_array($fr, ROLES, true)) { $where[] = 'u.role = ?'; $params[] = $fr; }
$users = all('SELECT u.*, en.name entity, p.title position, m.first_name m_first, m.last_name m_last FROM users u LEFT JOIN entities en ON en.id = u.entity_id LEFT JOIN positions p ON p.id = u.position_id LEFT JOIN users m ON m.id = u.manager_id WHERE ' . implode(' AND ', $where) . ' ORDER BY u.is_active DESC, u.last_name', $params);
$managers = all("SELECT id, first_name, last_name FROM users WHERE is_active = 1 AND role IN ('superadmin','admin','director','manager') ORDER BY last_name");
$tempPwd = $_SESSION['temp_pwd'] ?? null; unset($_SESSION['temp_pwd']);
$pageTitle = t('Utilisateurs', 'Users');
$activeNav = 'users';
include ROOT_PATH . '/includes/header.php';
?>
<?php if ($tempPwd): ?>
  <div class="alert alert-info"><i class="bi bi-key me-1"></i><?= t('Mot de passe provisoire pour', 'Temporary password for') ?> <strong><?= e($tempPwd[0]) ?></strong> : <code class="fs-6 user-select-all"><?= e($tempPwd[1]) ?></code><br><small><?= t('Communiquez-le à la personne : il ne sera plus affiché. Elle devra le changer à sa première connexion.', 'Give it to the person: it will not be shown again. They must change it at first sign-in.') ?></small></div>
<?php endif; ?>
<?php if (!empty($_SESSION['import_pwds'])): ?>
  <div class="alert alert-info"><i class="bi bi-download me-1"></i><?= t('Les comptes importés ont des mots de passe provisoires.', 'Imported accounts have temporary passwords.') ?> <a href="?download_pwds=1" class="alert-link"><?= t('Télécharger la liste (une seule fois)', 'Download the list (one time only)') ?></a></div>
<?php endif; ?>

<?php if ($editing): ?>
<form class="card mb-4" method="post"><div class="card-header"><?= $editing['id'] ? t('Modifier', 'Edit') . ' — ' . e(full_name($editing)) : t('Nouvel utilisateur', 'New user') ?></div><div class="card-body row g-3">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>">
  <div class="col-md-2"><label class="form-label"><?= t('Matricule', 'Employee ID') ?></label><input class="form-control" name="employee_code" value="<?= e($editing['employee_code']) ?>"></div>
  <div class="col-md-3"><label class="form-label"><?= t('Prénom', 'First name') ?></label><input class="form-control" name="first_name" value="<?= e($editing['first_name']) ?>" required></div>
  <div class="col-md-3"><label class="form-label"><?= t('Nom', 'Last name') ?></label><input class="form-control" name="last_name" value="<?= e($editing['last_name']) ?>" required></div>
  <div class="col-md-4"><label class="form-label">Email</label><input class="form-control" type="email" name="email" value="<?= e($editing['email']) ?>" required></div>
  <div class="col-md-3"><label class="form-label"><?= t('Rôle', 'Role') ?></label><select class="form-select" name="role" <?= (int)$editing['id'] === (int)$u['id'] ? 'disabled' : '' ?>><?php foreach (assignable_roles($u) as $r): ?><option value="<?= $r ?>" <?= $r === $editing['role'] ? 'selected' : '' ?>><?= e(role_label($r)) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label"><?= t('Entité', 'Unit') ?></label><select class="form-select" name="entity_id"><option value=""></option><?php foreach ($entities as $en): ?><option value="<?= $en['id'] ?>" <?= $en['id'] == $editing['entity_id'] ? 'selected' : '' ?>><?= e($en['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label"><?= t('Poste', 'Position') ?></label><select class="form-select" name="position_id"><option value=""></option><?php foreach ($positions as $p): ?><option value="<?= $p['id'] ?>" <?= $p['id'] == $editing['position_id'] ? 'selected' : '' ?>><?= e($p['title']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label"><?= t('Manager (évaluateur)', 'Manager (reviewer)') ?></label><select class="form-select" name="manager_id"><option value=""></option><?php foreach ($managers as $m): if ($m['id'] == $editing['id']) continue; ?><option value="<?= $m['id'] ?>" <?= $m['id'] == $editing['manager_id'] ? 'selected' : '' ?>><?= e($m['last_name'] . ' ' . $m['first_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label"><?= t("Date d'embauche", 'Hire date') ?></label><input class="form-control" type="date" name="hire_date" value="<?= e($editing['hire_date']) ?>"></div>
  <div class="col-md-3"><label class="form-label"><?= t('Téléphone', 'Phone') ?></label><input class="form-control" name="phone" value="<?= e($editing['phone']) ?>"></div>
  <div class="col-12 d-flex gap-2"><button class="btn btn-primary"><?= t('Enregistrer', 'Save') ?></button><a class="btn btn-light" href="users.php"><?= t('Annuler', 'Cancel') ?></a>
    <?php if (!$editing['id']): ?><span class="small text-muted align-self-center"><?= t('Un mot de passe provisoire sera généré.', 'A temporary password will be generated.') ?></span><?php endif; ?></div>
</div></form>
<?php endif; ?>

<div class="page-actions">
  <form class="d-flex flex-wrap gap-2" method="get">
    <input class="form-control" style="width:220px" name="q" value="<?= e($fq) ?>" placeholder="<?= e(t('Rechercher…', 'Search…')) ?>">
    <select class="form-select" style="width:180px" name="entity"><option value="0"><?= t('Toutes les entités', 'All units') ?></option><?php foreach ($entities as $en): ?><option value="<?= $en['id'] ?>" <?= $en['id'] == $fe ? 'selected' : '' ?>><?= e($en['name']) ?></option><?php endforeach; ?></select>
    <select class="form-select" style="width:170px" name="role"><option value=""><?= t('Tous les rôles', 'All roles') ?></option><?php foreach (ROLES as $r): ?><option value="<?= $r ?>" <?= $r === $fr ? 'selected' : '' ?>><?= e(role_label($r)) ?></option><?php endforeach; ?></select>
    <button class="btn btn-light"><i class="bi bi-funnel"></i></button>
  </form>
  <div class="d-flex gap-2">
    <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#importModal"><i class="bi bi-upload"></i> <?= t('Importer (CSV)', 'Import (CSV)') ?></button>
    <a class="btn btn-primary" href="?edit=new"><i class="bi bi-person-plus"></i> <?= t('Nouvel utilisateur', 'New user') ?></a>
  </div>
</div>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th><?= t('Nom', 'Name') ?></th><th><?= t('Rôle', 'Role') ?></th><th><?= t('Entité / poste', 'Unit / position') ?></th><th>Manager</th><th><?= t('Dernière connexion', 'Last sign-in') ?></th><th></th></tr></thead>
  <tbody><?php foreach ($users as $r): ?>
    <tr class="<?= $r['is_active'] ? '' : 'opacity-50' ?>">
      <td><div class="fw-semibold"><?= e(full_name($r)) ?><?= $r['is_active'] ? '' : ' <span class="badge text-bg-secondary">' . t('Inactif', 'Inactive') . '</span>' ?></div><div class="small text-muted"><?= e(($r['employee_code'] ? $r['employee_code'] . ' · ' : '') . $r['email']) ?></div></td>
      <td><span class="badge bg-brand-soft"><?= e(role_label($r['role'])) ?></span></td>
      <td class="small"><?= e($r['entity'] ?? '—') ?><div class="text-muted"><?= e($r['position'] ?? '') ?></div></td>
      <td class="small"><?= $r['m_first'] ? e($r['m_first'] . ' ' . mb_strtoupper($r['m_last'])) : '—' ?></td>
      <td class="small"><?= fmt_date($r['last_login'], true) ?></td>
      <td class="text-end text-nowrap">
        <?php if ($r['role'] !== 'superadmin' || $u['role'] === 'superadmin'): ?>
        <a class="btn btn-sm btn-light" href="?edit=<?= $r['id'] ?>" title="<?= e(t('Modifier', 'Edit')) ?>"><i class="bi bi-pencil"></i></a>
        <?php if ((int)$r['id'] !== (int)$u['id']): ?>
        <form method="post" class="d-inline" data-confirm="<?= e(t('Générer un nouveau mot de passe provisoire ?', 'Generate a new temporary password?')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-light" name="action" value="reset" title="<?= e(t('Réinitialiser le mot de passe', 'Reset password')) ?>"><i class="bi bi-key"></i></button></form>
        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-light <?= $r['is_active'] ? 'text-danger' : 'text-success' ?>" name="action" value="toggle" title="<?= e($r['is_active'] ? t('Désactiver', 'Deactivate') : t('Réactiver', 'Reactivate')) ?>"><i class="bi bi-<?= $r['is_active'] ? 'person-x' : 'person-check' ?>"></i></button></form>
        <?php endif; endif; ?>
      </td></tr>
  <?php endforeach; ?></tbody></table></div>
  <div class="card-body border-top small text-muted"><?= count($users) ?> <?= t('utilisateur(s)', 'user(s)') ?></div></div>

<div class="modal fade" id="importModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="post" enctype="multipart/form-data">
  <?= csrf_field() ?><input type="hidden" name="action" value="import">
  <div class="modal-header"><h5 class="modal-title"><?= t('Importer des utilisateurs', 'Import users') ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <p class="small"><?= t('Fichier CSV (séparateur ; ou ,) avec les colonnes : matricule, prenom, nom, email, role, entite, poste, email_manager, date_embauche. Les entités et postes inconnus sont créés automatiquement. Un email déjà présent met à jour le compte.', 'CSV file (; or , separator) with columns: matricule, prenom, nom, email, role, entite, poste, email_manager, date_embauche. Unknown units and positions are created automatically. An existing email updates the account.') ?></p>
    <a class="btn btn-sm btn-light mb-3" href="?template=1"><i class="bi bi-download"></i> <?= t('Télécharger le modèle', 'Download the template') ?></a>
    <input class="form-control" type="file" name="csv" accept=".csv,text/csv" required>
  </div>
  <div class="modal-footer"><button class="btn btn-primary"><?= t('Importer', 'Import') ?></button></div>
</form></div></div>
<?php include ROOT_PATH . '/includes/footer.php'; ?>
