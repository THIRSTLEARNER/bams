<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/includes/security.php';

$pdo = bamstay_database();
$config = require dirname(__DIR__) . '/config.php';
$configuredStoragePath = $config['private_storage_path'] ?? null;
$storageBase = is_string($configuredStoragePath) && trim($configuredStoragePath) !== ''
    ? rtrim($configuredStoragePath, '/\\')
    : dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'bamstay-private';
$proofDirectory = $storageBase . DIRECTORY_SEPARATOR . 'cleaning-proofs';
$extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
$maxFileSize = 5 * 1024 * 1024;
$maxPacket = (int) $pdo->query('SELECT @@max_allowed_packet')->fetchColumn();
$rows = $pdo->query(
    'SELECT id, proof_filename, proof_mime, proof_data
     FROM cleaning_assignments
     WHERE proof_filename IS NOT NULL
     ORDER BY id'
)->fetchAll(PDO::FETCH_ASSOC);
$update = $pdo->prepare(
    'UPDATE cleaning_assignments
     SET proof_mime = :mime, proof_data = :data
     WHERE id = :id AND proof_filename = :filename AND proof_data IS NULL'
);
$verify = $pdo->prepare(
    'SELECT proof_mime, OCTET_LENGTH(proof_data) AS proof_size, SHA2(proof_data, 256) AS proof_hash
     FROM cleaning_assignments WHERE id = :id AND proof_filename = :filename LIMIT 1'
);

$migrated = 0;
$alreadyStored = 0;
$filesRemoved = 0;
foreach ($rows as $row) {
    $filename = $row['proof_filename'];
    if (!is_string($filename) || preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $filename) !== 1) {
        throw new RuntimeException('Invalid cleaning proof filename for assignment ' . (int) $row['id'] . '.');
    }

    $path = $proofDirectory . DIRECTORY_SEPARATOR . $filename;
    $fileExists = is_file($path);
    if ($row['proof_data'] === null) {
        if (!$fileExists) {
            throw new RuntimeException('The proof file is missing for assignment ' . (int) $row['id'] . '.');
        }
        $data = file_get_contents($path);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!is_string($data) || $data === '' || strlen($data) > $maxFileSize || !is_string($mime) || !isset($extensions[$mime])) {
            throw new RuntimeException('The proof file is invalid or exceeds 5 MB for assignment ' . (int) $row['id'] . '.');
        }
        if (pathinfo($filename, PATHINFO_EXTENSION) !== $extensions[$mime]) {
            throw new RuntimeException('The proof file type does not match its stored filename for assignment ' . (int) $row['id'] . '.');
        }
        if (strlen($data) + 65536 > $maxPacket) {
            throw new RuntimeException('The proof image exceeds max_allowed_packet. Set it to at least 16M and restart MariaDB.');
        }

        $pdo->beginTransaction();
        $update->bindValue(':mime', $mime, PDO::PARAM_STR);
        $update->bindValue(':data', $data, PDO::PARAM_LOB);
        $update->bindValue(':id', (int) $row['id'], PDO::PARAM_INT);
        $update->bindValue(':filename', $filename, PDO::PARAM_STR);
        $update->execute();
        if ($update->rowCount() !== 1) {
            $pdo->rollBack();
            throw new RuntimeException('The proof record changed during migration for assignment ' . (int) $row['id'] . '.');
        }
        $pdo->commit();
        $migrated++;
    } else {
        $alreadyStored++;
    }

    $verify->execute([':id' => (int) $row['id'], ':filename' => $filename]);
    $stored = $verify->fetch(PDO::FETCH_ASSOC);
    if ($stored === false || !is_string($stored['proof_mime']) || !isset($extensions[$stored['proof_mime']]) || (int) $stored['proof_size'] < 1) {
        throw new RuntimeException('The proof blob could not be verified for assignment ' . (int) $row['id'] . '.');
    }
    if (pathinfo($filename, PATHINFO_EXTENSION) !== $extensions[$stored['proof_mime']]) {
        throw new RuntimeException('The stored proof type does not match its filename for assignment ' . (int) $row['id'] . '.');
    }

    if ($fileExists) {
        $fileHash = hash_file('sha256', $path);
        if (!is_string($fileHash) || !is_string($stored['proof_hash']) || !hash_equals($fileHash, $stored['proof_hash'])) {
            throw new RuntimeException('The database proof does not match the source file for assignment ' . (int) $row['id'] . '.');
        }
        if (!unlink($path)) {
            throw new RuntimeException('The database proof was verified, but the old file could not be removed for assignment ' . (int) $row['id'] . '.');
        }
        $filesRemoved++;
    }
}

echo 'Cleaning proof migration complete. New blobs: ' . $migrated
    . '; already stored: ' . $alreadyStored
    . '; verified legacy files removed: ' . $filesRemoved . PHP_EOL;
