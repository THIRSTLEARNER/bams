<?php

namespace Tests\Feature;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_dynamic_responses_have_security_and_no_store_headers(): void
    {
        $response = $this->get('/up')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Pragma', 'no-cache');

        self::assertTrue($response->headers->getCacheControlDirective('no-store'));
        self::assertTrue($response->headers->getCacheControlDirective('private'));
    }

    public function test_static_assets_keep_their_public_cache_policy(): void
    {
        $response = $this->get('/assets/css/login.css')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        self::assertTrue($response->headers->getCacheControlDirective('public'));
        self::assertSame(3600, (int) $response->headers->getCacheControlDirective('max-age'));
    }
}
