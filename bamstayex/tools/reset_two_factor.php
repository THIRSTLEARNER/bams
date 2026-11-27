<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/includes/security.php';

if ($argc !== 3 || !in_array($argv[1], ['admin', 'tenant'], true) || !filter_var($argv[2], FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php tools\\reset_two_factor.php <admin|tenant> <account-email>\n");
    exit(2);
}

$role = $argv[1];
$email = strtolower(trim($argv[2]));
fwrite(STDOUT, "Verify this account holder out of band before proceeding.\nType RESET to remove their two-factor credentials: ");
$confirmation = fgets(STDIN);
if (!is_string($confirmation) || trim($confirmation) !== 'RESET') {
    fwrite(STDERR, "Two-factor reset cancelled.\n");
    exit(1);
}

$pdo = bamstay_database();
$driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
$lockClause = $driver === 'sqlite' ? '' : ' FOR UPDATE';
$accountTable = $role === 'admin' ? 'admin_users' : 'tenants';
$activeCondition = $role === 'admin' ? 'is_active = 1' : "status = 'active'";

try {
    $pdo->beginTransaction();
    $accountQuery = $pdo->prepare(
        "SELECT id FROM {$accountTable} WHERE LOWER(email) = :email AND {$activeCondition} LIMIT 1{$lockClause}"
    );
    $accountQuery->execute([':email' => $email]);
    $accountId = $accountQuery->fetchColumn();
    if ($accountId === false) {
        $pdo->rollBack();
        fwrite(STDERR, "No active account matched that role and email.\n");
        exit(1);
    }

    foreach (['two_factor_recovery_codes', 'two_factor_credentials', 'remember_tokens'] as $table) {
        $delete = $pdo->prepare(
            "DELETE FROM {$table} WHERE account_role = :role AND account_id = :account_id"
        );
        $delete->execute([':role' => $role, ':account_id' => $accountId]);
    }
    if ($role === 'tenant') {
        $invalidateSessions = $pdo->prepare(
            'UPDATE tenants SET auth_version = auth_version + 1 WHERE id = :account_id'
        );
        $invalidateSessions->execute([':account_id' => $accountId]);
    }

    $pdo->commit();
    fwrite(STDOUT, "Two-factor credentials and remembered sessions were reset. ");
    fwrite(STDOUT, $role === 'admin'
        ? "The administrator must enroll again at next sign-in.\n"
        : "The tenant can sign in without two-factor authentication and may opt in again.\n");
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('BAMStay two-factor administrative reset failed: ' . $exception->getMessage());
    fwrite(STDERR, "Two-factor reset failed. Check the database and applied migrations.\n");
    exit(1);
}
