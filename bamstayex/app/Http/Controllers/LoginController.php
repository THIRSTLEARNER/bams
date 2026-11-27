<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use PDOException;
use Symfony\Component\HttpFoundation\Response;

class LoginController extends Controller
{
    public function show(Request $request): Response
    {
        $this->startPortalSession();

        return response()->view('auth.login', [
            'identifier' => '',
            'error' => $request->boolean('temporary_password_expired')
                ? 'Your temporary password has expired. Use the secure password reset code below.'
                : ($request->boolean('two_factor_expired')
                    ? 'Your sign-in verification expired. Sign in again to continue.'
                    : ''),
            'qrError' => '',
            'remember' => $request->isMethod('GET') || $request->boolean('remember'),
            'csrfToken' => bamstay_csrf_token(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function authenticate(Request $request): Response
    {
        $this->startPortalSession();

        $identifierInput = $request->input('identifier', $request->input('email', ''));
        $identifier = is_string($identifierInput) ? trim($identifierInput) : '';
        $password = $request->input('password');
        $remember = $request->boolean('remember');
        $token = $request->input('csrf_token');
        $error = '';

        if (!is_string($token) || !hash_equals(bamstay_csrf_token(), $token)) {
            $error = 'Your session expired. Refresh the page and try again.';
        } elseif ($identifier === '' || strlen($identifier) > 254 || !is_string($password) || $password === '') {
            $error = 'Enter your username or email address and password.';
        } else {
            try {
                $pdo = bamstay_database();
                bamstay_cleanup_expired_login_attempts($pdo);
                if (bamstay_login_rate_limited($pdo, $identifier)) {
                    $error = 'Too many sign-in attempts. Please wait 15 minutes before trying again.';
                } else {
                $normalizedIdentifier = strtolower($identifier);
                $admin = $pdo->prepare(
                    "SELECT a.id, a.email, a.password_hash, tf.secret_encrypted AS two_factor_secret
                     FROM admin_users a
                     LEFT JOIN two_factor_credentials tf ON tf.account_role = 'admin' AND tf.account_id = a.id
                     WHERE a.email = :email AND a.is_active = 1 LIMIT 1"
                );
                $admin->execute([':email' => $normalizedIdentifier]);
                $account = $admin->fetch();
                $role = 'admin';
                $tenantId = null;

                if ($account === false) {
                    $tenant = $pdo->prepare(
                        "SELECT t.id, t.email, t.password_hash, t.must_change_password, t.auth_version,
                                tf.secret_encrypted AS two_factor_secret,
                                (t.temporary_password_expires_at IS NULL OR t.temporary_password_expires_at > :now_utc) AS temporary_password_valid
                         FROM tenants t
                         LEFT JOIN two_factor_credentials tf ON tf.account_role = 'tenant' AND tf.account_id = t.id
                         WHERE (t.email = :email OR t.username = :username) AND t.status = 'active'
                         LIMIT 1"
                    );
                    $tenant->execute([
                        ':email' => $normalizedIdentifier,
                        ':username' => strtolower($identifier),
                        ':now_utc' => gmdate('Y-m-d H:i:s'),
                    ]);
                    $account = $tenant->fetch();
                    $role = 'tenant';
                    $tenantId = $account === false ? null : (int) $account['id'];
                }

                if ($account !== false && password_verify($password, $account['password_hash'])) {
                    bamstay_clear_login_failures($pdo, $identifier);
                    $mustChangePassword = $role === 'tenant' && (bool) ($account['must_change_password'] ?? false);
                    if ($mustChangePassword && !(bool) $account['temporary_password_valid']) {
                        $error = 'Your temporary password has expired. Use the secure password reset code below.';
                    } else {
                        $needsTwoFactorSetup = $role === 'admin' && empty($account['two_factor_secret']);
                        if ($role === 'admin' || !empty($account['two_factor_secret'])) {
                            bamstay_revoke_remember_token($pdo);
                            return redirect(bamstay_two_factor_begin_login(
                                $role,
                                (int) $account['id'],
                                (string) $account['email'],
                                false,
                                $needsTwoFactorSetup
                            ));
                        }

                        if ($remember && !$mustChangePassword) {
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
                            'must_change_password' => $mustChangePassword,
                            'auth_version' => $role === 'tenant' ? (int) $account['auth_version'] : 0,
                        ];
                        unset($_SESSION['two_factor_verified_for'], $_SESSION['two_factor_pending']);
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                        if ($mustChangePassword) {
                            return redirect('change_password.php');
                        }
                        return redirect('dashboard.php');
                    }
                }

                if ($error === '') {
                    $blocked = bamstay_record_login_failure($pdo, $identifier);
                    $error = $blocked
                        ? 'Too many sign-in attempts. Please wait 15 minutes before trying again.'
                        : 'The username or password is incorrect.';
                }
                }
            } catch (PDOException $exception) {
                error_log('BAMStay sign-in failed: ' . $exception->getMessage());
                $error = in_array($exception->getCode(), ['42S02', '42S22'], true)
                    ? 'Sign-in is temporarily unavailable because a required database table is missing. Apply the database migrations.'
                    : 'Sign-in is temporarily unavailable because the database connection failed. Check the database host, port, account credentials, and PHP-compatible authentication.';
            }
        }

        return response()->view('auth.login', [
            'identifier' => $identifier,
            'error' => $error,
            'qrError' => '',
            'remember' => $remember,
            'csrfToken' => bamstay_csrf_token(),
        ])->header('Cache-Control', 'no-store, private');
    }

    private function startPortalSession(): void
    {
        require_once base_path('includes/security.php');
        bamstay_start_session();
    }
}
