<?php

namespace Tests\Unit;

use PDO;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/includes/security.php';

class ChatIpRateLimitTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE chat_rate_limits (
                ip_hash CHAR(64) PRIMARY KEY,
                attempts INTEGER NOT NULL DEFAULT 0,
                window_started_at DATETIME NOT NULL,
                blocked_until DATETIME NULL
            )'
        );
        $_SERVER['REMOTE_ADDR'] = '192.0.2.20';
    }

    protected function tearDown(): void
    {
        unset($_SERVER['REMOTE_ADDR']);
    }

    public function test_sixty_first_request_from_an_ip_is_blocked(): void
    {
        for ($request = 1; $request <= 60; $request++) {
            self::assertFalse(bamstay_chat_ip_rate_limited($this->pdo));
        }

        self::assertTrue(bamstay_chat_ip_rate_limited($this->pdo));
        self::assertTrue(bamstay_chat_ip_rate_limited($this->pdo));
    }

    public function test_rate_limit_is_separate_for_each_ip_and_stores_only_a_hash(): void
    {
        self::assertFalse(bamstay_chat_ip_rate_limited($this->pdo));
        $_SERVER['REMOTE_ADDR'] = '192.0.2.21';
        self::assertFalse(bamstay_chat_ip_rate_limited($this->pdo));

        $hashes = $this->pdo->query('SELECT ip_hash FROM chat_rate_limits')->fetchAll(PDO::FETCH_COLUMN);
        self::assertCount(2, $hashes);
        foreach ($hashes as $hash) {
            self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $hash);
        }
        self::assertNotContains('192.0.2.20', $hashes);
        self::assertNotContains('192.0.2.21', $hashes);
    }

    public function test_a_request_after_the_window_expires_starts_a_new_window(): void
    {
        self::assertFalse(bamstay_chat_ip_rate_limited($this->pdo));
        $expiredAt = gmdate('Y-m-d H:i:s', time() - 61);
        $update = $this->pdo->prepare(
            'UPDATE chat_rate_limits
             SET attempts = 60, window_started_at = :expired_at, blocked_until = :expired_at'
        );
        $update->execute([':expired_at' => $expiredAt]);

        self::assertFalse(bamstay_chat_ip_rate_limited($this->pdo));
        self::assertSame(
            1,
            (int) $this->pdo->query('SELECT attempts FROM chat_rate_limits')->fetchColumn()
        );
    }
}
