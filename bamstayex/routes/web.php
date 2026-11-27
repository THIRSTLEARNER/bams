<?php

use App\Http\Controllers\AssetController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\LegacyPhpController;
use App\Http\Controllers\TenantQrLoginController;
use App\Http\Controllers\TwoFactorController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Illuminate\Support\Facades\Route;

$legacyMiddleware = [
    AddQueuedCookiesToResponse::class,
    EncryptCookies::class,
    ShareErrorsFromSession::class,
    StartSession::class,
    SubstituteBindings::class,
    PreventRequestForgery::class,
];

// Static assets must never touch sessions or cookie encryption. If the app key
// is unavailable for a request, EncryptCookies throws and the browser receives
// an HTML 500 instead of the script/image, which breaks the gallery wall.
Route::get('/assets/{path}', [AssetController::class, 'show'])
    ->where('path', '.*')
    ->withoutMiddleware($legacyMiddleware);
Route::get('/favicon.svg', [AssetController::class, 'favicon'])
    ->withoutMiddleware($legacyMiddleware);

Route::get('/login.php', [LoginController::class, 'show'])
    ->name('login')
    ->withoutMiddleware($legacyMiddleware);
Route::post('/login.php', [LoginController::class, 'authenticate'])
    ->withoutMiddleware($legacyMiddleware);
Route::post('/login/qr', [TenantQrLoginController::class, 'consume'])
    ->name('tenant.qr.consume')
    ->withoutMiddleware($legacyMiddleware);
Route::post('/api/tenant/qr-login', [TenantQrLoginController::class, 'issue'])
    ->name('tenant.qr.issue')
    ->withoutMiddleware($legacyMiddleware);
Route::get('/two-factor/setup', [TwoFactorController::class, 'setup'])
    ->withoutMiddleware($legacyMiddleware);
Route::post('/two-factor/setup', [TwoFactorController::class, 'completeSetup'])
    ->withoutMiddleware($legacyMiddleware);
Route::get('/two-factor/challenge', [TwoFactorController::class, 'challenge'])
    ->withoutMiddleware($legacyMiddleware);
Route::post('/two-factor/challenge', [TwoFactorController::class, 'verifyChallenge'])
    ->withoutMiddleware($legacyMiddleware);
Route::post('/two-factor/finish', [TwoFactorController::class, 'finishRecovery'])
    ->withoutMiddleware($legacyMiddleware);
Route::get('/tenant/two-factor', [TwoFactorController::class, 'tenantSettings'])
    ->withoutMiddleware($legacyMiddleware);
Route::post('/tenant/two-factor/start', [TwoFactorController::class, 'beginTenantEnrollment'])
    ->withoutMiddleware($legacyMiddleware);
Route::post('/tenant/two-factor/enable', [TwoFactorController::class, 'enableTenant'])
    ->withoutMiddleware($legacyMiddleware);
Route::post('/tenant/two-factor/disable', [TwoFactorController::class, 'disableTenant'])
    ->withoutMiddleware($legacyMiddleware);

foreach (config('legacy.routes', []) as $uri => $legacyScript) {
    if ($uri === '/login.php') {
        continue;
    }

    Route::any($uri, [LegacyPhpController::class, 'dispatch'])
        ->defaults('legacyScript', $legacyScript)
        ->withoutMiddleware($legacyMiddleware);
}
