<?php
/**
 * KPI Manager — Authentication, roles and permissions
 *
 * Developed by Ing. DJOUAKEP DIEKEP Junior
 * © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
declare(strict_types=1);

const ROLES = ['superadmin', 'admin', 'director', 'manager', 'employee'];

function role_label(string $role): string
{
    return match ($role) {
        'superadmin' => t('Super administrateur', 'Super administrator'),
        'admin'      => t('Administrateur RH', 'HR administrator'),
        'director'   => t('Direction', 'Management'),
        'manager'    => t('Manager', 'Manager'),
        default      => t('Collaborateur', 'Employee'),
    };
}

/** Permission matrix */
function can(string $perm, ?array $u = null): bool
{
    $u = $u ?? current_user();
    if (!$u) return false;
    $r = $u['role'];
    $matrix = [
        'settings'        => ['superadmin'],
        'audit'           => ['superadmin'],
        'users'           => ['superadmin', 'admin'],
        'structure'       => ['superadmin', 'admin'],
        'templates'       => ['superadmin', 'admin'],
        'campaigns'       => ['superadmin', 'admin'],
        'view_all'        => ['superadmin', 'admin', 'director'],
        'final_validate'  => ['superadmin', 'admin', 'director'],
        'review_team'     => ['superadmin', 'admin', 'director', 'manager'],
        'reports'         => ['superadmin', 'admin', 'director', 'manager'],
        'export'          => ['superadmin', 'admin', 'director', 'manager'],
    ];
    return in_array($r, $matrix[$perm] ?? [], true);
}

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $user = one('SELECT u.*, en.name AS entity_name, p.title AS position_title
                         FROM users u
                         LEFT JOIN entities en ON en.id = u.entity_id
                         LEFT JOIN positions p ON p.id = u.position_id
                         WHERE u.id = ? AND u.is_active = 1', [$_SESSION['uid']]);
            if (!$user) {
                session_destroy();
            }
        }
    }
    return $user;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect('login.php');
    }
    // Session inactivity timeout: 60 minutes
    if (isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > 3600) {
        session_unset();
        flash('warning', t('Session expirée, veuillez vous reconnecter.', 'Session expired, please sign in again.'));
        redirect('login.php');
    }
    $_SESSION['last_seen'] = time();
    if (!empty($u['lang']) && empty($_SESSION['lang'])) {
        $_SESSION['lang'] = $u['lang'];
    }
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($u['must_change_password'] && !in_array($script, ['profile.php', 'logout.php'], true)) {
        flash('warning', t('Pour votre sécurité, choisissez un nouveau mot de passe.', 'For your security, please choose a new password.'));
        redirect('profile.php?force=1');
    }
    check_csrf();
    return $u;
}

function require_perm(string $perm): array
{
    $u = require_login();
    if (!can($perm, $u)) {
        http_response_code(403);
        flash('danger', t('Accès refusé.', 'Access denied.'));
        redirect('dashboard.php');
    }
    return $u;
}

/** IDs of users the current user may see (null = everyone) */
function visible_user_ids(array $u): ?array
{
    if (can('view_all', $u)) return null;
    if ($u['role'] === 'manager') {
        $ids = array_map('intval', array_column(all('SELECT id FROM users WHERE manager_id = ?', [$u['id']]), 'id'));
        $ids[] = (int)$u['id'];
        return $ids;
    }
    return [(int)$u['id']];
}

function can_see_user(array $u, int $targetId): bool
{
    $ids = visible_user_ids($u);
    return $ids === null || in_array($targetId, $ids, true);
}

/** SQL fragment restricting a user-id column to visible users */
function visibility_sql(array $u, string $col): string
{
    $ids = visible_user_ids($u);
    if ($ids === null) return '1=1';
    return $col . ' IN (' . implode(',', array_map('intval', $ids ?: [0])) . ')';
}

function attempt_login(string $email, string $password): array
{
    $user = one('SELECT * FROM users WHERE email = ?', [mb_strtolower(trim($email))]);
    if (!$user || !$user['is_active']) {
        password_verify($password, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG'); // constant time
        return [false, t('Email ou mot de passe incorrect.', 'Incorrect email or password.')];
    }
    if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
        $min = (int)ceil((strtotime($user['locked_until']) - time()) / 60);
        return [false, t("Compte bloqué temporairement. Réessayez dans $min min.", "Account temporarily locked. Try again in $min min.")];
    }
    if (!password_verify($password, $user['password_hash'])) {
        $fails = (int)$user['failed_logins'] + 1;
        $lock  = $fails >= 5 ? date('Y-m-d H:i:s', time() + 15 * 60) : null;
        q('UPDATE users SET failed_logins = ?, locked_until = ? WHERE id = ?', [$lock ? 0 : $fails, $lock, $user['id']]);
        audit('login_failed', $user['email']);
        return [false, t('Email ou mot de passe incorrect.', 'Incorrect email or password.')];
    }
    session_regenerate_id(true);
    $_SESSION['uid']       = (int)$user['id'];
    $chosen = $_SESSION['lang_chosen'] ?? null;
    $_SESSION['lang']      = $chosen ?: ($user['lang'] ?: 'fr');
    if ($chosen && $chosen !== $user['lang']) q('UPDATE users SET lang = ? WHERE id = ?', [$chosen, $user['id']]);
    $_SESSION['last_seen'] = time();
    q('UPDATE users SET failed_logins = 0, locked_until = NULL, last_login = NOW() WHERE id = ?', [$user['id']]);
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    audit('login', $user['email']);
    return [true, ''];
}

function full_name(?array $u): string
{
    if (!$u) return '—';
    return trim(($u['first_name'] ?? '') . ' ' . mb_strtoupper($u['last_name'] ?? ''));
}

function password_is_strong(string $p): bool
{
    return mb_strlen($p) >= 8 && preg_match('/[A-Za-z]/', $p) && preg_match('/\d/', $p);
}
