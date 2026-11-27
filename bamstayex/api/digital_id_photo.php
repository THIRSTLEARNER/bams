<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/functions.php';

bamstay_start_session();
// Administrators upload the photo for any tenant via tenantId; tenants manage their own card photo.
$user = bamstay_require_portal_user(true);
$isAdmin = $user['role'] === 'admin';
$isTenant = $user['role'] === 'tenant' && $user['tenant_id'] !== null;

$privateDirectory = dirname(__DIR__) . '/private/digital-id-photos';
$allowedTypes = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
];
$maxBytes = 5 * 1024 * 1024;

/** Stream a stored Digital ID card photo after validating it, or exit with a JSON error. */
$serveDigitalIdPhoto = static function (mixed $relativePath) use ($privateDirectory): void {
    if (!is_string($relativePath) || !preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $relativePath)) {
        bamstay_json(['error' => 'No Digital ID card photo has been uploaded yet.'], 404);
    }

    $photoPath = $privateDirectory . '/' . $relativePath;
    if (!is_file($photoPath) || !is_readable($photoPath)) {
        error_log('BAMStay Digital ID photo file is missing: ' . $photoPath);
        bamstay_json(['error' => 'The Digital ID card photo is temporarily unavailable.'], 404);
    }

    $image = @getimagesize($photoPath);
    $mimeByExtension = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    $extension = pathinfo($photoPath, PATHINFO_EXTENSION);
    if ($image === false || ($mimeByExtension[$extension] ?? null) !== ($image['mime'] ?? null)) {
        error_log('BAMStay Digital ID photo failed image validation: ' . $photoPath);
        bamstay_json(['error' => 'The Digital ID card photo could not be displayed.'], 500);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    header('Content-Type: ' . $mimeByExtension[$extension]);
    header('Content-Disposition: inline; filename="bamstay-digital-id.' . $extension . '"');
    header('Cache-Control: private, no-store, max-age=0, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    readfile($photoPath);
    exit;
};

/** Resolve which tenant the request targets, or exit with a JSON error. */
$targetTenantId = static function (mixed $tenantParam) use ($isAdmin, $isTenant, $user): int {
    if ($isAdmin) {
        $tenantId = filter_var($tenantParam, FILTER_VALIDATE_INT);
        if ($tenantId === false || $tenantId < 1) {
            bamstay_json(['error' => 'Choose a valid tenant.'], 422);
        }
        return $tenantId;
    }
    if ($isTenant) {
        return (int) $user['tenant_id'];
    }
    bamstay_json(['error' => 'This information is available to tenant accounts only.'], 403);
};

/** Serve a Digital ID card photo: administrators may fetch any tenant's photo, tenants only their own. */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $tenantParam = $_GET['tenant'] ?? null;
    if ($tenantParam !== null && !$isAdmin) {
        bamstay_json(['error' => 'Administrator access is required.'], 403);
    }
    $tenantId = $targetTenantId($tenantParam);
    try {
        $pdo = bamstay_database();
        $statement = $isAdmin
            ? $pdo->prepare('SELECT digital_id_photo_path FROM tenants WHERE id = :id LIMIT 1')
            : $pdo->prepare("SELECT digital_id_photo_path FROM tenants WHERE id = :id AND status = 'active' LIMIT 1");
        $statement->execute([':id' => $tenantId]);
        $relativePath = $statement->fetchColumn();
    } catch (PDOException $exception) {
        error_log('BAMStay Digital ID photo lookup failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'The Digital ID card photo is temporarily unavailable.'], 503);
    }
    $serveDigitalIdPhoto($relativePath === false ? null : $relativePath);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST');
    bamstay_json(['error' => 'Use POST to update the Digital ID card photo.'], 405);
}

bamstay_check_csrf();
$action = $_POST['action'] ?? '';
$tenantId = $targetTenantId($_POST['tenantId'] ?? null);

try {
    $pdo = bamstay_database();
} catch (PDOException $exception) {
    error_log('BAMStay Digital ID photo database connection failed: ' . $exception->getMessage());
    bamstay_json(['error' => 'Digital ID card photos are temporarily unavailable.'], 503);
}

$photoUrl = static function (int $id, bool $admin): string {
    return $admin
        ? 'api/digital_id_photo.php?photo=1&tenant=' . $id . '&t=' . time()
        : 'api/digital_id_photo.php?photo=1&t=' . time();
};

if ($action === 'remove') {
    try {
        $pdo->beginTransaction();
        $statement = $pdo->prepare('SELECT digital_id_photo_path FROM tenants WHERE id = :id FOR UPDATE');
        $statement->execute([':id' => $tenantId]);
        $current = $statement->fetchColumn();
        $pdo->prepare('UPDATE tenants SET digital_id_photo_path = NULL WHERE id = :id')->execute([':id' => $tenantId]);
        $pdo->commit();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay Digital ID photo removal failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'The Digital ID card photo could not be removed right now.'], 503);
    }
    if (is_string($current) && preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $current)) {
        $currentPath = $privateDirectory . '/' . $current;
        if (is_file($currentPath) && !unlink($currentPath)) {
            error_log('BAMStay could not remove the replaced Digital ID photo file: ' . $currentPath);
        }
    }
    bamstay_json(['hasPhoto' => false, 'hasCustomPhoto' => false, 'photoUrl' => null]);
}

if ($action !== 'upload') {
    bamstay_json(['error' => 'Unknown Digital ID photo action.'], 422);
}

// The target tenant must exist (an upload for a deleted tenant would strand the file).
try {
    $exists = $pdo->prepare('SELECT id FROM tenants WHERE id = :id LIMIT 1');
    $exists->execute([':id' => $tenantId]);
    if ($exists->fetchColumn() === false) {
        bamstay_json(['error' => 'Choose a valid tenant.'], 404);
    }
} catch (PDOException $exception) {
    error_log('BAMStay Digital ID photo tenant lookup failed: ' . $exception->getMessage());
    bamstay_json(['error' => 'Digital ID card photos are temporarily unavailable.'], 503);
}

$upload = $_FILES['photo'] ?? null;
if (!is_array($upload) || !isset($upload['error'], $upload['tmp_name'], $upload['size'])) {
    bamstay_json(['error' => 'Choose a photo to upload.'], 422);
}
if ((int) $upload['error'] !== UPLOAD_ERR_OK) {
    $message = match ((int) $upload['error']) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The photo is too large. Choose an image under 5 MB.',
        UPLOAD_ERR_NO_FILE => 'Choose a photo to upload.',
        default => 'The photo could not be uploaded. Please try again.',
    };
    bamstay_json(['error' => $message], 422);
}
if ((int) $upload['size'] < 1 || (int) $upload['size'] > $maxBytes || !is_uploaded_file((string) $upload['tmp_name'])) {
    bamstay_json(['error' => 'Choose an image under 5 MB.'], 422);
}

$imageInfo = @getimagesize((string) $upload['tmp_name']);
$mimeType = class_exists(finfo::class)
    ? (new finfo(FILEINFO_MIME_TYPE))->file((string) $upload['tmp_name'])
    : ($imageInfo['mime'] ?? null);
if (
    $imageInfo === false
    || !isset($allowedTypes[$mimeType])
    || $imageInfo['mime'] !== $mimeType
    || $imageInfo[0] < 160
    || $imageInfo[1] < 160
    || $imageInfo[0] > 8000
    || $imageInfo[1] > 8000
    || $imageInfo[0] * $imageInfo[1] > 25000000
) {
    bamstay_json(['error' => 'Use a valid JPG, PNG, or WebP photo between 160 × 160 and 8,000 × 8,000 pixels.'], 422);
}

try {
    bamstay_strip_image_metadata_file((string) $upload['tmp_name'], $mimeType);
} catch (RuntimeException) {
    error_log('BAMStay could not remove metadata from a Digital ID photo.');
    bamstay_json(['error' => 'The photo could not be processed safely. Choose another image and try again.'], 422);
}

try {
    if (!is_dir($privateDirectory) && !mkdir($privateDirectory, 0750, true) && !is_dir($privateDirectory)) {
        throw new RuntimeException('The private Digital ID photo directory could not be created.');
    }
} catch (Throwable $exception) {
    error_log('BAMStay Digital ID photo directory could not be created: ' . $exception->getMessage());
    bamstay_json(['error' => 'Digital ID card photos are temporarily unavailable.'], 500);
}

$extension = $allowedTypes[$mimeType];
$filename = bamstay_string_random(32) . '.' . $extension;
$destination = $privateDirectory . '/' . $filename;
if (!move_uploaded_file((string) $upload['tmp_name'], $destination)) {
    error_log('BAMStay Digital ID photo move failed to ' . $destination);
    bamstay_json(['error' => 'The photo could not be saved. Please try again.'], 500);
}
try {
    $pdo->beginTransaction();
    $statement = $pdo->prepare('SELECT digital_id_photo_path FROM tenants WHERE id = :id FOR UPDATE');
    $statement->execute([':id' => $tenantId]);
    $previous = $statement->fetchColumn();
    $pdo->prepare('UPDATE tenants SET digital_id_photo_path = :path WHERE id = :id')->execute([
        ':path' => $filename,
        ':id' => $tenantId,
    ]);
    $pdo->commit();
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (is_file($destination)) {
        unlink($destination);
    }
    error_log('BAMStay Digital ID photo update failed: ' . $exception->getMessage());
    bamstay_json(['error' => 'The photo could not be saved right now.'], 503);
}
if (is_string($previous) && preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $previous)) {
    $previousPath = $privateDirectory . '/' . $previous;
    if (is_file($previousPath) && !unlink($previousPath)) {
        error_log('BAMStay could not remove the replaced Digital ID photo file: ' . $previousPath);
    }
}

bamstay_json(['hasPhoto' => true, 'hasCustomPhoto' => true, 'photoUrl' => $photoUrl($tenantId, $isAdmin)]);
