<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
bamstay_start_session();

$error = '';
$email = '';
$remember = $_SERVER['REQUEST_METHOD'] !== 'POST' || isset($_POST['remember']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailInput = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $token = $_POST['csrf_token'] ?? '';
    $email = is_string($emailInput) ? strtolower(trim($emailInput)) : '';

    if (!is_string($token) || !hash_equals(bamstay_csrf_token(), $token)) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || !is_string($password) || $password === '') {
        $error = 'Enter a valid email address and password.';
    } else {
        try {
            $pdo = bamstay_database();
            bamstay_cleanup_expired_login_attempts($pdo);
            if (bamstay_login_rate_limited($pdo, $email)) {
                $error = 'Too many sign-in attempts. Please wait 15 minutes before trying again.';
            } else {
                $admin = $pdo->prepare(
                    "SELECT a.id, a.email, a.password_hash, tf.secret_encrypted AS two_factor_secret
                     FROM admin_users a
                     LEFT JOIN two_factor_credentials tf ON tf.account_role = 'admin' AND tf.account_id = a.id
                     WHERE a.email = :email AND a.is_active = 1 LIMIT 1"
                );
                $admin->execute([':email' => $email]);
                $account = $admin->fetch();
                $role = 'admin';
                $tenantId = null;

                if ($account === false) {
                    $tenant = $pdo->prepare(
                        "SELECT t.id, t.email, t.password_hash, t.must_change_password,
                                tf.secret_encrypted AS two_factor_secret
                         FROM tenants t
                         LEFT JOIN two_factor_credentials tf ON tf.account_role = 'tenant' AND tf.account_id = t.id
                         WHERE t.email = :email AND t.status = 'active' LIMIT 1"
                    );
                    $tenant->execute([':email' => $email]);
                    $account = $tenant->fetch();
                    $role = 'tenant';
                    $tenantId = $account === false ? null : (int) $account['id'];
                }

                if ($account !== false && password_verify($password, $account['password_hash'])) {
                    bamstay_clear_login_failures($pdo, $email);
                    $needsTwoFactorSetup = $role === 'admin' && empty($account['two_factor_secret']);
                    if ($role === 'admin' || !empty($account['two_factor_secret'])) {
                        bamstay_revoke_remember_token($pdo);
                        header('Location: ' . bamstay_two_factor_begin_login(
                            $role,
                            (int) $account['id'],
                            (string) $account['email'],
                            false,
                            $needsTwoFactorSetup
                        ));
                        exit;
                    }

                    if ($remember && !($role === 'tenant' && !empty($account['must_change_password']))) {
                        bamstay_issue_remember_token($pdo, $role, (int) $account['id']);
                    } else {
                        bamstay_revoke_remember_token($pdo);
                    }

                    session_regenerate_id(true);
                    $_SESSION['portal_user'] = [
                        'id' => (int) $account['id'],
                        'role' => $role,
                        'tenant_id' => $tenantId,
                        'email' => (string) $account['email'],
                        'must_change_password' => $role === 'tenant' && (bool) ($account['must_change_password'] ?? false),
                    ];
                    unset($_SESSION['two_factor_verified_for'], $_SESSION['two_factor_pending']);
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    if ($role === 'tenant' && !empty($_SESSION['portal_user']['must_change_password'])) {
                        header('Location: ../change_password.php');
                        exit;
                    }
                    header('Location: ../dashboard.php');
                    exit;
                }

                $blocked = bamstay_record_login_failure($pdo, $email);
                $error = $blocked
                    ? 'Too many sign-in attempts. Please wait 15 minutes before trying again.'
                    : 'The email or password is incorrect.';
            }
        } catch (PDOException $exception) {
            error_log('BAMStay sign-in failed: ' . $exception->getMessage());
            $error = $exception->getCode() === '42S02'
                ? 'Sign-in is temporarily unavailable because a required database table is missing. Apply the database migrations.'
                : 'Sign-in is temporarily unavailable because the database connection failed. Check the database host, port, account credentials, and PHP-compatible authentication.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in — BAMStay</title>
    <meta name="description" content="Sign in to your BAMStay tenant or administrator account.">
    <link rel="stylesheet" href="../assets/css/login.css">
</head>
<body>
    <main class="portal-login">
        <section class="portal-login__panel" aria-labelledby="login-title">
            <a class="portal-login__brand" href="../index.php" aria-label="BAMStay Ladies' Dormitory, home">
                <span class="portal-login__brand-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
                </span>
                <span class="portal-login__brand-copy"><strong>BAMStay</strong><small>Ladies' Dormitory</small></span>
            </a>

            <div class="portal-login__content">
                <h1 id="login-title" class="portal-login__title">Welcome back,<br><em>your room is waiting.</em></h1>
                <p class="portal-login__lead">Sign in to check your bills, payments, and room details.</p>

                <form class="portal-login__form" method="post">
                    <input type="hidden" name="csrf_token" value="<?= e(bamstay_csrf_token()) ?>">
                    <div class="portal-login__field">
                        <label for="login-email">Email</label>
                        <input id="login-email" type="email" name="email" inputmode="email" autocomplete="username" placeholder="name@example.com" required value="<?= e($email) ?>"<?= $error !== '' ? ' aria-describedby="login-error"' : '' ?>>
                    </div>
                    <div class="portal-login__field">
                        <label for="login-password">Password</label>
                        <div class="portal-login__password">
                            <input id="login-password" type="password" name="password" autocomplete="current-password" placeholder="Enter your password" required<?= $error !== '' ? ' aria-describedby="login-error"' : '' ?>>
                            <button class="portal-login__password-toggle" type="button" aria-label="Show password" aria-pressed="false" aria-controls="login-password"
                                  style="position: absolute; top: 50%; right: 0.65rem; transform: translateY(-50%);">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                    </div>
                    <div class="portal-login__options">
                        <label class="portal-login__remember">
                            <input type="checkbox" name="remember" value="1"<?= $remember ? ' checked' : '' ?>>
                            <span>Keep me signed in</span>
                        </label>
                    </div>
                    <?php if ($error !== ''): ?><p id="login-error" class="portal-login__error" role="alert"><?= e($error) ?></p><?php endif; ?>
                    <button type="submit" class="portal-login__submit">Sign in</button>
                </form>

                <p class="portal-login__foot">Need a tenant account? <a href="../register.php">Request registration</a></p>
                <a class="portal-login__back-button" href="../index.php" aria-label="Back to BAMStay website">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5m7 7-7-7 7-7"/></svg>
                    <span>Back to BAMStay</span>
                </a>
            </div>
        </section>

        <aside class="portal-login__aside" aria-label="About BAMStay">
            <div class="portal-login__aside-card">
                <p class="portal-login__quote">More than a room,<br>it's your home.</p>
                <ul class="portal-login__features">
                    <li>
                        <span class="portal-login__feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3 4 6v6c0 4.5 3.2 7.8 8 9 4.8-1.2 8-4.5 8-9V6z"/></svg></span>
                        <span><strong>Safe &amp; secure</strong>CCTV and secured gate</span>
                    </li>
                    <li>
                        <span class="portal-login__feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M2 9a15 15 0 0 1 20 0M5 12.5a10 10 0 0 1 14 0M8.5 16a5 5 0 0 1 7 0"/><circle cx="12" cy="19.5" r=".8"/></svg></span>
                        <span><strong>Free WiFi</strong>Stay connected for study</span>
                    </li>
                    <li>
                        <span class="portal-login__feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg></span>
                        <span><strong>Unli-electric</strong>Included in your rent</span>
                    </li>
                </ul>
            </div>
        </aside>
    </main>
    <script src="../assets/js/password-toggle.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/password-toggle.js') ?>" defer></script>
    <script src="../assets/js/login.js" defer></script>
</body>
</html>
