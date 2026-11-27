<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/includes/notifications.php';

class BamstayMailTransportSettingsTest extends TestCase
{
    private array $originalEnvironment = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['MAIL_MAILER', 'MAIL_HOST', 'MAIL_PORT', 'MAIL_USERNAME', 'MAIL_PASSWORD', 'MAIL_ENCRYPTION', 'MAIL_FROM_ADDRESS'] as $key) {
            $this->originalEnvironment[$key] = [
                'process' => getenv($key),
                'environment' => $_ENV[$key] ?? null,
                'server' => $_SERVER[$key] ?? null,
            ];
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->originalEnvironment as $key => $values) {
            if ($values['process'] === false) {
                putenv($key);
            } else {
                putenv($key . '=' . $values['process']);
            }

            if ($values['environment'] === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $values['environment'];
            }

            if ($values['server'] === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $values['server'];
            }
        }

        parent::tearDown();
    }

    public function test_it_reads_gmail_smtp_settings_from_environment(): void
    {
        $this->setMailEnvironment([
            'MAIL_MAILER' => 'smtp',
            'MAIL_HOST' => 'smtp.gmail.com',
            'MAIL_PORT' => '587',
            'MAIL_USERNAME' => 'sender@example.com',
            'MAIL_PASSWORD' => 'local-app-password',
            'MAIL_ENCRYPTION' => 'tls',
        ]);

        self::assertSame([
            'host' => 'smtp.gmail.com',
            'port' => 587,
            'username' => 'sender@example.com',
            'password' => 'local-app-password',
        ], bamstay_mail_transport_settings('sender@example.com'));
    }

    public function test_it_rejects_an_incomplete_or_mismatched_smtp_configuration(): void
    {
        $this->setMailEnvironment([
            'MAIL_MAILER' => 'smtp',
            'MAIL_HOST' => 'smtp.gmail.com',
            'MAIL_PORT' => '587',
            'MAIL_USERNAME' => 'different@example.com',
            'MAIL_PASSWORD' => 'local-app-password',
            'MAIL_ENCRYPTION' => 'tls',
        ]);

        self::assertNull(bamstay_mail_transport_settings('sender@example.com'));
    }

    public function test_environment_sender_overrides_the_legacy_config_sender(): void
    {
        $this->setMailEnvironment(['MAIL_FROM_ADDRESS' => 'sender@example.com']);

        self::assertSame(
            'sender@example.com',
            bamstay_notification_sender(['from' => 'legacy@example.com'])
        );
    }

    private function setMailEnvironment(array $values): void
    {
        foreach ($values as $key => $value) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}
