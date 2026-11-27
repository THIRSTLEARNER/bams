<?php

namespace Tests\Feature;

use App\Http\Controllers\LoginController;
use Illuminate\Http\Request;
use Tests\TestCase;

class LegacyEntryPointsTest extends TestCase
{
    public function test_laravel_health_route_responds(): void
    {
        $this->get('/up')
            ->assertOk();
    }

    public function test_sign_in_page_is_served_through_laravel(): void
    {
        $this->get('/login.php')
            ->assertOk()
            ->assertSee('Welcome back');
    }

    public function test_sign_in_page_contains_a_hidden_qr_confirmation_form(): void
    {
        $this->get('/login.php')
            ->assertOk()
            ->assertSee('Continue as tenant')
            ->assertSee('id="qr-login-form"', false)
            ->assertSee('hidden', false);
    }

    public function test_qr_code_creation_requires_a_valid_csrf_token(): void
    {
        $this->postJson('/api/tenant/qr-login', ['action' => 'create'])
            ->assertStatus(419)
            ->assertJsonPath('error', 'Your session expired. Refresh the page and try again.');
    }

    public function test_sign_in_uses_the_laravel_controller(): void
    {
        $route = app('router')->getRoutes()->match(Request::create('/login.php', 'GET'));

        $this->assertSame(LoginController::class . '@show', $route->getActionName());
    }

    public function test_unknown_php_endpoints_are_not_executed(): void
    {
        $this->get('/tools/not-a-real-endpoint.php')
            ->assertNotFound();
    }

    public function test_frontend_assets_are_served_from_the_existing_assets_directory(): void
    {
        $this->get('/assets/css/login.css')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/css; charset=utf-8');
    }

    public function test_asset_routes_do_not_serve_files_outside_the_assets_directory(): void
    {
        $this->get('/assets/%2e%2e/config.php')
            ->assertNotFound();
    }
}
