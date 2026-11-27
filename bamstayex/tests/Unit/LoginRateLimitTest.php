<?php

namespace Tests\Unit;

use PDO;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/includes/security.php';

class LoginRateLimitTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE auth_login_attempts (
                bucket_hash CHAR(64) PRIMARY KEY,
                attempts INTEGER NOT NULL DEFAULT 0,
                window_started_at DATETIME NOT NULL,
                blocked_until DATETIME NULL
            )'
        );
        $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
    }

    protected function tearDown(): void
    {
        unset($_SERVER['REMOTE_ADDR']);
    }

    public function test_eighth_failed_attempt_for_an_identifier_is_blocked(): void
    {
        for ($attempt = 1; $attempt < 8; $attempt++) {
            self::assertFalse(bamstay_record_login_failure($this->pdo, 'tenant@example.test'));
        }

        self::assertTrue(bamstay_record_login_failure($this->pdo, 'tenant@example.test'));
        self::assertTrue(bamstay_login_rate_limited($this->pdo, 'tenant@example.test'));
    }

    public function test_thirtieth_failed_attempt_from_an_ip_is_blocked_across_identifiers(): void
    {
        for ($attempt = 1; $attempt < 30; $attempt++) {
            self::assertFalse(bamstay_record_login_failure($this->pdo, 'tenant-' . $attempt));
        }

        self::assertTrue(bamstay_record_login_failure($this->pdo, 'tenant-30'));
        self::assertTrue(bamstay_login_rate_limited($this->pdo, 'a-different-identifier'));
    }

    public function test_successful_login_clears_only_the_identifier_bucket(): void
    {
        bamstay_record_login_failure($this->pdo, 'tenant@example.test');
        bamstay_clear_login_failures($this->pdo, 'tenant@example.test');

        self::assertFalse(bamstay_login_rate_limited($this->pdo, 'tenant@example.test'));
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM auth_login_attempts')->fetchColumn());
    }
}
