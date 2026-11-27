<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/functions.php';

bamstay_start_session();
// Signed-in portal users of either role may reach this file; each branch enforces its own role:
// GET ?photo=1&tenant=<id> is administrator-only, everything else is tenant self-service.
$user = bamstay_require_portal_user(true);
$isAdmin = $user['role'] === 'admin';
$isTenant = $user['role'] === 'tenant' && $user['tenant_id'] !== null;

$privateDirectory = dirname(__DIR__) . '/private/profile-photos';
$allowedTypes = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
];
$maxBytes = 5 * 1024 * 1024;

/** Stream a stored profile photo after validating it, or exit with a JSON error. */
$serveProfilePhoto = static function (mixed $relativePath) use ($privateDirectory): void {
    if (!is_string($relativePath) || !preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $relativePath)) {
        bamstay_json(['error' => 'No profile photo has been uploaded yet.'], 404);
    }

    $photoPath = $privateDirectory . '/' . $relativePath;
    if (!is_file($photoPath) || !is_readable($photoPath)) {
        error_log('BAMStay profile photo file is missing: ' . $photoPath);
        bamstay_json(['error' => 'Your profile photo is temporarily unavailable.'], 404);
    }

    $image = @getimagesize($photoPath);
    $mimeByExtension = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    $extension = pathinfo($photoPath, PATHINFO_EXTENSION);
    if ($image === false || ($mimeByExtension[$extension] ?? null) !== ($image['mime'] ?? null)) {
        error_log('BAMStay profile photo failed image validation: ' . $photoPath);
        bamstay_json(['error' => 'Your profile photo could not be displayed.'], 500);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    header('Content-Type: ' . $mimeByExtension[$extension]);
    header('Content-Disposition: inline; filename="bamstay-profile-photo.' . $extension . '"');
    header('Cache-Control: private, no-store, max-age=0, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    readfile($photoPath);
    exit;
};

/** Serve a profile photo: administrators may fetch any tenant's photo, tenants only their own. */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $tenantParam = $_GET['tenant'] ?? null;
    if ($tenantParam !== null) {
        if (!$isAdmin) {
            bamstay_json(['error' => 'Administrator access is required.'], 403);
        }
        $photoTenantId = filter_var($tenantParam, FILTER_VALIDATE_INT);
        if ($photoTenantId === false || $photoTenantId < 1) {
            bamstay_json(['error' => 'Choose a valid tenant.'], 422);
        }
        try {
            $pdo = bamstay_database();
            $statement = $pdo->prepare('SELECT profile_photo_path FROM tenants WHERE id = :id LIMIT 1');
            $statement->execute([':id' => $photoTenantId]);
            $relativePath = $statement->fetchColumn();
        } catch (PDOException $exception) {
            error_log('BAMStay profile photo lookup failed: ' . $exception->getMessage());
            bamstay_json(['error' => 'That profile photo is temporarily unavailable.'], 503);
        }
        $serveProfilePhoto($relativePath === false ? null : $relativePath);
    }
    if (!$isTenant) {
        bamstay_json(['error' => 'This information is available to tenant accounts only.'], 403);
    }
    if (($_GET['photo'] ?? '') !== '1') {
        bamstay_json(['error' => 'Use GET ?photo=1 to view your portal avatar.'], 405);
    }
    try {
        $pdo = bamstay_database();
        $statement = $pdo->prepare('SELECT profile_photo_path FROM tenants WHERE id = :id AND status = \'active\' LIMIT 1');
        $statement->execute([':id' => $user['tenant_id']]);
        $relativePath = $statement->fetchColumn();
    } catch (PDOException $exception) {
        error_log('BAMStay profile photo lookup failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'Your profile photo is temporarily unavailable.'], 503);
    }
    $serveProfilePhoto($relativePath === false ? null : $relativePath);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST');
    bamstay_json(['error' => 'Use POST to update your profile photo.'], 405);
}
if (!$isTenant) {
    bamstay_json(['error' => 'This information is available to tenant accounts only.'], 403);
}

bamstay_check_csrf();
$action = $_POST['action'] ?? '';

try {
    $pdo = bamstay_database();
} catch (PDOException $exception) {
    error_log('BAMStay profile photo database connection failed: ' . $exception->getMessage());
    bamstay_json(['error' => 'Profile photos are temporarily unavailable.'], 503);
}

if ($action === 'remove') {
    try {
        $pdo->beginTransaction();
        $statement = $pdo->prepare('SELECT profile_photo_path FROM tenants WHERE id = :id FOR UPDATE');
        $statement->execute([':id' => $user['tenant_id']]);
        $current = $statement->fetchColumn();
        $pdo->prepare('UPDATE tenants SET profile_photo_path = NULL WHERE id = :id')->execute([':id' => $user['tenant_id']]);
        $pdo->commit();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay profile photo removal failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'Your profile photo could not be removed right now.'], 503);
    }
    if (is_string($current) && preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $current)) {
        $currentPath = $privateDirectory . '/' . $current;
        if (is_file($currentPath) && !unlink($currentPath)) {
            error_log('BAMStay could not remove the replaced profile photo file: ' . $currentPath);
        }
    }
    bamstay_json(['hasPhoto' => false, 'photoUrl' => null]);
}

if ($action !== 'upload') {
    bamstay_json(['error' => 'Unknown profile photo action.'], 422);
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
    error_log('BAMStay could not remove metadata from a profile photo.');
    bamstay_json(['error' => 'The photo could not be processed safely. Choose another image and try again.'], 422);
}

try {
    if (!is_dir($privateDirectory) && !mkdir($privateDirectory, 0750, true) && !is_dir($privateDirectory)) {
        throw new RuntimeException('The private profile photo directory could not be created.');
    }
} catch (Throwable $exception) {
    error_log('BAMStay profile photo directory could not be created: ' . $exception->getMessage());
    bamstay_json(['error' => 'Profile photos are temporarily unavailable.'], 500);
}

$extension = $allowedTypes[$mimeType];
$filename = bamstay_string_random(32) . '.' . $extension;
$destination = $privateDirectory . '/' . $filename;
if (!move_uploaded_file((string) $upload['tmp_name'], $destination)) {
    error_log('BAMStay profile photo move failed to ' . $destination);
    bamstay_json(['error' => 'The photo could not be saved. Please try again.'], 500);
}
try {
    $pdo->beginTransaction();
    $statement = $pdo->prepare('SELECT profile_photo_path FROM tenants WHERE id = :id FOR UPDATE');
    $statement->execute([':id' => $user['tenant_id']]);
    $previous = $statement->fetchColumn();
    $pdo->prepare('UPDATE tenants SET profile_photo_path = :path WHERE id = :id')->execute([
        ':path' => $filename,
        ':id' => $user['tenant_id'],
    ]);
    $pdo->commit();
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (is_file($destination)) {
        unlink($destination);
    }
    error_log('BAMStay profile photo update failed: ' . $exception->getMessage());
    bamstay_json(['error' => 'The photo could not be saved right now.'], 503);
}
if (is_string($previous) && preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $previous)) {
    $previousPath = $privateDirectory . '/' . $previous;
    if (is_file($previousPath) && !unlink($previousPath)) {
        error_log('BAMStay could not remove the replaced profile photo file: ' . $previousPath);
    }
}

bamstay_json(['hasPhoto' => true, 'photoUrl' => 'api/profile_photo.php?photo=1&t=' . time()]);
