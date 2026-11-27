<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
bamstay_start_session();
bamstay_require_admin(true);

bamstay_json(['error' => 'Tenant worksheet review has been discontinued.'], 410);
