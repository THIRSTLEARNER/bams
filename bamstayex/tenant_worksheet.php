<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/security.php';
bamstay_start_session();
bamstay_require_portal_user();

header('Location: dashboard.php');
exit;
