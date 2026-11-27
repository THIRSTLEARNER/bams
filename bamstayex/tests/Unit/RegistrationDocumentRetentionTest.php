<?php

namespace Tests\Unit;

use PDO;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/includes/functions.php';

class RegistrationDocumentRetentionTest extends TestCase
{
    private PDO $pdo;
    private string $privateDirectory;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            "CREATE TABLE registration_requests (
                id INTEGER PRIMARY KEY,
                tenant_id INTEGER NOT NULL,
                status TEXT NOT NULL
            )"
        );
        $this->pdo->exec(
            "CREATE TABLE registration_verification_files (
                id INTEGER PRIMARY KEY,
                registration_request_id INTEGER NOT NULL,
                filename TEXT NOT NULL,
                image_type TEXT NOT NULL
            )"
        );
        $this->privateDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bamstay-retention-' . bin2hex(random_bytes(6));
        if (!mkdir($this->privateDirectory, 0700, true)) {
            self::fail('The isolated image retention test directory could not be created.');
        }
        $this->pdo->exec("INSERT INTO registration_requests VALUES (1, 7, 'converted')");
        $this->pdo->exec("INSERT INTO registration_requests VALUES (2, 8, 'converted')");
        $this->pdo->exec("INSERT INTO registration_requests VALUES (3, 9, 'pending')");
        $this->pdo->exec(
            "INSERT INTO registration_verification_files VALUES
                (1, 1, 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.jpg', 'document'),
                (2, 1, 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.jpg', 'selfie'),
                (3, 2, 'cccccccccccccccccccccccccccccccc.jpg', 'document'),
                (4, 3, 'dddddddddddddddddddddddddddddddd.jpg', 'document')"
        );
        foreach ([
            'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.jpg',
            'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.jpg',
            'cccccccccccccccccccccccccccccccc.jpg',
            'dddddddddddddddddddddddddddddddd.jpg',
        ] as $filename) {
            file_put_contents($this->privateDirectory . DIRECTORY_SEPARATOR . $filename, $filename);
        }
    }

    protected function tearDown(): void
    {
        foreach (new \DirectoryIterator($this->privateDirectory) as $file) {
            if ($file->isFile()) {
                unlink($file->getPathname());
            }
        }
        rmdir($this->privateDirectory);
    }

    public function test_it_removes_only_the_converted_tenants_documents_and_preserves_their_selfie(): void
    {
        bamstay_delete_registration_documents_after_digital_id($this->pdo, 7, $this->privateDirectory);

        self::assertFileDoesNotExist($this->privateDirectory . DIRECTORY_SEPARATOR . 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.jpg');
        self::assertFileExists($this->privateDirectory . DIRECTORY_SEPARATOR . 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.jpg');
        self::assertFileExists($this->privateDirectory . DIRECTORY_SEPARATOR . 'cccccccccccccccccccccccccccccccc.jpg');
        self::assertFileExists($this->privateDirectory . DIRECTORY_SEPARATOR . 'dddddddddddddddddddddddddddddddd.jpg');
        self::assertSame(
            [['id' => 2, 'image_type' => 'selfie']],
            $this->pdo->query(
                'SELECT id, image_type FROM registration_verification_files WHERE registration_request_id = 1'
            )->fetchAll(PDO::FETCH_ASSOC)
        );
    }
}
