<?php
/**
 * KPI Manager — Download / delete a supporting document (access-controlled)
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login();
$f = one('SELECT ev.*, e.user_id, e.status FROM evidences ev JOIN evaluations e ON e.id = ev.evaluation_id WHERE ev.id = ?', [(int)($_GET['id'] ?? 0)]);
if (!$f || !can_see_user($u, (int)$f['user_id'])) {
    http_response_code(404);
    exit(t('Fichier introuvable.', 'File not found.'));
}
$path = UPLOAD_PATH . basename($f['stored_name']);

if (isset($_GET['delete'])) {
    if (!hash_equals(csrf_token(), (string)($_GET['csrf'] ?? '')) || (int)$f['user_id'] !== (int)$u['id'] || !in_array($f['status'], ['draft', 'returned'], true)) {
        http_response_code(403);
        exit(t('Action non autorisée.', 'Action not allowed.'));
    }
    if (is_file($path)) unlink($path);
    q('DELETE FROM evidences WHERE id = ?', [$f['id']]);
    flash('success', t('Fichier supprimé.', 'File deleted.'));
    redirect('evaluations/fill.php?id=' . $f['evaluation_id']);
}
if (!is_file($path)) {
    http_response_code(404);
    exit(t('Fichier introuvable.', 'File not found.'));
}
$inline = in_array(strtolower(pathinfo($f['stored_name'], PATHINFO_EXTENSION)), ['pdf', 'png', 'jpg', 'jpeg', 'webp'], true);
header('Content-Type: ' . ($f['mime'] ?: 'application/octet-stream'));
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace('"', '', $f['original_name']) . '"');
readfile($path);
