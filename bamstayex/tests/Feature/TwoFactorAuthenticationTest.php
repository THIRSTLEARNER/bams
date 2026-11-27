<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        require_once base_path('includes/security.php');
        Schema::create('admin_users', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('full_name')->default('Test Tenant');
            $table->string('email')->unique();
            $table->string('username')->unique();
            $table->string('password_hash');
            $table->boolean('must_change_password')->default(false);
            $table->dateTime('temporary_password_expires_at')->nullable();
            $table->unsignedInteger('auth_version')->default(0);
            $table->string('status');
        });
        Schema::create('tenant_qr_login_credentials', function (Blueprint $table): void {
            $table->unsignedBigInteger('tenant_id')->primary();
        });
        Schema::create('auth_login_attempts', function (Blueprint $table): void {
            $table->char('bucket_hash', 64)->primary();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->dateTime('window_started_at');
            $table->dateTime('blocked_until')->nullable();
        });
        Schema::create('two_factor_credentials', function (Blueprint $table): void {
            $table->string('account_role');
            $table->unsignedBigInteger('account_id');
            $table->text('secret_encrypted');
            $table->unsignedBigInteger('last_used_counter')->nullable();
            $table->dateTime('confirmed_at');
            $table->primary(['account_role', 'account_id']);
        });
        Schema::create('two_factor_recovery_codes', function (Blueprint $table): void {
            $table->string('account_role');
            $table->unsignedBigInteger('account_id');
            $table->char('code_hash', 64);
            $table->dateTime('created_at')->useCurrent();
            $table->primary(['account_role', 'account_id', 'code_hash']);
        });
        Schema::create('remember_tokens', function (Blueprint $table): void {
            $table->id();
            $table->char('selector', 32)->unique();
            $table->char('validator_hash', 64);
            $table->string('account_role');
            $table->unsignedBigInteger('account_id');
            $table->dateTime('expires_at');
        });
        DB::table('admin_users')->insert([
            'id' => 3,
            'email' => 'admin@example.test',
            'password_hash' => password_hash('correct admin password', PASSWORD_DEFAULT),
            'is_active' => true,
        ]);
        DB::table('tenants')->insert([
            'id' => 7,
            'email' => 'tenant@example.test',
            'username' => 'tenant-0007',
            'password_hash' => password_hash('correct tenant password', PASSWORD_DEFAULT),
            'must_change_password' => false,
            'status' => 'active',
        ]);
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $_SESSION = ['csrf_token' => 'test-csrf-token'];
        unset($_COOKIE['bamstay_remember']);
    }

    public function test_totp_matches_the_rfc_6238_sha1_test_vector(): void
    {
        $secret = bamstay_totp_base32_encode('12345678901234567890');

        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
        $this->assertSame('287082', bamstay_totp_code_at($secret, 59));
        $this->assertSame(1, bamstay_totp_matching_counter($secret, '287082', 59));
        $this->assertNull(bamstay_totp_matching_counter($secret, '123456', 59));
    }

    public function test_admin_sign_in_requires_enrollment_and_one_time_recovery_codes(): void
    {
        $this->post('/login.php', [
            'identifier' => 'admin@example.test',
            'password' => 'correct admin password',
            'csrf_token' => 'test-csrf-token',
        ])->assertRedirect('/two-factor/setup');

        $this->assertArrayNotHasKey('portal_user', $_SESSION);
        $secret = $_SESSION['two_factor_setup_secret'];
        $code = bamstay_totp_code_at($secret, time());
        $response = $this->post('/two-factor/setup', [
            'csrf_token' => $_SESSION['csrf_token'],
            'code' => $code,
        ]);

        $response->assertOk()->assertSee('Save your recovery codes');
        $this->assertSame(1, DB::table('two_factor_credentials')
            ->where('account_role', 'admin')
            ->where('account_id', 3)
            ->count());
        $credential = DB::table('two_factor_credentials')
            ->where('account_role', 'admin')
            ->where('account_id', 3)
            ->first();
        $this->assertNotSame($secret, $credential->secret_encrypted);
        $this->assertSame($secret, Crypt::decryptString($credential->secret_encrypted));

        $recoveryCodes = $_SESSION['two_factor_recovery_codes'];
        $this->assertCount(10, $recoveryCodes);
        $this->assertSame(
            hash('sha256', str_replace('-', '', $recoveryCodes[0])),
            DB::table('two_factor_recovery_codes')
                ->where('account_id', 3)
                ->where('code_hash', hash('sha256', str_replace('-', '', $recoveryCodes[0])))
                ->value('code_hash')
        );

        $this->post('/two-factor/finish', [
            'csrf_token' => $_SESSION['csrf_token'],
        ])->assertRedirect('/dashboard.php');
        $this->assertSame('admin', $_SESSION['portal_user']['role']);
        $this->assertSame('admin:3', $_SESSION['two_factor_verified_for']);
        $this->assertSame('admin', bamstay_current_user()['role']);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $_SESSION);
    }

    public function test_tenant_sign_in_remains_optional_without_two_factor_enabled(): void
    {
        $this->post('/login.php', [
            'identifier' => 'tenant-0007',
            'password' => 'correct tenant password',
            'csrf_token' => 'test-csrf-token',
        ])->assertRedirect('/dashboard.php');

        $this->assertSame('tenant', $_SESSION['portal_user']['role']);
        $this->assertArrayNotHasKey('two_factor_verified_for', $_SESSION);
        $this->assertSame('tenant', bamstay_current_user()['role']);
    }

    public function test_tenant_sign_in_redirects_to_change_password_before_first_login_continues(): void
    {
        DB::table('tenants')->where('id', 7)->update([
            'password_hash' => password_hash('temporary tenant password', PASSWORD_DEFAULT),
            'must_change_password' => true,
            'temporary_password_expires_at' => now('UTC')->addHour()->format('Y-m-d H:i:s'),
        ]);

        $this->post('/login.php', [
            'identifier' => 'tenant-0007',
            'password' => 'temporary tenant password',
            'csrf_token' => $_SESSION['csrf_token'],
        ])->assertRedirect('/change_password.php');

        $this->assertTrue($_SESSION['portal_user']['must_change_password']);
        $this->assertSame(7, $_SESSION['portal_user']['tenant_id']);
    }

    public function test_tenant_sign_in_requires_an_authenticator_code_after_password(): void
    {
        $secret = bamstay_totp_generate_secret();
        $encryptedSecret = Crypt::encryptString($secret);
        DB::table('two_factor_credentials')->insert([
            'account_role' => 'tenant',
            'account_id' => 7,
            'secret_encrypted' => $encryptedSecret,
            'last_used_counter' => null,
            'confirmed_at' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        $this->post('/login.php', [
            'identifier' => 'tenant-0007',
            'password' => 'correct tenant password',
            'csrf_token' => 'test-csrf-token',
        ])->assertRedirect('/two-factor/challenge');
        $this->assertArrayNotHasKey('portal_user', $_SESSION);

        $this->post('/two-factor/challenge', [
            'csrf_token' => $_SESSION['csrf_token'],
            'code' => bamstay_totp_code_at($secret, time()),
        ])->assertRedirect('/dashboard.php');
        $this->assertSame('tenant:7', $_SESSION['two_factor_verified_for']);
        $this->assertSame('tenant', bamstay_current_user()['role']);
    }

    public function test_tenant_can_enable_two_factor_and_turn_it_off_with_reauthentication(): void
    {
        $this->post('/login.php', [
            'identifier' => 'tenant-0007',
            'password' => 'correct tenant password',
            'csrf_token' => 'test-csrf-token',
        ])->assertRedirect('/dashboard.php');

        $this->post('/tenant/two-factor/start', [
            'csrf_token' => $_SESSION['csrf_token'],
            'password' => 'correct tenant password',
        ])->assertRedirect('/tenant/two-factor');

        $secret = $_SESSION['tenant_two_factor_setup']['secret'];
        $this->post('/tenant/two-factor/enable', [
            'csrf_token' => $_SESSION['csrf_token'],
            'password' => 'correct tenant password',
            'code' => bamstay_totp_code_at($secret, time()),
        ])->assertOk()->assertSee('Save your recovery codes');

        $this->assertSame('tenant:7', $_SESSION['two_factor_verified_for']);
        $recoveryCode = $_SESSION['two_factor_recovery_codes'][0];
        $this->post('/two-factor/finish', [
            'csrf_token' => $_SESSION['csrf_token'],
        ])->assertRedirect('/tenant/two-factor');

        $this->post('/tenant/two-factor/disable', [
            'csrf_token' => $_SESSION['csrf_token'],
            'password' => 'correct tenant password',
            'code' => $recoveryCode,
        ])->assertRedirect('/tenant/two-factor?disabled=1');

        $this->assertSame(0, DB::table('two_factor_credentials')
            ->where('account_role', 'tenant')
            ->where('account_id', 7)
            ->count());
        $this->assertSame('tenant', bamstay_current_user()['role']);
        $this->assertArrayNotHasKey('two_factor_verified_for', $_SESSION);
    }

    public function test_totp_counter_cannot_be_reused(): void
    {
        $secret = bamstay_totp_generate_secret();
        $encryptedSecret = Crypt::encryptString($secret);
        DB::table('two_factor_credentials')->insert([
            'account_role' => 'tenant',
            'account_id' => 7,
            'secret_encrypted' => $encryptedSecret,
            'last_used_counter' => null,
            'confirmed_at' => now('UTC')->format('Y-m-d H:i:s'),
        ]);
        $futureCounter = intdiv(time(), 30) + 1;
        $code = bamstay_totp_code_at($secret, $futureCounter * 30);
        $pdo = DB::connection()->getPdo();

        $this->assertTrue(bamstay_two_factor_verify_account_code($pdo, 'tenant', 7, $encryptedSecret, $code));
        $this->assertFalse(bamstay_two_factor_verify_account_code($pdo, 'tenant', 7, $encryptedSecret, $code));
    }

    public function test_recovery_code_is_hashed_and_single_use(): void
    {
        $secret = bamstay_totp_generate_secret();
        $encryptedSecret = Crypt::encryptString($secret);
        DB::table('two_factor_credentials')->insert([
            'account_role' => 'tenant',
            'account_id' => 7,
            'secret_encrypted' => $encryptedSecret,
            'last_used_counter' => null,
            'confirmed_at' => now('UTC')->format('Y-m-d H:i:s'),
        ]);
        $recoveryCode = strtoupper(bin2hex(random_bytes(12)));
        DB::table('two_factor_recovery_codes')->insert([
            'account_role' => 'tenant',
            'account_id' => 7,
            'code_hash' => hash('sha256', $recoveryCode),
            'created_at' => now('UTC')->format('Y-m-d H:i:s'),
        ]);
        $pdo = DB::connection()->getPdo();

        $this->assertTrue(bamstay_two_factor_verify_account_code(
            $pdo,
            'tenant',
            7,
            $encryptedSecret,
            implode('-', str_split($recoveryCode, 4))
        ));
        $this->assertFalse(bamstay_two_factor_verify_account_code(
            $pdo,
            'tenant',
            7,
            $encryptedSecret,
            $recoveryCode
        ));
    }
}
