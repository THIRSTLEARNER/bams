<?php

namespace Tests\Unit;

use PDO;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/includes/functions.php';

class TenantCredentialEmailStatusTest extends TestCase
{
    public function test_it_records_sent_and_failed_credential_email_delivery(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec(
            "CREATE TABLE tenants (
                id INTEGER PRIMARY KEY,
                credentials_email_status TEXT NOT NULL DEFAULT 'not_sent',
                credentials_email_sent_at TEXT NULL
            )"
        );
        $pdo->exec("INSERT INTO tenants (id) VALUES (7)");

        bamstay_update_tenant_credentials_email_status($pdo, 7, true);
        $tenant = $pdo->query('SELECT credentials_email_status, credentials_email_sent_at FROM tenants WHERE id = 7')
            ->fetch(PDO::FETCH_ASSOC);
        self::assertSame('sent', $tenant['credentials_email_status']);
        self::assertNotNull($tenant['credentials_email_sent_at']);

        bamstay_update_tenant_credentials_email_status($pdo, 7, false);
        $tenant = $pdo->query('SELECT credentials_email_status, credentials_email_sent_at FROM tenants WHERE id = 7')
            ->fetch(PDO::FETCH_ASSOC);
        self::assertSame('failed', $tenant['credentials_email_status']);
        self::assertNull($tenant['credentials_email_sent_at']);
    }

    public function test_it_reports_a_missing_tenant_instead_of_succeeding_silently(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec(
            "CREATE TABLE tenants (
                id INTEGER PRIMARY KEY,
                credentials_email_status TEXT NOT NULL DEFAULT 'not_sent',
                credentials_email_sent_at TEXT NULL
            )"
        );

        $this->expectException(\RuntimeException::class);
        bamstay_update_tenant_credentials_email_status($pdo, 7, true);
    }
}
