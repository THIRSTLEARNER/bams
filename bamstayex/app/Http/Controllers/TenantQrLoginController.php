<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Encryption\DecryptException;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

class TenantQrLoginController extends Controller
{
    public function issue(Request $request): JsonResponse
    {
        $this->startPortalSession();
        $this->validateCsrf($request);

        $user = bamstay_require_portal_user(true);
        if ($user === null || $user['role'] !== 'tenant' || $user['tenant_id'] === null) {
            return response()->json(['error' => 'An active tenant sign-in is required.'], 401);
        }



        $action = $request->input('action', 'show');
        if (!in_array($action, ['show', 'create', 'revoke'], true)) {
            return response()->json(['error' => 'Unsupported sign-in QR action.'], 422);
        }

        try {
            if ($action === 'revoke') {
                DB::table('tenant_qr_login_credentials')
                    ->where('tenant_id', $user['tenant_id'])
                    ->delete();
                bamstay_delete_tenant_digital_id_card((int) $user['tenant_id']);

                return response()->json(['revoked' => true])
                    ->header('Cache-Control', 'no-store, private');
            }

            $token = DB::transaction(function () use ($user): ?string {
                $activeTenant = DB::table('tenants')
                    ->where('id', $user['tenant_id'])
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first(['id']);
                if ($activeTenant === null) {
                    return null;
                }

                $credential = DB::table('tenant_qr_login_credentials')
                    ->where('tenant_id', $activeTenant->id)
                    ->lockForUpdate()
                    ->first(['token_encrypted']);
                if ($credential !== null) {
                    try {
                        $savedToken = Crypt::decryptString($credential->token_encrypted);
                    } catch (DecryptException) {
                        $savedToken = null;
                    }
                    if (is_string($savedToken) && preg_match('/^[a-f0-9]{64}$/D', $savedToken) === 1) {
                        return $savedToken;
                    }
                    DB::table('tenant_qr_login_credentials')
                        ->where('tenant_id', $activeTenant->id)
                        ->delete();
                }

                $newToken = bin2hex(random_bytes(32));
                DB::table('tenant_qr_login_credentials')->insert([
                    'token_hash' => hash('sha256', $newToken),
                    'tenant_id' => $activeTenant->id,
                    'token_encrypted' => Crypt::encryptString($newToken),
                    'created_at' => now('UTC')->format('Y-m-d H:i:s'),
                    'updated_at' => now('UTC')->format('Y-m-d H:i:s'),
                ]);

                return $newToken;
            });
            if ($token === null) {
                return response()->json(['error' => 'The tenant account is inactive or no longer exists.'], 403);
            }

            $loginUrl = route('login') . '#qr_login=' . $token;
            $qrCode = QrCode::create($loginUrl)
                ->setSize(280)
                ->setMargin(8);
            $qrDataUri = (new SvgWriter())->write($qrCode)->getDataUri();

            return response()->json([
                'qrCode' => $qrDataUri,
                'requiresPassword' => true,
            ])->header('Cache-Control', 'no-store, private');
        } catch (Throwable $exception) {
            error_log('BAMStay tenant QR sign-in issue failed: ' . $exception->getMessage());

            return response()->json(['error' => 'A sign-in QR code could not be created. Please try again.'], 500);
        }
    }

    public function consume(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $this->startPortalSession();

        $providedCsrf = $request->input('csrf_token');
        if (
            !is_string($providedCsrf)
            || !hash_equals(bamstay_csrf_token(), $providedCsrf)
        ) {
            return response()->view('auth.login', [
                'identifier' => '',
                'remember' => false,
                'error' => '',
                'qrError' => 'Your session expired. Scan a new QR code and try again.',
                'qrToken' => '',
                'csrfToken' => bamstay_csrf_token(),
            ], 419)->header('Cache-Control', 'no-store, private');
        }

        $pdo = DB::connection()->getPdo();
        bamstay_cleanup_expired_login_attempts($pdo);
        $token = $request->input('qr_login');
        $rateLimitIdentifier = 'qr:' . hash('sha256', is_string($token) ? $token : '');
        if (bamstay_login_rate_limited($pdo, $rateLimitIdentifier)) {
            return response()->view('auth.login', [
                'identifier' => '',
                'remember' => false,
                'error' => '',
                'qrError' => 'Too many QR sign-in attempts. Please wait 15 minutes and try again.',
                'qrToken' => is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) ? $token : '',
                'csrfToken' => bamstay_csrf_token(),
            ], 429)->header('Cache-Control', 'no-store, private');
        }

        $password = $request->input('password');
        if (
            !is_string($token)
            || !preg_match('/^[a-f0-9]{64}$/D', $token)
            || !is_string($password)
            || $password === ''
        ) {
            bamstay_record_login_failure($pdo, $rateLimitIdentifier);
            return $this->invalidQrLogin(
                is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) ? $token : null
            );
        }

        try {
            $tenant = DB::transaction(function () use ($token, $password): ?object {
                $row = DB::table('tenant_qr_login_credentials')
                    ->where('token_hash', hash('sha256', $token))
                    ->lockForUpdate()
                    ->first();

                if ($row === null) {
                    return null;
                }

                $tenant = DB::table('tenants')
                    ->leftJoin('two_factor_credentials as tf', function ($join): void {
                        $join->on('tf.account_id', '=', 'tenants.id')
                            ->where('tf.account_role', '=', 'tenant');
                    })
                    ->where('id', $row->tenant_id)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first([
                        'tenants.id',
                        'tenants.email',
                        'tenants.password_hash',
                        'tenants.must_change_password',
                        'tenants.auth_version',
                        'tenants.temporary_password_expires_at',
                        'tf.secret_encrypted as two_factor_secret',
                    ]);
                if ($tenant === null || !password_verify($password, (string) $tenant->password_hash)) {
                    return null;
                }

                $tenant->temporary_password_valid = $tenant->temporary_password_expires_at === null
                    || \Illuminate\Support\Carbon::parse($tenant->temporary_password_expires_at, 'UTC')->isFuture();
                unset($tenant->password_hash);
                return $tenant;
            });
        } catch (Throwable $exception) {
            error_log('BAMStay tenant QR sign-in failed: ' . $exception->getMessage());

            return response()->view('auth.login', [
                'identifier' => '',
                'remember' => false,
                'error' => '',
                'qrError' => 'QR sign-in is temporarily unavailable. Please try again later.',
                'qrToken' => is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) ? $token : '',
                'csrfToken' => bamstay_csrf_token(),
            ], 503)->header('Cache-Control', 'no-store, private');
        }

        if ($tenant === null) {
            bamstay_record_login_failure($pdo, $rateLimitIdentifier);
            return $this->invalidQrLogin($token);
        }
        bamstay_clear_login_failures($pdo, $rateLimitIdentifier);
        if ($tenant->must_change_password && !$tenant->temporary_password_valid) {
            return response()->view('auth.login', [
                'identifier' => '',
                'remember' => false,
                'error' => '',
                'qrError' => 'The temporary password has expired. Use the password reset code on this page before signing in.',
                'qrToken' => $token,
                'csrfToken' => bamstay_csrf_token(),
            ], 403)->header('Cache-Control', 'no-store, private');
        }

        if (!empty($tenant->two_factor_secret)) {
            bamstay_revoke_remember_token($pdo);
            return redirect(bamstay_two_factor_begin_login(
                'tenant',
                (int) $tenant->id,
                (string) $tenant->email,
                false,
                false
            ));
        }

        session_regenerate_id(true);
        $_SESSION['portal_user'] = [
            'id' => (int) $tenant->id,
            'role' => 'tenant',
            'tenant_id' => (int) $tenant->id,
            'email' => (string) $tenant->email,
            'must_change_password' => (bool) $tenant->must_change_password,
            'auth_version' => (int) $tenant->auth_version,
        ];
        unset($_SESSION['two_factor_verified_for'], $_SESSION['two_factor_pending']);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        if ($tenant->must_change_password) {
            return redirect('change_password.php');
        }
        return redirect('dashboard.php');
    }

    private function invalidQrLogin(?string $token = null): \Symfony\Component\HttpFoundation\Response
    {
        return response()->view('auth.login', [
            'identifier' => '',
            'remember' => false,
            'error' => '',
            'qrError' => 'The tenant QR code or password is incorrect. Scan the current code and try again.',
            'qrToken' => is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) ? $token : '',
            'csrfToken' => bamstay_csrf_token(),
        ], 401)->header('Cache-Control', 'no-store, private');
    }

    private function startPortalSession(): void
    {
        require_once base_path('includes/security.php');
        bamstay_start_session();
    }

    private function validateCsrf(Request $request): void
    {
        $provided = $request->header('X-CSRF-Token');
        if (!is_string($provided) || !hash_equals(bamstay_csrf_token(), $provided)) {
            abort(response()->json([
                'error' => 'Your session expired. Refresh the page and try again.',
            ], 419));
        }
    }
}
