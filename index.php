<?php
/**
 * KPI Manager — Entry point
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
require __DIR__ . '/includes/bootstrap.php';
redirect(current_user() ? 'dashboard.php' : 'login.php');
