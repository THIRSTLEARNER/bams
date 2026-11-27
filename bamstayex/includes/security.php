<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/two_factor.php';

// Load .env into the process environment when nothing has hydrated it yet
// (direct PHP execution). Laravel hydrates .env itself, so values that are
// already set always win.
(static function (): void {
    $envFile = dirname(__DIR__) . '/.env';
    if (!is_file($envFile) || !is_readable($envFile)) {
        return;
    }
    $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim((string) $line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $separator = strpos($line, '=');
        if ($separator === false) {
            continue;
        }
        $key = trim(substr($line, 0, $separator));
        if ($key === '' || getenv($key) !== false || array_key_exists($key, $_ENV)) {
            continue;
        }
        $value = trim(substr($line, $separator + 1));
        $value = trim($value, " \t\n\r\0\x0B\"'");
        $_ENV[$key] = $value;
        putenv($key . '=' . $value);
    }
})();

function bamstay_apply_security_headers(): void
{
    // Session and CSRF helpers call this repeatedly; emitting headers after
    // output has started pollutes the response (and the CSRF token attribute).
    static $applied = false;
    if ($applied) {
        return;
    }
    $applied = true;

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Permissions-Policy: camera=(self), microphone=(), geolocation=()");
    header('Cache-Control: private, no-store, max-age=0, must-revalidate');
    header('Pragma: no-cache');
    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

function bamstay_start_session(): void
{
    bamstay_apply_security_headers();
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $secureCookie = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    if (function_exists('config')) {
        $configuredSecureCookie = config('session.secure');
        if (is_bool($configuredSecureCookie)) {
            $secureCookie = $configuredSecureCookie;
        }
    } elseif (filter_var(getenv('SESSION_SECURE_COOKIE') ?: null, FILTER_VALIDATE_BOOLEAN)) {
        $secureCookie = true;
    }

    session_start([
        'cookie_httponly' => true,
        'cookie_secure' => $secureCookie,
        'cookie_samesite' => 'Strict',
        'use_strict_mode' => true,
    ]);
}

/**
 * @return array{identifier: string, ip: string}
 */
function bamstay_login_rate_limit_keys(string $identifier): array
{
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';
    $ipAddress = is_string($ipAddress) && filter_var($ipAddress, FILTER_VALIDATE_IP) !== false
        ? $ipAddress
        : 'unknown';

    return [
        'identifier' => hash('sha256', "login\0" . $ipAddress . "\0" . strtolower(trim($identifier))),
        'ip' => hash('sha256', "ip\0" . $ipAddress),
    ];
}

function bamstay_login_rate_limited(PDO $pdo, string $identifier): bool
{
    $keys = bamstay_login_rate_limit_keys($identifier);
    $statement = $pdo->prepare(
        'SELECT blocked_until FROM auth_login_attempts
         WHERE bucket_hash IN (:identifier_key, :ip_key) AND blocked_until > :now_utc'
    );
    $statement->execute([
        ':identifier_key' => $keys['identifier'],
        ':ip_key' => $keys['ip'],
        ':now_utc' => gmdate('Y-m-d H:i:s'),
    ]);

    return $statement->fetchColumn() !== false;
}

function bamstay_record_login_failure(PDO $pdo, string $identifier): bool
{
    $keys = bamstay_login_rate_limit_keys($identifier);
    $now = time();
    $windowStartedAt = gmdate('Y-m-d H:i:s', $now);
    $windowExpiredAt = gmdate('Y-m-d H:i:s', $now - 900);
    $blockedUntil = gmdate('Y-m-d H:i:s', $now + 900);
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    if ($driver === 'sqlite') {
        $insert = $pdo->prepare(
            'INSERT INTO auth_login_attempts (bucket_hash, attempts, window_started_at, blocked_until)
             VALUES (:bucket_hash, 0, :window_started_at, NULL)
             ON CONFLICT(bucket_hash) DO NOTHING'
        );
    } else {
        $insert = $pdo->prepare(
            'INSERT INTO auth_login_attempts (bucket_hash, attempts, window_started_at, blocked_until)
             VALUES (:bucket_hash, 0, :window_started_at, NULL)
             ON DUPLICATE KEY UPDATE bucket_hash = VALUES(bucket_hash)'
        );
    }

    $update = $pdo->prepare(
        'UPDATE auth_login_attempts
         SET blocked_until = CASE
                 WHEN window_started_at <= :expired_for_block THEN NULL
                 WHEN attempts >= :block_threshold THEN :blocked_until
                 ELSE blocked_until
             END,
             attempts = CASE WHEN window_started_at <= :expired_for_attempts THEN 1 ELSE attempts + 1 END,
             window_started_at = CASE WHEN window_started_at <= :expired_for_window THEN :window_started_at ELSE window_started_at END
         WHERE bucket_hash = :bucket_hash'
    );

    foreach (['identifier' => 8, 'ip' => 30] as $bucket => $threshold) {
        $insert->execute([
            ':bucket_hash' => $keys[$bucket],
            ':window_started_at' => $windowStartedAt,
        ]);
        $update->execute([
            ':expired_for_block' => $windowExpiredAt,
            ':block_threshold' => $threshold - 1,
            ':blocked_until' => $blockedUntil,
            ':expired_for_attempts' => $windowExpiredAt,
            ':expired_for_window' => $windowExpiredAt,
            ':window_started_at' => $windowStartedAt,
            ':bucket_hash' => $keys[$bucket],
        ]);
    }

    return bamstay_login_rate_limited($pdo, $identifier);
}

function bamstay_clear_login_failures(PDO $pdo, string $identifier): void
{
    $keys = bamstay_login_rate_limit_keys($identifier);
    $statement = $pdo->prepare(
        'DELETE FROM auth_login_attempts WHERE bucket_hash = :identifier_key'
    );
    $statement->execute([
        ':identifier_key' => $keys['identifier'],
    ]);
}

function bamstay_cleanup_expired_login_attempts(PDO $pdo): void
{
    $cutoff = gmdate('Y-m-d H:i:s', time() - 86400);
    $pdo->exec(
        "DELETE FROM auth_login_attempts
         WHERE window_started_at < '{$cutoff}'
           AND (blocked_until IS NULL OR blocked_until < '{$cutoff}')"
    );
}

function bamstay_chat_ip_rate_limited(PDO $pdo): bool
{
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';
    $packedAddress = is_string($ipAddress) && filter_var($ipAddress, FILTER_VALIDATE_IP) !== false
        ? inet_pton($ipAddress)
        : false;
    $bucketHash = hash('sha256', "chat-ip\0" . ($packedAddress === false ? 'unknown' : $packedAddress));
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $now = time();
    $nowUtc = gmdate('Y-m-d H:i:s', $now);
    $windowExpiredAt = gmdate('Y-m-d H:i:s', $now - 60);
    $blockedUntil = gmdate('Y-m-d H:i:s', $now + 60);

    $pdo->beginTransaction();
    try {
        if ($driver === 'sqlite') {
            $insert = $pdo->prepare(
                'INSERT INTO chat_rate_limits (ip_hash, attempts, window_started_at, blocked_until)
                 VALUES (:ip_hash, 0, :window_started_at, NULL)
                 ON CONFLICT(ip_hash) DO NOTHING'
            );
        } else {
            $insert = $pdo->prepare(
                'INSERT INTO chat_rate_limits (ip_hash, attempts, window_started_at, blocked_until)
                 VALUES (:ip_hash, 0, :window_started_at, NULL)
                 ON DUPLICATE KEY UPDATE ip_hash = VALUES(ip_hash)'
            );
        }
        $insert->execute([
            ':ip_hash' => $bucketHash,
            ':window_started_at' => $nowUtc,
        ]);

        $select = $pdo->prepare(
            'SELECT attempts, window_started_at, blocked_until
             FROM chat_rate_limits WHERE ip_hash = :ip_hash'
             . ($driver === 'sqlite' ? '' : ' FOR UPDATE')
        );
        $select->execute([':ip_hash' => $bucketHash]);
        $bucket = $select->fetch(PDO::FETCH_ASSOC);
        if (!is_array($bucket)) {
            throw new RuntimeException('The chat rate-limit bucket could not be loaded.');
        }

        $limited = is_string($bucket['blocked_until'])
            && $bucket['blocked_until'] > $nowUtc;
        if (!$limited) {
            $update = $pdo->prepare(
                'UPDATE chat_rate_limits
                 SET attempts = :attempts, window_started_at = :window_started_at, blocked_until = :blocked_until
                 WHERE ip_hash = :ip_hash'
            );

            if ($bucket['window_started_at'] <= $windowExpiredAt) {
                $attempts = 1;
                $newWindowStartedAt = $nowUtc;
                $newBlockedUntil = null;
            } elseif ((int) $bucket['attempts'] >= 60) {
                $attempts = (int) $bucket['attempts'];
                $newWindowStartedAt = (string) $bucket['window_started_at'];
                $newBlockedUntil = $blockedUntil;
                $limited = true;
            } else {
                $attempts = (int) $bucket['attempts'] + 1;
                $newWindowStartedAt = (string) $bucket['window_started_at'];
                $newBlockedUntil = null;
            }

            $update->execute([
                ':attempts' => $attempts,
                ':window_started_at' => $newWindowStartedAt,
                ':blocked_until' => $newBlockedUntil,
                ':ip_hash' => $bucketHash,
            ]);
        }

        if (random_int(1, 100) === 1) {
            $cleanup = $pdo->prepare(
                'DELETE FROM chat_rate_limits
                 WHERE window_started_at < :cutoff
                   AND (blocked_until IS NULL OR blocked_until < :cutoff)'
            );
            $cleanup->execute([':cutoff' => gmdate('Y-m-d H:i:s', $now - 86400)]);
        }

        $pdo->commit();
        return $limited;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function bamstay_database(): PDO
{
    if (function_exists('app') && app()->bound('db')) {
        return \Illuminate\Support\Facades\DB::connection()->getPdo();
    }

    /** @var array{host: string, port: int, database: string, username: string, password: string, charset: string} $db */
    $db = require dirname(__DIR__) . '/config.php';
    return new PDO(
        "mysql:host={$db['host']};port={$db['port']};dbname={$db['database']};charset={$db['charset']}",
        $db['username'],
        $db['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}

function bamstay_csrf_token(): string
{
    bamstay_start_session();
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function bamstay_set_remember_cookie(string $value, int $expires): bool
{
    $parameters = session_get_cookie_params();
    return setcookie('bamstay_remember', $value, [
        'expires' => $expires,
        'path' => $parameters['path'] !== '' ? $parameters['path'] : '/',
        'domain' => $parameters['domain'],
        'secure' => $parameters['secure'],
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}

function bamstay_issue_remember_token(PDO $pdo, string $role, int $accountId): void
{
    if (!in_array($role, ['admin', 'tenant'], true) || $accountId < 1) {
        throw new InvalidArgumentException('Cannot issue a remember token for an invalid account.');
    }

    bamstay_revoke_remember_token($pdo);

    $selector = bin2hex(random_bytes(16));
    $validator = bin2hex(random_bytes(32));
    $expires = time() + (30 * 24 * 60 * 60);
    $statement = $pdo->prepare(
        'INSERT INTO remember_tokens (selector, validator_hash, account_role, account_id, expires_at) VALUES (:selector, :validator_hash, :account_role, :account_id, :expires_at)'
    );
    $statement->execute([
        ':selector' => $selector,
        ':validator_hash' => hash('sha256', $validator),
        ':account_role' => $role,
        ':account_id' => $accountId,
        ':expires_at' => gmdate('Y-m-d H:i:s', $expires),
    ]);

    if (!bamstay_set_remember_cookie($selector . ':' . $validator, $expires)) {
        $delete = $pdo->prepare('DELETE FROM remember_tokens WHERE selector = :selector');
        $delete->execute([':selector' => $selector]);
        throw new RuntimeException('Could not set the persistent sign-in cookie.');
    }
}

function bamstay_revoke_remember_token(PDO $pdo): void
{
    $cookie = $_COOKIE['bamstay_remember'] ?? '';
    if (is_string($cookie) && preg_match('/^([a-f0-9]{32}):[a-f0-9]{64}$/D', $cookie, $matches)) {
        $statement = $pdo->prepare('DELETE FROM remember_tokens WHERE selector = :selector');
        $statement->execute([':selector' => $matches[1]]);
    }

    bamstay_set_remember_cookie('', time() - 3600);
    unset($_COOKIE['bamstay_remember']);
}

function bamstay_restore_remembered_user(): ?array
{
    $cookie = $_COOKIE['bamstay_remember'] ?? '';
    if (!is_string($cookie) || !preg_match('/^([a-f0-9]{32}):([a-f0-9]{64})$/D', $cookie, $matches)) {
        return null;
    }

    try {
        $pdo = bamstay_database();
        $pdo->beginTransaction();
        $statement = $pdo->prepare(
            'SELECT id, validator_hash, account_role, account_id, expires_at, expires_at > UTC_TIMESTAMP() AS is_valid FROM remember_tokens WHERE selector = :selector LIMIT 1 FOR UPDATE'
        );
        $statement->execute([':selector' => $matches[1]]);
        $token = $statement->fetch();
        if ($token === false || !(bool) $token['is_valid']) {
            if ($token !== false) {
                $delete = $pdo->prepare('DELETE FROM remember_tokens WHERE id = :id');
                $delete->execute([':id' => $token['id']]);
            }
            $pdo->commit();
            if ($token !== false) {
                bamstay_set_remember_cookie('', time() - 3600);
            }
            return null;
        }

        if (!hash_equals((string) $token['validator_hash'], hash('sha256', $matches[2]))) {
            $pdo->commit();
            return null;
        }

        if ($token['account_role'] === 'admin') {
            $accountQuery = $pdo->prepare('SELECT id, email FROM admin_users WHERE id = :id AND is_active = 1 LIMIT 1');
        } elseif ($token['account_role'] === 'tenant') {
            $accountQuery = $pdo->prepare("SELECT id, email, must_change_password, auth_version FROM tenants WHERE id = :id AND status = 'active' LIMIT 1");
        } else {
            $delete = $pdo->prepare('DELETE FROM remember_tokens WHERE id = :id');
            $delete->execute([':id' => $token['id']]);
            $pdo->commit();
            bamstay_set_remember_cookie('', time() - 3600);
            return null;
        }
        $accountQuery->execute([':id' => $token['account_id']]);
        $account = $accountQuery->fetch();
        if ($account === false) {
            $delete = $pdo->prepare('DELETE FROM remember_tokens WHERE id = :id');
            $delete->execute([':id' => $token['id']]);
            $pdo->commit();
            bamstay_set_remember_cookie('', time() - 3600);
            return null;
        }

        if ($token['account_role'] === 'admin') {
            $delete = $pdo->prepare('DELETE FROM remember_tokens WHERE id = :id');
            $delete->execute([':id' => $token['id']]);
            $pdo->commit();
            bamstay_set_remember_cookie('', time() - 3600);
            return null;
        }

        $twoFactorQuery = $pdo->prepare(
            "SELECT 1 FROM two_factor_credentials WHERE account_role = 'tenant' AND account_id = :account_id LIMIT 1"
        );
        $twoFactorQuery->execute([':account_id' => $token['account_id']]);
        if ($twoFactorQuery->fetchColumn() !== false) {
            $delete = $pdo->prepare('DELETE FROM remember_tokens WHERE id = :id');
            $delete->execute([':id' => $token['id']]);
            $pdo->commit();
            bamstay_set_remember_cookie('', time() - 3600);
            return null;
        }

        $validator = bin2hex(random_bytes(32));
        $update = $pdo->prepare('UPDATE remember_tokens SET validator_hash = :validator_hash WHERE id = :id');
        $update->execute([
            ':validator_hash' => hash('sha256', $validator),
            ':id' => $token['id'],
        ]);
        $pdo->commit();

        $tenantId = $token['account_role'] === 'tenant' ? (int) $account['id'] : null;
        $_SESSION['portal_user'] = [
            'id' => (int) $account['id'],
            'role' => (string) $token['account_role'],
            'tenant_id' => $tenantId,
            'email' => (string) $account['email'],
            'must_change_password' => $token['account_role'] === 'tenant' && (bool) $account['must_change_password'],
            'auth_version' => $token['account_role'] === 'tenant' ? (int) $account['auth_version'] : 0,
        ];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        $expires = (new DateTimeImmutable((string) $token['expires_at'], new DateTimeZone('UTC')))->getTimestamp();
        if (!bamstay_set_remember_cookie($matches[1] . ':' . $validator, $expires)) {
            error_log('BAMStay could not rotate a persistent sign-in cookie.');
        }

        return $_SESSION['portal_user'];
    } catch (PDOException $exception) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay persistent sign-in failed: ' . $exception->getMessage());
        return null;
    }
}

/** @return array{id: int, role: string, tenant_id: ?int, email: string, must_change_password: bool}|null */
function bamstay_current_user(): ?array
{
    bamstay_start_session();
    $user = $_SESSION['portal_user'] ?? null;
    if (!is_array($user)) {
        $user = bamstay_restore_remembered_user();
    }
    if (!is_array($user) || !isset($user['id'], $user['role'], $user['email'])) {
        return null;
    }

    if (!in_array($user['role'], ['admin', 'tenant'], true)) {
        unset($_SESSION['portal_user'], $_SESSION['two_factor_verified_for']);
        return null;
    }

    $pdo = bamstay_database();
    $factorQuery = $pdo->prepare(
        'SELECT 1 FROM two_factor_credentials WHERE account_role = :role AND account_id = :account_id LIMIT 1'
    );
    $factorQuery->execute([
        ':role' => $user['role'],
        ':account_id' => $user['id'],
    ]);
    $factorEnabled = $factorQuery->fetchColumn() !== false;
    $factorRequired = $user['role'] === 'admin' || $factorEnabled;
    $verifiedFor = $user['role'] . ':' . (int) $user['id'];
    if (
        ($user['role'] === 'admin' && !$factorEnabled)
        || ($factorRequired && !hash_equals($verifiedFor, (string) ($_SESSION['two_factor_verified_for'] ?? '')))
    ) {
        unset($_SESSION['portal_user'], $_SESSION['two_factor_verified_for']);
        bamstay_revoke_remember_token($pdo);
        return null;
    }

    return [
        'id' => (int) $user['id'],
        'role' => (string) $user['role'],
        'tenant_id' => isset($user['tenant_id']) ? (int) $user['tenant_id'] : null,
        'email' => (string) $user['email'],
        'must_change_password' => (bool) ($user['must_change_password'] ?? false),
    ];
}

function bamstay_require_admin(bool $json = false): ?array
{
    $user = bamstay_current_user();
    if ($user !== null && $user['role'] === 'admin') {
        return $user;
    }
    if ($json) {
        bamstay_json(['error' => 'Administrator sign-in is required.'], 401);
    }
    header('Location: login.php');
    exit;
}

function bamstay_require_portal_user(bool $json = false): ?array
{
    $user = bamstay_current_user();
    if ($user !== null && $user['role'] === 'tenant') {
        if ($user['tenant_id'] !== null) {
            $pdo = bamstay_database();
            $statement = $pdo->prepare(
                "SELECT t.status, t.must_change_password, t.auth_version,
                        (t.temporary_password_expires_at IS NULL OR t.temporary_password_expires_at > :now_utc) AS temporary_password_valid
                 FROM tenants t
                 WHERE t.id = :id LIMIT 1"
            );
            $statement->execute([
                ':id' => $user['tenant_id'],
                ':now_utc' => gmdate('Y-m-d H:i:s'),
            ]);
            $tenant = $statement->fetch();
            if ($tenant !== false && $tenant['status'] === 'active') {
                if ((int) ($_SESSION['portal_user']['auth_version'] ?? 0) !== (int) $tenant['auth_version']) {
                    unset($_SESSION['portal_user']);
                    bamstay_revoke_remember_token($pdo);
                    $tenant = false;
                }
            }
            if ($tenant !== false && $tenant['status'] === 'active') {
                $isPasswordPage = basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) === 'change_password.php';
                if ((bool) $tenant['must_change_password']) {
                    if (!(bool) $tenant['temporary_password_valid']) {
                        unset($_SESSION['portal_user']);
                        bamstay_revoke_remember_token($pdo);
                        if ($json) {
                            bamstay_json([
                                'error' => 'Your temporary password has expired. Request a password reset to continue.',
                                'code' => 'temporary_password_expired',
                            ], 403);
                        }
                        header('Location: login.php?temporary_password_expired=1');
                        exit;
                    }
                    $_SESSION['portal_user']['must_change_password'] = true;
                    if (!$isPasswordPage) {
                        if ($json) {
                            bamstay_json([
                                'error' => 'Change your temporary password before continuing.',
                                'code' => 'password_change_required',
                                'next' => 'change_password.php',
                            ], 403);
                        }
                        header('Location: change_password.php');
                        exit;
                    }
                    return $user;
                }

                $_SESSION['portal_user']['must_change_password'] = false;
                return $user;
            }
        }
        unset($_SESSION['portal_user']);
        $user = null;
    } elseif ($user !== null && $user['role'] === 'admin') {
        return $user;
    }
    if ($json) {
        bamstay_json(['error' => 'Please sign in to continue.'], 401);
    }
    header('Location: login.php');
    exit;
}

function bamstay_check_csrf(): void
{
    bamstay_start_session();
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($provided) || !hash_equals(bamstay_csrf_token(), $provided)) {
        bamstay_json(['error' => 'Your session expired. Refresh the page and try again.'], 419);
    }
}

function bamstay_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    exit;
}

function bamstay_parse_amount(mixed $value): ?int
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }
    $normalized = (string) $value;
    if (!preg_match('/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/D', $normalized)) {
        return null;
    }
    [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '0');
    return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
}

function bamstay_money(int $cents): string
{
    return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}
