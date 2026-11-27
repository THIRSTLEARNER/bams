<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class TwoFactorController extends Controller
{
    public function setup(): Response
    {
        $this->startPortalSession();
        $pending = bamstay_two_factor_pending('setup');
        if ($pending === null || $pending['role'] !== 'admin') {
            return redirect('/login.php');
        }

        $account = DB::table('admin_users')
            ->where('id', $pending['account_id'])
            ->where('is_active', 1)
            ->first(['email']);
        if ($account === null) {
            $this->clearPending();
            return redirect('/login.php');
        }
        if (DB::table('two_factor_credentials')
            ->where('account_role', 'admin')
            ->where('account_id', $pending['account_id'])
            ->exists()) {
            if (
                ($_SESSION['two_factor_recovery_mode'] ?? '') === 'login'
                && is_array($_SESSION['two_factor_recovery_codes'] ?? null)
            ) {
                return $this->renderRecoveryCodes();
            }
            $this->clearPending();
            return redirect('/login.php');
        }

        $secret = $_SESSION['two_factor_setup_secret'] ?? null;
        if (!is_string($secret)) {
            $this->clearPending();
            return redirect('/login.php');
        }

        return response()->view('auth.two-factor-setup', [
            'csrfToken' => bamstay_csrf_token(),
            'secret' => $secret,
            'provisioningUri' => bamstay_two_factor_provisioning_uri((string) $account->email, $secret),
            'error' => '',
            'postAction' => '/two-factor/setup',
            'heading' => 'Secure your administrator account',
            'description' => 'Set up an authenticator app before continuing. This is required for every administrator sign-in.',
        ])->header('Cache-Control', 'no-store, private');
    }

    public function completeSetup(Request $request): Response
    {
        $this->startPortalSession();
        if (!$this->hasValidCsrf($request)) {
            return redirect('/login.php?two_factor_expired=1');
        }
        if (
            ($_SESSION['two_factor_recovery_mode'] ?? '') === 'login'
            && is_array($_SESSION['two_factor_recovery_codes'] ?? null)
        ) {
            return $this->renderRecoveryCodes();
        }

        $pending = bamstay_two_factor_pending('setup');
        $secret = $_SESSION['two_factor_setup_secret'] ?? null;
        $code = $request->input('code');
        if ($pending === null || $pending['role'] !== 'admin' || !is_string($secret) || !is_string($code)) {
            $this->clearPending();
            return redirect('/login.php');
        }

        $pdo = DB::connection()->getPdo();
        if ($this->factorAttemptsExceeded($pdo, $pending)) {
            return $this->renderSetupError($pending, 'Too many verification attempts. Wait 15 minutes before trying again.', 429);
        }
        $counter = bamstay_totp_matching_counter($secret, trim($code));
        if ($counter === null) {
            bamstay_record_login_failure($pdo, $this->factorRateLimitKey($pending));
            return $this->renderSetupError($pending, 'That code is not valid. Check your authenticator app and try again.');
        }

        try {
            $pdo->beginTransaction();
            $lockClause = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
            $adminQuery = $pdo->prepare(
                'SELECT id FROM admin_users WHERE id = :id AND is_active = 1 LIMIT 1' . $lockClause
            );
            $adminQuery->execute([':id' => $pending['account_id']]);
            if ($adminQuery->fetchColumn() === false) {
                $pdo->commit();
                $this->clearPending();
                return redirect('/login.php');
            }
            $existingCredential = $pdo->prepare(
                "SELECT 1 FROM two_factor_credentials WHERE account_role = 'admin' AND account_id = :account_id LIMIT 1"
            );
            $existingCredential->execute([':account_id' => $pending['account_id']]);
            if ($existingCredential->fetchColumn() !== false) {
                $pdo->commit();
                $this->clearPending();
                return redirect('/login.php');
            }
            bamstay_two_factor_store_credential($pdo, 'admin', (int) $pending['account_id'], $secret, $counter);
            $codes = bamstay_two_factor_new_recovery_codes($pdo, 'admin', (int) $pending['account_id']);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BAMStay administrator two-factor enrollment failed: ' . $exception->getMessage());
            return $this->renderSetupError($pending, 'Two-factor setup could not be saved. Please try again.', 503);
        }

        $_SESSION['two_factor_recovery_codes'] = $codes;
        $_SESSION['two_factor_recovery_mode'] = 'login';
        bamstay_clear_login_failures($pdo, $this->factorRateLimitKey($pending));

        return $this->renderRecoveryCodes();
    }

    public function challenge(): Response
    {
        $this->startPortalSession();
        $pending = bamstay_two_factor_pending('challenge');
        if ($pending === null) {
            return redirect('/login.php');
        }

        $credential = DB::table('two_factor_credentials')
            ->where('account_role', $pending['role'])
            ->where('account_id', $pending['account_id'])
            ->first(['account_id']);
        if ($credential === null) {
            $this->clearPending();
            return redirect('/login.php');
        }

        return $this->renderChallenge($pending, '', 200);
    }

    public function verifyChallenge(Request $request): Response
    {
        $this->startPortalSession();
        if (!$this->hasValidCsrf($request)) {
            return redirect('/login.php?two_factor_expired=1');
        }

        $pending = bamstay_two_factor_pending('challenge');
        $code = $request->input('code');
        if ($pending === null || !is_string($code)) {
            $this->clearPending();
            return redirect('/login.php');
        }

        $pdo = DB::connection()->getPdo();
        if ($this->factorAttemptsExceeded($pdo, $pending)) {
            return $this->renderChallenge($pending, 'Too many verification attempts. Wait 15 minutes before trying again.', 429);
        }

        $credential = DB::table('two_factor_credentials')
            ->where('account_role', $pending['role'])
            ->where('account_id', $pending['account_id'])
            ->first(['secret_encrypted']);
        if ($credential === null) {
            $this->clearPending();
            return redirect('/login.php');
        }

        try {
            $verified = bamstay_two_factor_verify_account_code(
                $pdo,
                (string) $pending['role'],
                (int) $pending['account_id'],
                (string) $credential->secret_encrypted,
                trim($code)
            );
        } catch (Throwable $exception) {
            error_log('BAMStay two-factor verification failed: ' . $exception->getMessage());
            return $this->renderChallenge($pending, 'Verification is temporarily unavailable. Please try again.', 503);
        }

        if (!$verified) {
            bamstay_record_login_failure($pdo, $this->factorRateLimitKey($pending));
            return $this->renderChallenge($pending, 'That code is not valid or has already been used.', 401);
        }

        bamstay_clear_login_failures($pdo, $this->factorRateLimitKey($pending));
        $destination = bamstay_two_factor_finish_login($pdo);
        if ($destination === null) {
            $this->clearPending();
            return redirect('/login.php');
        }
        $_SESSION['two_factor_verified_for'] = $pending['role'] . ':' . (int) $pending['account_id'];

        return redirect('/' . $destination);
    }

    public function finishRecovery(Request $request): Response
    {
        $this->startPortalSession();
        if (!$this->hasValidCsrf($request) || !is_array($_SESSION['two_factor_recovery_codes'] ?? null)) {
            return redirect('/login.php');
        }

        $mode = $_SESSION['two_factor_recovery_mode'] ?? '';
        unset($_SESSION['two_factor_recovery_codes'], $_SESSION['two_factor_recovery_mode']);
        if ($mode === 'tenant') {
            unset($_SESSION['tenant_two_factor_setup']);
            return redirect('/tenant/two-factor');
        }
        if ($mode === 'login') {
            $destination = bamstay_two_factor_finish_login(DB::connection()->getPdo());
            if ($destination !== null) {
                $pending = $_SESSION['portal_user'] ?? null;
                if (is_array($pending)) {
                    $_SESSION['two_factor_verified_for'] = $pending['role'] . ':' . (int) $pending['id'];
                }
                return redirect('/' . $destination);
            }
        }

        $this->clearPending();
        return redirect('/login.php');
    }

    public function tenantSettings(): Response
    {
        $this->startPortalSession();
        $user = bamstay_require_portal_user();
        if ($user === null) {
            return redirect('/login.php');
        }
        if (
            ($_SESSION['two_factor_recovery_mode'] ?? '') === 'tenant'
            && is_array($_SESSION['two_factor_recovery_codes'] ?? null)
        ) {
            return $this->renderRecoveryCodes();
        }

        $credential = DB::table('two_factor_credentials')
            ->where('account_role', 'tenant')
            ->where('account_id', $user['id'])
            ->exists();
        $tenant = DB::table('tenants')
            ->where('id', $user['id'])
            ->first(['email']);
        if ($tenant === null) {
            return redirect('/login.php');
        }

        $enrollment = $_SESSION['tenant_two_factor_setup'] ?? null;
        $validEnrollment = is_array($enrollment)
            && isset($enrollment['secret'], $enrollment['started_at'])
            && (int) $enrollment['started_at'] >= time() - 600;
        if (!$validEnrollment && is_array($enrollment)) {
            unset($_SESSION['tenant_two_factor_setup']);
        }

        return response()->view('auth.tenant-two-factor', [
            'csrfToken' => bamstay_csrf_token(),
            'enabled' => $credential,
            'enrollment' => $validEnrollment ? $enrollment : null,
            'provisioningUri' => $validEnrollment
                ? bamstay_two_factor_provisioning_uri((string) $tenant->email, (string) $enrollment['secret'])
                : '',
            'error' => '',
        ])->header('Cache-Control', 'no-store, private');
    }

    public function beginTenantEnrollment(Request $request): Response
    {
        $this->startPortalSession();
        $user = bamstay_require_portal_user();
        if ($user === null || !$this->hasValidCsrf($request)) {
            return redirect('/tenant/two-factor');
        }

        $pdo = DB::connection()->getPdo();
        $identity = ['role' => 'tenant', 'account_id' => $user['id']];
        if ($this->factorAttemptsExceeded($pdo, $identity)) {
            return $this->renderTenantSettingsError($user, 'Too many verification attempts. Wait 15 minutes before trying again.', 429);
        }
        $tenant = DB::table('tenants')->where('id', $user['id'])->first(['email', 'password_hash']);
        if ($tenant === null || !is_string($request->input('password')) || !password_verify($request->input('password'), $tenant->password_hash)) {
            bamstay_record_login_failure($pdo, $this->factorRateLimitKey($identity));
            return $this->renderTenantSettingsError($user, 'Enter your current password to continue.', 401);
        }
        if (DB::table('two_factor_credentials')
            ->where('account_role', 'tenant')
            ->where('account_id', $user['id'])
            ->exists()) {
            return redirect('/tenant/two-factor');
        }

        bamstay_clear_login_failures($pdo, $this->factorRateLimitKey($identity));
        $_SESSION['tenant_two_factor_setup'] = [
            'secret' => bamstay_totp_generate_secret(),
            'started_at' => time(),
        ];

        return redirect('/tenant/two-factor');
    }

    public function enableTenant(Request $request): Response
    {
        $this->startPortalSession();
        $user = bamstay_require_portal_user();
        if ($user === null || !$this->hasValidCsrf($request)) {
            return redirect('/tenant/two-factor');
        }
        if (
            ($_SESSION['two_factor_recovery_mode'] ?? '') === 'tenant'
            && is_array($_SESSION['two_factor_recovery_codes'] ?? null)
        ) {
            return $this->renderRecoveryCodes();
        }
        $pdo = DB::connection()->getPdo();
        $identity = ['role' => 'tenant', 'account_id' => $user['id']];
        if ($this->factorAttemptsExceeded($pdo, $identity)) {
            return $this->renderTenantSettingsError($user, 'Too many verification attempts. Wait 15 minutes before trying again.', 429);
        }
        $enrollment = $_SESSION['tenant_two_factor_setup'] ?? null;
        $code = $request->input('code');
        if (
            !is_array($enrollment)
            || !isset($enrollment['secret'], $enrollment['started_at'])
            || (int) $enrollment['started_at'] < time() - 600
            || !is_string($code)
        ) {
            unset($_SESSION['tenant_two_factor_setup']);
            return $this->renderTenantSettingsError($user, 'Start enrollment again; the setup session expired.', 419);
        }

        $tenant = DB::table('tenants')->where('id', $user['id'])->first(['email', 'password_hash']);
        if ($tenant === null || !is_string($request->input('password')) || !password_verify($request->input('password'), $tenant->password_hash)) {
            bamstay_record_login_failure($pdo, $this->factorRateLimitKey($identity));
            return $this->renderTenantSettingsError($user, 'Enter your current password to continue.', 401, $enrollment);
        }
        $counter = bamstay_totp_matching_counter((string) $enrollment['secret'], trim($code));
        if ($counter === null) {
            bamstay_record_login_failure($pdo, $this->factorRateLimitKey($identity));
            return $this->renderTenantSettingsError($user, 'That authenticator code is not valid.', 422, $enrollment);
        }

        try {
            $pdo->beginTransaction();
            $lockClause = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
            $activeTenant = $pdo->prepare(
                "SELECT id FROM tenants WHERE id = :id AND status = 'active' LIMIT 1" . $lockClause
            );
            $activeTenant->execute([':id' => $user['id']]);
            $credentialExists = $pdo->prepare(
                "SELECT 1 FROM two_factor_credentials WHERE account_role = 'tenant' AND account_id = :account_id LIMIT 1"
            );
            $credentialExists->execute([':account_id' => $user['id']]);
            if ($activeTenant->fetchColumn() === false || $credentialExists->fetchColumn() !== false) {
                $pdo->commit();
                unset($_SESSION['tenant_two_factor_setup']);
                return redirect('/login.php');
            }
            bamstay_two_factor_store_credential($pdo, 'tenant', (int) $user['id'], (string) $enrollment['secret'], $counter);
            $codes = bamstay_two_factor_new_recovery_codes($pdo, 'tenant', (int) $user['id']);
            $rememberTokens = $pdo->prepare(
                "DELETE FROM remember_tokens WHERE account_role = 'tenant' AND account_id = :account_id"
            );
            $rememberTokens->execute([':account_id' => $user['id']]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BAMStay tenant two-factor enrollment failed: ' . $exception->getMessage());
            return $this->renderTenantSettingsError($user, 'Two-factor setup could not be saved. Please try again.', 503, $enrollment);
        }

        $_SESSION['two_factor_recovery_codes'] = $codes;
        $_SESSION['two_factor_recovery_mode'] = 'tenant';
        $_SESSION['two_factor_verified_for'] = 'tenant:' . (int) $user['id'];
        bamstay_clear_login_failures($pdo, $this->factorRateLimitKey($identity));
        bamstay_revoke_remember_token($pdo);
        return $this->renderRecoveryCodes();
    }

    public function disableTenant(Request $request): Response
    {
        $this->startPortalSession();
        $user = bamstay_require_portal_user();
        if ($user === null || !$this->hasValidCsrf($request)) {
            return redirect('/tenant/two-factor');
        }

        $pdo = DB::connection()->getPdo();
        $identity = ['role' => 'tenant', 'account_id' => $user['id']];
        if ($this->factorAttemptsExceeded($pdo, $identity)) {
            return $this->renderTenantSettingsError($user, 'Too many verification attempts. Wait 15 minutes before trying again.', 429);
        }
        $password = $request->input('password');
        $code = $request->input('code');
        $tenant = DB::table('tenants')->where('id', $user['id'])->first(['password_hash']);
        $credential = DB::table('two_factor_credentials')
            ->where('account_role', 'tenant')
            ->where('account_id', $user['id'])
            ->first(['secret_encrypted']);
        if (
            $tenant === null
            || $credential === null
            || !is_string($password)
            || !password_verify($password, $tenant->password_hash)
            || !is_string($code)
        ) {
            bamstay_record_login_failure($pdo, $this->factorRateLimitKey($identity));
            return $this->renderTenantSettingsError($user, 'Your password and authenticator or recovery code are required.', 401);
        }

        try {
            $verified = bamstay_two_factor_verify_account_code(
                $pdo,
                'tenant',
                (int) $user['id'],
                (string) $credential->secret_encrypted,
                trim($code)
            );
            if (!$verified) {
                bamstay_record_login_failure($pdo, $this->factorRateLimitKey($identity));
                return $this->renderTenantSettingsError($user, 'The verification code is incorrect or has already been used.', 401);
            }

            bamstay_clear_login_failures($pdo, $this->factorRateLimitKey($identity));
            $pdo->beginTransaction();
            $deleteCodes = $pdo->prepare(
                "DELETE FROM two_factor_recovery_codes WHERE account_role = 'tenant' AND account_id = :account_id"
            );
            $deleteCodes->execute([':account_id' => $user['id']]);
            $deleteCredential = $pdo->prepare(
                "DELETE FROM two_factor_credentials WHERE account_role = 'tenant' AND account_id = :account_id"
            );
            $deleteCredential->execute([':account_id' => $user['id']]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BAMStay tenant two-factor disable failed: ' . $exception->getMessage());
            return $this->renderTenantSettingsError($user, 'Two-factor settings could not be updated. Please try again.', 503);
        }

        unset($_SESSION['two_factor_verified_for']);
        return redirect('/tenant/two-factor?disabled=1');
    }

    private function renderChallenge(array $pending, string $error, int $status): Response
    {
        return response()->view('auth.two-factor-challenge', [
            'csrfToken' => bamstay_csrf_token(),
            'error' => $error,
            'role' => $pending['role'],
        ], $status)->header('Cache-Control', 'no-store, private');
    }

    private function renderRecoveryCodes(): Response
    {
        return response()->view('auth.two-factor-recovery', [
            'csrfToken' => bamstay_csrf_token(),
            'codes' => $_SESSION['two_factor_recovery_codes'],
            'postAction' => '/two-factor/finish',
            'heading' => 'Save your recovery codes',
            'description' => 'Each code works once if you cannot access your authenticator. Store them somewhere private; they will not be shown again.',
        ])->header('Cache-Control', 'no-store, private');
    }

    private function renderSetupError(array $pending, string $error, int $status = 422): Response
    {
        $account = DB::table('admin_users')
            ->where('id', $pending['account_id'])
            ->where('is_active', 1)
            ->first(['email']);
        $secret = $_SESSION['two_factor_setup_secret'] ?? '';
        if ($account === null || !is_string($secret) || $secret === '') {
            $this->clearPending();
            return redirect('/login.php');
        }

        return response()->view('auth.two-factor-setup', [
            'csrfToken' => bamstay_csrf_token(),
            'secret' => $secret,
            'provisioningUri' => bamstay_two_factor_provisioning_uri((string) $account->email, $secret),
            'error' => $error,
            'postAction' => '/two-factor/setup',
            'heading' => 'Secure your administrator account',
            'description' => 'Set up an authenticator app before continuing. This is required for every administrator sign-in.',
        ], $status)->header('Cache-Control', 'no-store, private');
    }

    private function renderTenantSettingsError(array $user, string $error, int $status, ?array $enrollment = null): Response
    {
        $enrollment = $enrollment ?? ($_SESSION['tenant_two_factor_setup'] ?? null);
        $validEnrollment = is_array($enrollment)
            && isset($enrollment['secret'], $enrollment['started_at'])
            && (int) $enrollment['started_at'] >= time() - 600;
        if (!$validEnrollment) {
            $enrollment = null;
        }
        $data = [
            'csrfToken' => bamstay_csrf_token(),
            'enabled' => DB::table('two_factor_credentials')
                ->where('account_role', 'tenant')
                ->where('account_id', $user['id'])
                ->exists(),
            'enrollment' => $enrollment,
            'provisioningUri' => $validEnrollment
                ? bamstay_two_factor_provisioning_uri((string) $user['email'], (string) $enrollment['secret'])
                : '',
            'error' => $error,
        ];

        return response()->view('auth.tenant-two-factor', $data, $status)
            ->header('Cache-Control', 'no-store, private');
    }

    private function factorAttemptsExceeded(\PDO $pdo, array $pending): bool
    {
        bamstay_cleanup_expired_login_attempts($pdo);
        return bamstay_login_rate_limited($pdo, $this->factorRateLimitKey($pending));
    }

    private function factorRateLimitKey(array $pending): string
    {
        return 'two-factor:' . $pending['role'] . ':' . (int) $pending['account_id'];
    }

    private function hasValidCsrf(Request $request): bool
    {
        $token = $request->input('csrf_token');
        return is_string($token) && hash_equals(bamstay_csrf_token(), $token);
    }

    private function clearPending(): void
    {
        unset(
            $_SESSION['two_factor_pending'],
            $_SESSION['two_factor_setup_secret'],
            $_SESSION['two_factor_recovery_codes'],
            $_SESSION['two_factor_recovery_mode']
        );
    }

    private function startPortalSession(): void
    {
        require_once base_path('includes/security.php');
        bamstay_start_session();
    }
}
