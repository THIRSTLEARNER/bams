<?php
declare(strict_types=1);

function bamstay_totp_base32_encode(string $bytes): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $buffer = 0;
    $bits = 0;
    $encoded = '';
    foreach (str_split($bytes) as $byte) {
        $buffer = ($buffer << 8) | ord($byte);
        $bits += 8;
        while ($bits >= 5) {
            $bits -= 5;
            $encoded .= $alphabet[($buffer >> $bits) & 31];
        }
        $buffer = $bits > 0 ? $buffer & ((1 << $bits) - 1) : 0;
    }
    if ($bits > 0) {
        $encoded .= $alphabet[($buffer << (5 - $bits)) & 31];
    }

    return $encoded;
}

function bamstay_totp_base32_decode(string $encoded): string
{
    $encoded = strtoupper(rtrim($encoded, '='));
    if ($encoded === '' || !preg_match('/^[A-Z2-7]+$/D', $encoded)) {
        throw new InvalidArgumentException('The authenticator secret is malformed.');
    }

    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $buffer = 0;
    $bits = 0;
    $decoded = '';
    foreach (str_split($encoded) as $character) {
        $buffer = ($buffer << 5) | strpos($alphabet, $character);
        $bits += 5;
        if ($bits >= 8) {
            $bits -= 8;
            $decoded .= chr(($buffer >> $bits) & 255);
        }
        $buffer = $bits > 0 ? $buffer & ((1 << $bits) - 1) : 0;
    }

    return $decoded;
}

function bamstay_totp_generate_secret(): string
{
    return bamstay_totp_base32_encode(random_bytes(20));
}

function bamstay_totp_code_at(string $secret, int $timestamp): string
{
    $counter = intdiv($timestamp, 30);
    $high = intdiv($counter, 0x100000000);
    $low = $counter & 0xFFFFFFFF;
    $digest = hash_hmac('sha1', pack('N2', $high, $low), bamstay_totp_base32_decode($secret), true);
    $offset = ord($digest[19]) & 0x0F;
    $binary = unpack('Nvalue', substr($digest, $offset, 4))['value'] & 0x7FFFFFFF;

    return sprintf('%06d', $binary % 1000000);
}

function bamstay_totp_matching_counter(string $secret, string $code, ?int $timestamp = null): ?int
{
    if (!preg_match('/^\d{6}$/D', $code)) {
        return null;
    }

    $currentCounter = intdiv($timestamp ?? time(), 30);
    foreach ([$currentCounter - 1, $currentCounter, $currentCounter + 1] as $counter) {
        $expected = bamstay_totp_code_at($secret, $counter * 30);
        if (hash_equals($expected, $code)) {
            return $counter;
        }
    }

    return null;
}

function bamstay_two_factor_provisioning_uri(string $email, string $secret): string
{
    $issuer = 'BAMStay';
    $label = rawurlencode($issuer . ':' . $email);
    $query = http_build_query([
        'secret' => $secret,
        'issuer' => $issuer,
        'algorithm' => 'SHA1',
        'digits' => 6,
        'period' => 30,
    ], '', '&', PHP_QUERY_RFC3986);

    return 'otpauth://totp/' . $label . '?' . $query;
}

function bamstay_two_factor_begin_login(
    string $role,
    int $accountId,
    string $email,
    bool $remember,
    bool $needsSetup
): string {
    if (!in_array($role, ['admin', 'tenant'], true) || $accountId < 1) {
        throw new InvalidArgumentException('Cannot start two-factor sign-in for an invalid account.');
    }

    session_regenerate_id(true);
    unset(
        $_SESSION['portal_user'],
        $_SESSION['two_factor_verified_for'],
        $_SESSION['two_factor_recovery_codes'],
        $_SESSION['two_factor_recovery_mode'],
        $_SESSION['two_factor_setup_secret']
    );
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['two_factor_pending'] = [
        'role' => $role,
        'account_id' => $accountId,
        'email' => $email,
        'remember' => $remember && $role === 'tenant' && !$needsSetup,
        'mode' => $needsSetup ? 'setup' : 'challenge',
        'started_at' => time(),
    ];
    if ($needsSetup) {
        $_SESSION['two_factor_setup_secret'] = bamstay_totp_generate_secret();
    }

    return $needsSetup ? '/two-factor/setup' : '/two-factor/challenge';
}

function bamstay_two_factor_pending(?string $mode = null): ?array
{
    $pending = $_SESSION['two_factor_pending'] ?? null;
    if (
        !is_array($pending)
        || !isset($pending['role'], $pending['account_id'], $pending['email'], $pending['mode'], $pending['started_at'])
        || !in_array($pending['role'], ['admin', 'tenant'], true)
        || !in_array($pending['mode'], ['setup', 'challenge'], true)
        || (int) $pending['account_id'] < 1
        || (int) $pending['started_at'] < time() - 600
    ) {
        unset($_SESSION['two_factor_pending'], $_SESSION['two_factor_setup_secret']);
        return null;
    }

    if ($mode !== null && $pending['mode'] !== $mode) {
        return null;
    }

    return $pending;
}

function bamstay_two_factor_store_credential(
    PDO $pdo,
    string $role,
    int $accountId,
    string $secret,
    int $counter
): void {
    $statement = $pdo->prepare(
        'INSERT INTO two_factor_credentials
            (account_role, account_id, secret_encrypted, last_used_counter, confirmed_at)
         VALUES (:role, :account_id, :secret_encrypted, :counter, CURRENT_TIMESTAMP)'
    );
    $statement->execute([
        ':role' => $role,
        ':account_id' => $accountId,
        ':secret_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString($secret),
        ':counter' => $counter,
    ]);
}

function bamstay_two_factor_new_recovery_codes(PDO $pdo, string $role, int $accountId): array
{
    if (!in_array($role, ['admin', 'tenant'], true) || $accountId < 1) {
        throw new InvalidArgumentException('Cannot issue recovery codes for an invalid account.');
    }

    $delete = $pdo->prepare(
        'DELETE FROM two_factor_recovery_codes WHERE account_role = :role AND account_id = :account_id'
    );
    $delete->execute([':role' => $role, ':account_id' => $accountId]);

    $insert = $pdo->prepare(
        'INSERT INTO two_factor_recovery_codes (account_role, account_id, code_hash, created_at)
         VALUES (:role, :account_id, :code_hash, CURRENT_TIMESTAMP)'
    );
    $codes = [];
    for ($index = 0; $index < 10; $index++) {
        $rawCode = strtoupper(bin2hex(random_bytes(12)));
        $code = implode('-', str_split($rawCode, 4));
        $insert->execute([
            ':role' => $role,
            ':account_id' => $accountId,
            ':code_hash' => hash('sha256', $rawCode),
        ]);
        $codes[] = $code;
    }

    return $codes;
}

function bamstay_two_factor_finish_login(PDO $pdo): ?string
{
    $pending = bamstay_two_factor_pending();
    if ($pending === null) {
        return null;
    }

    if ($pending['role'] === 'admin') {
        $query = $pdo->prepare(
            'SELECT id, email FROM admin_users WHERE id = :id AND is_active = 1 LIMIT 1'
        );
        $query->execute([':id' => $pending['account_id']]);
        $account = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($account)) {
            return null;
        }

        $user = [
            'id' => (int) $account['id'],
            'role' => 'admin',
            'tenant_id' => null,
            'email' => (string) $account['email'],
            'must_change_password' => false,
            'auth_version' => 0,
        ];
    } else {
        $query = $pdo->prepare(
            "SELECT t.id, t.email, t.must_change_password, t.auth_version,
                    (t.temporary_password_expires_at IS NULL OR t.temporary_password_expires_at > :now_utc) AS temporary_password_valid
             FROM tenants t
             WHERE t.id = :id AND t.status = 'active' LIMIT 1"
        );
        $query->execute([
            ':id' => $pending['account_id'],
            ':now_utc' => gmdate('Y-m-d H:i:s'),
        ]);
        $account = $query->fetch(PDO::FETCH_ASSOC);
        if (
            !is_array($account)
            || ((bool) $account['must_change_password'] && !(bool) $account['temporary_password_valid'])
        ) {
            return null;
        }

        $user = [
            'id' => (int) $account['id'],
            'role' => 'tenant',
            'tenant_id' => (int) $account['id'],
            'email' => (string) $account['email'],
            'must_change_password' => (bool) $account['must_change_password'],
            'auth_version' => (int) $account['auth_version'],
        ];
    }

    session_regenerate_id(true);
    unset(
        $_SESSION['two_factor_pending'],
        $_SESSION['two_factor_setup_secret'],
        $_SESSION['two_factor_recovery_codes'],
        $_SESSION['two_factor_recovery_mode']
    );
    $_SESSION['portal_user'] = $user;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['two_factor_verified_for'] = $pending['role'] . ':' . (int) $pending['account_id'];

    if ($user['role'] === 'tenant' && $user['must_change_password']) {
        return 'change_password.php';
    }
    return 'dashboard.php';
}

function bamstay_two_factor_verify_account_code(
    PDO $pdo,
    string $role,
    int $accountId,
    string $encryptedSecret,
    string $code
): bool {
    if (!in_array($role, ['admin', 'tenant'], true) || $accountId < 1 || strlen($code) > 32) {
        return false;
    }

    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $pdo->beginTransaction();
    try {
        $credentialQuery = $pdo->prepare(
            'SELECT secret_encrypted, last_used_counter
             FROM two_factor_credentials
             WHERE account_role = :role AND account_id = :account_id'
             . ($driver === 'sqlite' ? '' : ' FOR UPDATE')
        );
        $credentialQuery->execute([':role' => $role, ':account_id' => $accountId]);
        $credential = $credentialQuery->fetch(PDO::FETCH_ASSOC);
        if (!is_array($credential) || !hash_equals((string) $credential['secret_encrypted'], $encryptedSecret)) {
            $pdo->commit();
            return false;
        }

        $secret = \Illuminate\Support\Facades\Crypt::decryptString($encryptedSecret);
        $counter = bamstay_totp_matching_counter($secret, $code);
        if ($counter !== null) {
            $update = $pdo->prepare(
                'UPDATE two_factor_credentials SET last_used_counter = :counter
                 WHERE account_role = :role AND account_id = :account_id
                   AND (last_used_counter IS NULL OR last_used_counter < :previous_counter)'
            );
            $update->execute([
                ':counter' => $counter,
                ':role' => $role,
                ':account_id' => $accountId,
                ':previous_counter' => $counter,
            ]);
            $verified = $update->rowCount() === 1;
            $pdo->commit();
            return $verified;
        }

        $recoveryCode = strtoupper((string) preg_replace('/[\s-]/', '', trim($code)));
        if (!preg_match('/^[A-F0-9]{24}$/D', $recoveryCode)) {
            $pdo->commit();
            return false;
        }
        $consume = $pdo->prepare(
            'DELETE FROM two_factor_recovery_codes
             WHERE account_role = :role AND account_id = :account_id AND code_hash = :code_hash'
        );
        $consume->execute([
            ':role' => $role,
            ':account_id' => $accountId,
            ':code_hash' => hash('sha256', $recoveryCode),
        ]);
        $verified = $consume->rowCount() === 1;
        $pdo->commit();
        return $verified;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
