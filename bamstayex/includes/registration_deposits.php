<?php
declare(strict_types=1);

const BAMSTAY_REGISTRATION_DEPOSIT_AMOUNT = 1800;
const BAMSTAY_REGISTRATION_GCASH_ACCOUNT_NAME = 'Ana Rose De Villa';
const BAMSTAY_REGISTRATION_GCASH_NUMBER = '09480690657';
const BAMSTAY_REGISTRATION_HOLD_HOURS = 24;

function bamstay_registration_deposit_payment_code(int $requestId): string
{
    if ($requestId < 1) {
        throw new InvalidArgumentException('Cannot create a deposit payment code for an invalid registration request.');
    }

    return 'BAM-DEP-' . gmdate('Ymd') . '-' . str_pad((string) $requestId, 8, '0', STR_PAD_LEFT);
}

function bamstay_generate_deposit_payment_code(PDO $pdo): string
{
    for ($i = 0; $i < 10; $i++) {
        $code = 'BAM-DEP-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $stmt = $pdo->prepare('SELECT 1 FROM registration_requests WHERE deposit_payment_code = :code LIMIT 1');
        $stmt->execute([':code' => $code]);
        if ($stmt->fetchColumn() === false) {
            return $code;
        }
    }
    throw new RuntimeException('Could not generate a unique deposit payment code.');
}

function bamstay_valid_registration_deposit_payment_code(int $requestId, string $paymentCode): bool
{
    return $requestId > 0
        && preg_match(
            '/^BAM-DEP-[0-9]{8}-' . preg_quote(str_pad((string) $requestId, 8, '0', STR_PAD_LEFT), '/') . '$/D',
            $paymentCode
        ) === 1;
}

function bamstay_registration_hold_deadline_label(string $holdExpiresAt): string
{
    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i:s',
        $holdExpiresAt,
        new DateTimeZone('UTC')
    );
    if ($date === false) {
        return $holdExpiresAt . ' UTC';
    }

    return $date->setTimezone(new DateTimeZone('Asia/Manila'))->format('M j, Y g:i A') . ' Philippine time';
}

function bamstay_valid_registration_deposit_reference(string $reference): bool
{
    return preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._\/-]{2,99}$/D', trim($reference)) === 1;
}

function bamstay_remove_expired_registration_documents(PDO $pdo, int $requestId): array
{
    if (!$pdo->inTransaction() || $requestId < 1) {
        throw new LogicException('Expired registration files must be removed inside a valid transaction.');
    }

    $filenames = [];

    // Check registration_verification_files table
    try {
        $select = $pdo->prepare(
            'SELECT filename FROM registration_verification_files
             WHERE registration_request_id = :id FOR UPDATE'
        );
        $select->execute([':id' => $requestId]);
        $filenames = array_merge($filenames, array_column($select->fetchAll(PDO::FETCH_ASSOC), 'filename'));
        $delete = $pdo->prepare('DELETE FROM registration_verification_files WHERE registration_request_id = :id');
        $delete->execute([':id' => $requestId]);
    } catch (PDOException $e) {
        // Table may not exist
    }

    // Check registration_request_images table
    try {
        $select = $pdo->prepare(
            'SELECT file_path FROM registration_request_images
             WHERE registration_request_id = :id FOR UPDATE'
        );
        $select->execute([':id' => $requestId]);
        $paths = array_column($select->fetchAll(PDO::FETCH_ASSOC), 'file_path');
        $filenames = array_merge($filenames, $paths);
        $delete = $pdo->prepare('DELETE FROM registration_request_images WHERE registration_request_id = :id');
        $delete->execute([':id' => $requestId]);
    } catch (PDOException $e) {
        // Table may not exist
    }

    return $filenames;
}

function bamstay_delete_expired_registration_files(array $filenames, string $privateDirectory): void
{
    foreach ($filenames as $filename) {
        if (!is_string($filename) || !preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $filename)) {
            error_log('BAMStay expired registration contains an invalid private filename.');
            continue;
        }
        $path = rtrim($privateDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $filename;
        if (is_file($path) && !unlink($path)) {
            error_log('BAMStay could not delete a private image after its registration hold expired.');
        }
    }
}

function bamstay_update_registration_deposit_email_status(PDO $pdo, int $requestId, bool $sent): void
{
    if ($requestId < 1) {
        throw new InvalidArgumentException('Cannot update deposit receipt delivery for an invalid registration request.');
    }

    $statement = $pdo->prepare(
        "UPDATE registration_requests
         SET deposit_email_status = :status,
             deposit_email_sent_at = :sent_at
         WHERE id = :id AND deposit_verified_at IS NOT NULL"
    );
    $statement->execute([
        ':status' => $sent ? 'sent' : 'failed',
        ':sent_at' => $sent ? gmdate('Y-m-d H:i:s') : null,
        ':id' => $requestId,
    ]);
    if ($statement->rowCount() !== 1) {
        throw new RuntimeException('Deposit receipt delivery status was not updated.');
    }
}
