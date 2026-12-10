<?php
/**
 * KPI Manager — Sign out
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require __DIR__ . '/includes/bootstrap.php';
if (!empty($_SESSION['uid'])) audit('logout');
$lang = $_SESSION['lang'] ?? 'fr';
$_SESSION = [];
session_destroy();
session_start();
$_SESSION['lang'] = $lang;
redirect('login.php');
