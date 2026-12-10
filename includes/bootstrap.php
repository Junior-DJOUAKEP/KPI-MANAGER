<?php
/**
 * KPI Manager — Application bootstrap
 * Session, configuration, database, language, security helpers.
 *
 * Developed by Ing. DJOUAKEP DIEKEP Junior
 * © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
declare(strict_types=1);

define('APP_NAME', 'KPI Manager');
define('APP_VERSION', '2.0.0');
define('APP_AUTHOR', 'Ing. DJOUAKEP DIEKEP Junior');
define('APP_AUTHOR_CONTACT', 'https://wa.me/237680032438');
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . '/uploads/evidences/');

/* ---------- Base URL (works in any folder, any domain) ---------- */
(function () {
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $root    = str_replace('\\', '/', ROOT_PATH);
    $rel     = ($docRoot !== '' && str_starts_with($root, $docRoot)) ? trim(substr($root, strlen($docRoot)), '/') : '';
    define('BASE_URL', ($https ? 'https' : 'http') . '://' . $host . ($rel !== '' ? '/' . $rel : ''));
})();

/* ---------- Configuration ---------- */
$configFile = ROOT_PATH . '/config/config.php';
if (!is_file($configFile)) {
    if (!defined('INSTALLER')) {
        header('Location: ' . BASE_URL . '/install/');
        exit;
    }
} else {
    require $configFile;
}
if (defined('APP_DEBUG') && APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
    ini_set('display_errors', '0');
}
date_default_timezone_set(defined('APP_TIMEZONE') ? APP_TIMEZONE : 'Africa/Douala');

/* ---------- Session ---------- */
if (session_status() === PHP_SESSION_NONE) {
    session_name('KPIMSESSID');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => str_starts_with(BASE_URL, 'https'),
    ]);
    session_start();
}

/* ---------- Database ---------- */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function one(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r ?: null;
}
function all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}
function val(string $sql, array $params = [])
{
    return q($sql, $params)->fetchColumn();
}

/* ---------- Settings (white-label) ---------- */
function setting(string $key, ?string $default = null): ?string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (all('SELECT skey, svalue FROM settings') as $r) {
                $cache[$r['skey']] = $r['svalue'];
            }
        } catch (Throwable $e) {
        }
    }
    return $cache[$key] ?? $default;
}
function set_setting(string $key, string $value): void
{
    q('INSERT INTO settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)', [$key, $value]);
}

/* ---------- Language (FR / EN) ---------- */
function lang(): string
{
    if (isset($_GET['lang']) && in_array($_GET['lang'], ['fr', 'en'], true)) {
        $_SESSION['lang'] = $_GET['lang'];
        $_SESSION['lang_chosen'] = $_GET['lang'];
        if (!empty($_SESSION['uid'])) {
            try { q('UPDATE users SET lang = ? WHERE id = ?', [$_GET['lang'], $_SESSION['uid']]); } catch (Throwable $e) {}
        }
    }
    return $_SESSION['lang'] ?? (defined('DB_NAME') ? (setting('default_lang', 'fr') ?: 'fr') : 'fr');
}
/** Translate: t('Texte français', 'English text') */
function t(string $fr, string $en): string
{
    return lang() === 'en' ? $en : $fr;
}

/* ---------- Output helpers ---------- */
function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}
function redirect(string $path): never
{
    header('Location: ' . (str_starts_with($path, 'http') ? $path : url($path)));
    exit;
}
function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}
function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}
function fmt_num($n, int $dec = 2): string
{
    if ($n === null || $n === '') return '—';
    return number_format((float)$n, $dec, lang() === 'en' ? '.' : ',', lang() === 'en' ? ',' : ' ');
}
function fmt_date(?string $d, bool $time = false): string
{
    if (!$d) return '—';
    $ts = strtotime($d);
    return $time ? date('d/m/Y H:i', $ts) : date('d/m/Y', $ts);
}
function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}
function check_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $sent = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
            http_response_code(419);
            exit(t('Session expirée. Rechargez la page.', 'Session expired. Please reload the page.'));
        }
    }
}

/* ---------- Audit & notifications ---------- */
function audit(string $action, string $details = ''): void
{
    try {
        q('INSERT INTO audit_log (user_id, action, details, ip) VALUES (?, ?, ?, ?)', [$_SESSION['uid'] ?? null, $action, mb_substr($details, 0, 2000), client_ip()]);
    } catch (Throwable $e) {
    }
}
function notify(int $userId, string $message, string $link = ''): void
{
    try {
        q('INSERT INTO notifications (user_id, message, link) VALUES (?, ?, ?)', [$userId, mb_substr($message, 0, 255), $link]);
    } catch (Throwable $e) {
    }
}

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/scoring.php';
require_once __DIR__ . '/evaluation.php';
