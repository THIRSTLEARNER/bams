<?php

namespace Tests\Unit;

use PDO;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/includes/registration_deposits.php';

class RegistrationDepositFlowTest extends TestCase
{
    public function test_it_generates_a_payment_code_for_a_valid_application(): void
    {
        self::assertSame(
            'BAM-DEP-' . gmdate('Ymd') . '-00000042',
            bamstay_registration_deposit_payment_code(42)
        );
        self::assertTrue(
            bamstay_valid_registration_deposit_payment_code(
                42,
                bamstay_registration_deposit_payment_code(42)
            )
        );
        self::assertFalse(bamstay_valid_registration_deposit_payment_code(42, 'BAM-DEP-20260301-00000041'));
    }

    public function test_it_accepts_only_valid_gcash_transaction_references(): void
    {
        self::assertTrue(bamstay_valid_registration_deposit_reference('123456789012'));
        self::assertTrue(bamstay_valid_registration_deposit_reference('GCash ref-2026/03'));
        self::assertFalse(bamstay_valid_registration_deposit_reference(''));
        self::assertFalse(bamstay_valid_registration_deposit_reference('ab'));
        self::assertFalse(bamstay_valid_registration_deposit_reference('reference <script>'));
    }

    public function test_it_formats_utc_hold_deadlines_in_philippine_time(): void
    {
        self::assertSame(
            'Mar 1, 2026 6:00 PM Philippine time',
            bamstay_registration_hold_deadline_label('2026-03-01 10:00:00')
        );
    }

    public function test_it_records_verified_receipt_email_delivery_status(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec(
            "CREATE TABLE registration_requests (
                id INTEGER PRIMARY KEY,
                deposit_verified_at TEXT NULL,
                deposit_email_status TEXT NOT NULL DEFAULT 'not_sent',
                deposit_email_sent_at TEXT NULL
            )"
        );
        $pdo->exec("INSERT INTO registration_requests (id, deposit_verified_at) VALUES (7, '2026-03-01 10:00:00')");

        bamstay_update_registration_deposit_email_status($pdo, 7, true);
        $request = $pdo->query(
            'SELECT deposit_email_status, deposit_email_sent_at FROM registration_requests WHERE id = 7'
        )->fetch(PDO::FETCH_ASSOC);
        self::assertSame('sent', $request['deposit_email_status']);
        self::assertNotNull($request['deposit_email_sent_at']);

        bamstay_update_registration_deposit_email_status($pdo, 7, false);
        $request = $pdo->query(
            'SELECT deposit_email_status, deposit_email_sent_at FROM registration_requests WHERE id = 7'
        )->fetch(PDO::FETCH_ASSOC);
        self::assertSame('failed', $request['deposit_email_status']);
        self::assertNull($request['deposit_email_sent_at']);
    }

    public function test_it_reports_missing_verified_applications_when_saving_receipt_status(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec(
            "CREATE TABLE registration_requests (
                id INTEGER PRIMARY KEY,
                deposit_verified_at TEXT NULL,
                deposit_email_status TEXT NOT NULL DEFAULT 'not_sent',
                deposit_email_sent_at TEXT NULL
            )"
        );

        $this->expectException(\RuntimeException::class);
        bamstay_update_registration_deposit_email_status($pdo, 42, true);
    }
}
