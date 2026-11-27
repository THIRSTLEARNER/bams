<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TenantQrLoginTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('email');
            $table->string('password_hash');
            $table->boolean('must_change_password')->default(false);
            $table->dateTime('temporary_password_expires_at')->nullable();
            $table->unsignedInteger('auth_version')->default(0);
            $table->string('status');
        });
        Schema::create('tenant_qr_login_credentials', function (Blueprint $table): void {
            $table->char('token_hash', 64)->primary();
            $table->unsignedBigInteger('tenant_id')->unique();
            $table->text('token_encrypted');
            $table->timestamps();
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
        DB::table('tenants')->insert([
            'id' => 7,
            'email' => 'tenant@example.test',
            'password_hash' => password_hash('correct tenant password', PASSWORD_DEFAULT),
            'must_change_password' => false,
            'status' => 'active',
        ]);
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $_SESSION['csrf_token'] = 'test-csrf-token';
        $_SESSION['portal_user'] = [
            'id' => 7,
            'role' => 'tenant',
            'tenant_id' => 7,
            'email' => 'tenant@example.test',
            'must_change_password' => false,
            'auth_version' => 0,
        ];
    }

    public function test_active_tenant_can_reopen_the_same_permanent_qr_code(): void
    {
        $response = $this->postJson('/api/tenant/qr-login', ['action' => 'create'], [
            'X-CSRF-Token' => 'test-csrf-token',
        ]);

        $response->assertOk()
            ->assertJsonPath('requiresPassword', true);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $response->json('qrCode'));

        $reopened = $this->postJson('/api/tenant/qr-login', ['action' => 'show'], [
            'X-CSRF-Token' => 'test-csrf-token',
        ]);
        $reopened->assertOk()->assertJsonPath('qrCode', $response->json('qrCode'));
        $this->assertSame(1, DB::table('tenant_qr_login_credentials')->where('tenant_id', 7)->count());
    }

    public function test_unreadable_saved_qr_credential_is_revoked_and_replaced(): void
    {
        $oldToken = str_repeat('a', 64);
        DB::table('tenant_qr_login_credentials')->insert([
            'token_hash' => hash('sha256', $oldToken),
            'tenant_id' => 7,
            'token_encrypted' => 'encrypted-with-an-unavailable-app-key',
            'created_at' => now('UTC')->format('Y-m-d H:i:s'),
            'updated_at' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        $response = $this->postJson('/api/tenant/qr-login', ['action' => 'show'], [
            'X-CSRF-Token' => 'test-csrf-token',
        ]);

        $response->assertOk()
            ->assertJsonPath('requiresPassword', true);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $response->json('qrCode'));

        $credential = DB::table('tenant_qr_login_credentials')
            ->where('tenant_id', 7)
            ->first();
        $this->assertNotNull($credential);
        $this->assertNotSame(hash('sha256', $oldToken), $credential->token_hash);
        $this->assertSame(
            hash('sha256', Crypt::decryptString($credential->token_encrypted)),
            $credential->token_hash,
        );
        $this->assertSame(1, DB::table('tenant_qr_login_credentials')->where('tenant_id', 7)->count());
    }

    public function test_qr_identifies_the_tenant_but_password_is_required_to_sign_in(): void
    {
        $token = str_repeat('b', 64);
        DB::table('tenant_qr_login_credentials')->insert([
            'token_hash' => hash('sha256', $token),
            'tenant_id' => 7,
            'token_encrypted' => Crypt::encryptString($token),
            'created_at' => now('UTC')->format('Y-m-d H:i:s'),
            'updated_at' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        unset($_SESSION['portal_user']);

        $this->post('/login/qr', ['csrf_token' => 'test-csrf-token', 'qr_login' => $token])
            ->assertUnauthorized()
            ->assertSee('Enter your password to continue.');
        $this->assertArrayNotHasKey('portal_user', $_SESSION);

        $this->post('/login/qr', [
            'csrf_token' => 'test-csrf-token',
            'qr_login' => $token,
            'password' => 'incorrect password',
        ])->assertUnauthorized();
        $this->assertArrayNotHasKey('portal_user', $_SESSION);

        $this->post('/login/qr', [
            'csrf_token' => 'test-csrf-token',
            'qr_login' => $token,
            'password' => 'correct tenant password',
        ])->assertRedirect('dashboard.php');
        $this->assertSame(7, $_SESSION['portal_user']['tenant_id']);
        $this->assertNotSame('test-csrf-token', $_SESSION['csrf_token']);

        $this->postJson('/api/tenant/qr-login', ['action' => 'revoke'], [
            'X-CSRF-Token' => $_SESSION['csrf_token'],
        ])->assertOk()->assertJsonPath('revoked', true);
        $this->assertSame(0, DB::table('tenant_qr_login_credentials')->where('tenant_id', 7)->count());

        $this->post('/login/qr', ['csrf_token' => $_SESSION['csrf_token'], 'qr_login' => $token])
            ->assertUnauthorized();
    }

    public function test_qr_password_confirmation_cannot_skip_the_required_first_password_change(): void
    {
        $token = str_repeat('c', 64);
        DB::table('tenants')->where('id', 7)->update([
            'must_change_password' => true,
            'temporary_password_expires_at' => now('UTC')->addHour()->format('Y-m-d H:i:s'),
        ]);
        DB::table('tenant_qr_login_credentials')->insert([
            'token_hash' => hash('sha256', $token),
            'tenant_id' => 7,
            'token_encrypted' => Crypt::encryptString($token),
            'created_at' => now('UTC')->format('Y-m-d H:i:s'),
            'updated_at' => now('UTC')->format('Y-m-d H:i:s'),
        ]);
        unset($_SESSION['portal_user']);

        $this->post('/login/qr', [
            'csrf_token' => 'test-csrf-token',
            'qr_login' => $token,
            'password' => 'correct tenant password',
        ])->assertRedirect('change_password.php');
        $this->assertTrue($_SESSION['portal_user']['must_change_password']);
    }

    public function test_qr_sign_in_requires_an_additional_code_when_tenant_two_factor_is_enabled(): void
    {
        $token = str_repeat('d', 64);
        DB::table('tenant_qr_login_credentials')->insert([
            'token_hash' => hash('sha256', $token),
            'tenant_id' => 7,
            'token_encrypted' => Crypt::encryptString($token),
            'created_at' => now('UTC')->format('Y-m-d H:i:s'),
            'updated_at' => now('UTC')->format('Y-m-d H:i:s'),
        ]);
        DB::table('two_factor_credentials')->insert([
            'account_role' => 'tenant',
            'account_id' => 7,
            'secret_encrypted' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
            'last_used_counter' => null,
            'confirmed_at' => now('UTC')->format('Y-m-d H:i:s'),
        ]);
        unset($_SESSION['portal_user']);

        $this->post('/login/qr', [
            'csrf_token' => 'test-csrf-token',
            'qr_login' => $token,
            'password' => 'correct tenant password',
        ])->assertRedirect('/two-factor/challenge');

        $this->assertArrayNotHasKey('portal_user', $_SESSION);
        $this->assertSame('challenge', $_SESSION['two_factor_pending']['mode']);
        $this->assertSame(7, $_SESSION['two_factor_pending']['account_id']);
    }

    public function test_revoking_the_qr_removes_the_saved_digital_id_card(): void
    {
        $directory = dirname(__DIR__, 2) . '/private/digital-ids';
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            $this->fail('The private Digital ID test directory could not be created.');
        }
        $cardPath = $directory . '/tenant-7.svg';
        file_put_contents($cardPath, '<svg></svg>');

        try {
            $this->postJson('/api/tenant/qr-login', ['action' => 'revoke'], [
                'X-CSRF-Token' => 'test-csrf-token',
            ])->assertOk()->assertJsonPath('revoked', true);
            $this->assertFileDoesNotExist($cardPath);
        } finally {
            if (is_file($cardPath)) {
                unlink($cardPath);
            }
        }
    }

    public function test_login_page_has_a_camera_scanner_for_tenant_qr_codes(): void
    {
        $this->get('/login.php')
            ->assertOk()
            ->assertSee('id="qr-camera-start"', false)
            ->assertSee('id="qr-camera-video"', false)
            ->assertSee('id="qr-login-password"', false)
            ->assertSee('Sign in with tenant QR code');
    }
}
