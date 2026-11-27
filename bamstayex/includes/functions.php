<?php
declare(strict_types=1);

require_once __DIR__ . '/notifications.php';

if (!function_exists('e')) {
    function e(string|int|null $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('bamstay_string_random')) {
    function bamstay_string_random(int $length = 32): string
    {
        $length = max(1, $length);
        $bytes = (int) ceil($length / 2);
        return substr(bin2hex(random_bytes($bytes)), 0, $length);
    }
}

function bamstay_temporary_password_expiry(): string
{
    $config = require dirname(__DIR__) . '/config.php';
    $hours = is_array($config) ? ($config['temporary_password_expiry_hours'] ?? 24) : null;
    if (!is_int($hours) || $hours < 1 || $hours > 168) {
        throw new RuntimeException('Temporary password expiry must be configured from 1 to 168 hours.');
    }

    return gmdate('Y-m-d H:i:s', time() + ($hours * 60 * 60));
}

function bamstay_generate_temporary_password(): string
{
    return rtrim(strtr(base64_encode(random_bytes(24)), '+/', 'AZ'), '=');
}

function bamstay_update_tenant_credentials_email_status(PDO $pdo, int $tenantId, bool $sent): void
{
    if ($tenantId < 1) {
        throw new InvalidArgumentException('Cannot update credential delivery for an invalid tenant.');
    }

    $statement = $pdo->prepare(
        'UPDATE tenants SET credentials_email_status = :status, credentials_email_sent_at = :sent_at
         WHERE id = :id'
    );
    $statement->execute([
        ':status' => $sent ? 'sent' : 'failed',
        ':sent_at' => $sent ? gmdate('Y-m-d H:i:s') : null,
        ':id' => $tenantId,
    ]);
    if ($statement->rowCount() !== 1) {
        throw new RuntimeException('Tenant credential delivery status was not updated.');
    }
}

function bamstay_strip_image_metadata(string $image, string $mimeType): string
{
    return match ($mimeType) {
        'image/jpeg' => bamstay_strip_jpeg_metadata($image),
        'image/png' => bamstay_strip_png_metadata($image),
        'image/webp' => bamstay_strip_webp_metadata($image),
        default => throw new RuntimeException('The uploaded image format cannot be sanitized.'),
    };
}

function bamstay_strip_image_metadata_file(string $path, string $mimeType): void
{
    $image = file_get_contents($path);
    if ($image === false) {
        throw new RuntimeException('The uploaded image could not be read for sanitization.');
    }

    $sanitizedImage = bamstay_strip_image_metadata($image, $mimeType);
    if (file_put_contents($path, $sanitizedImage, LOCK_EX) !== strlen($sanitizedImage)) {
        throw new RuntimeException('The uploaded image metadata could not be removed.');
    }
}

function bamstay_strip_jpeg_metadata(string $image): string
{
    $length = strlen($image);
    if ($length < 4 || substr($image, 0, 2) !== "\xFF\xD8") {
        throw new RuntimeException('The uploaded JPEG image is malformed.');
    }

    $output = substr($image, 0, 2);
    $offset = 2;
    while ($offset < $length) {
        $segmentStart = $offset;
        if (ord($image[$offset]) !== 0xFF) {
            throw new RuntimeException('The uploaded JPEG image is malformed.');
        }
        while ($offset < $length && ord($image[$offset]) === 0xFF) {
            $offset++;
        }
        if ($offset >= $length) {
            throw new RuntimeException('The uploaded JPEG image is incomplete.');
        }

        $marker = ord($image[$offset++]);
        if ($marker === 0x00) {
            throw new RuntimeException('The uploaded JPEG image is malformed.');
        }
        if ($marker === 0xD9) {
            $output .= "\xFF\xD9";
            return $output;
        }
        if (in_array($marker, [0x01, 0xD8, 0xD0, 0xD1, 0xD2, 0xD3, 0xD4, 0xD5, 0xD6, 0xD7], true)) {
            $output .= substr($image, $segmentStart, $offset - $segmentStart);
            continue;
        }
        if ($offset + 2 > $length) {
            throw new RuntimeException('The uploaded JPEG image is incomplete.');
        }

        $segmentLength = unpack('nlength', substr($image, $offset, 2))['length'];
        $segmentEnd = $offset + $segmentLength;
        if ($segmentLength < 2 || $segmentEnd > $length) {
            throw new RuntimeException('The uploaded JPEG image is malformed.');
        }

        $isScan = $marker === 0xDA;
        if (!in_array($marker, [0xE1, 0xEC, 0xED, 0xFE], true)) {
            $output .= substr($image, $segmentStart, $segmentEnd - $segmentStart);
        }
        $offset = $segmentEnd;

        if (!$isScan) {
            continue;
        }

        $scanCursor = $offset;
        while ($scanCursor < $length) {
            if (ord($image[$scanCursor]) !== 0xFF) {
                $scanCursor++;
                continue;
            }

            $markerStart = $scanCursor;
            $markerCursor = $scanCursor + 1;
            while ($markerCursor < $length && ord($image[$markerCursor]) === 0xFF) {
                $markerCursor++;
            }
            if ($markerCursor >= $length) {
                throw new RuntimeException('The uploaded JPEG image is incomplete.');
            }
            $scanMarker = ord($image[$markerCursor]);
            if ($scanMarker === 0x00 || ($scanMarker >= 0xD0 && $scanMarker <= 0xD7)) {
                $scanCursor = $markerCursor + 1;
                continue;
            }

            $output .= substr($image, $offset, $markerStart - $offset);
            $offset = $markerStart;
            break;
        }
        if ($scanCursor >= $length) {
            throw new RuntimeException('The uploaded JPEG image is incomplete.');
        }
    }

    throw new RuntimeException('The uploaded JPEG image is incomplete.');
}

function bamstay_strip_png_metadata(string $image): string
{
    $signature = "\x89PNG\r\n\x1A\n";
    $length = strlen($image);
    if ($length < 20 || substr($image, 0, 8) !== $signature) {
        throw new RuntimeException('The uploaded PNG image is malformed.');
    }

    $preservedChunks = [
        'IHDR', 'PLTE', 'IDAT', 'IEND', 'tRNS', 'cHRM', 'gAMA', 'iCCP', 'sRGB',
        'sBIT', 'bKGD', 'pHYs', 'hIST', 'acTL', 'fcTL', 'fdAT',
    ];
    $output = $signature;
    $offset = 8;
    while ($offset + 12 <= $length) {
        $chunkStart = $offset;
        $chunkLength = unpack('Nlength', substr($image, $offset, 4))['length'];
        $chunkEnd = $offset + 12 + $chunkLength;
        if ($chunkEnd > $length) {
            throw new RuntimeException('The uploaded PNG image is incomplete.');
        }
        $chunkType = substr($image, $offset + 4, 4);
        if (in_array($chunkType, $preservedChunks, true)) {
            $output .= substr($image, $chunkStart, $chunkEnd - $chunkStart);
        }
        $offset = $chunkEnd;
        if ($chunkType === 'IEND') {
            return $output;
        }
    }

    throw new RuntimeException('The uploaded PNG image is incomplete.');
}

function bamstay_strip_webp_metadata(string $image): string
{
    $length = strlen($image);
    if ($length < 20 || substr($image, 0, 4) !== 'RIFF' || substr($image, 8, 4) !== 'WEBP') {
        throw new RuntimeException('The uploaded WebP image is malformed.');
    }
    $declaredLength = unpack('Vlength', substr($image, 4, 4))['length'];
    if ($declaredLength !== $length - 8) {
        throw new RuntimeException('The uploaded WebP image is incomplete.');
    }

    $chunks = '';
    $offset = 12;
    while ($offset + 8 <= $length) {
        $chunkStart = $offset;
        $chunkType = substr($image, $offset, 4);
        $chunkLength = unpack('Vlength', substr($image, $offset + 4, 4))['length'];
        $chunkEnd = $offset + 8 + $chunkLength + ($chunkLength % 2);
        if ($chunkEnd > $length) {
            throw new RuntimeException('The uploaded WebP image is incomplete.');
        }
        if (!in_array($chunkType, ['EXIF', 'XMP '], true)) {
            $chunk = substr($image, $chunkStart, $chunkEnd - $chunkStart);
            if ($chunkType === 'VP8X') {
                if ($chunkLength < 10) {
                    throw new RuntimeException('The uploaded WebP image is malformed.');
                }
                $chunk[8] = chr(ord($chunk[8]) & ~0x0C);
            }
            $chunks .= $chunk;
        }
        $offset = $chunkEnd;
    }
    if ($offset !== $length) {
        throw new RuntimeException('The uploaded WebP image is incomplete.');
    }

    $output = 'RIFF' . pack('V', strlen($chunks) + 4) . 'WEBP' . $chunks;
    return $output;
}

function bamstay_delete_registration_documents_after_digital_id(PDO $pdo, int $tenantId, string $privateDirectory): void
{
    if ($tenantId < 1) {
        throw new InvalidArgumentException('Cannot delete verification documents for an invalid tenant.');
    }

    $documents = $pdo->prepare(
        "SELECT f.id, f.filename FROM registration_requests r
         JOIN registration_verification_files f ON f.registration_request_id = r.id
         WHERE r.tenant_id = :tenant_id AND r.status = 'converted' AND f.image_type = 'document'"
    );
    $documents->execute([':tenant_id' => $tenantId]);
    $deletedIds = [];
    foreach ($documents->fetchAll(PDO::FETCH_ASSOC) as $document) {
        $filename = $document['filename'] ?? null;
        if (!is_string($filename) || !preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $filename)) {
            error_log('BAMStay approved registration document has an invalid stored filename.');
            continue;
        }

        $path = rtrim($privateDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($path) || unlink($path)) {
            $deletedIds[] = (int) $document['id'];
        } else {
            error_log('BAMStay could not delete an approved registration document after Digital ID generation.');
        }
    }

    if ($deletedIds !== []) {
        $placeholders = implode(',', array_fill(0, count($deletedIds), '?'));
        $delete = $pdo->prepare(
            "DELETE FROM registration_verification_files
             WHERE image_type = 'document' AND id IN ({$placeholders})"
        );
        $delete->execute($deletedIds);
    }
}

function bamstay_create_tenant_qr_login_credential(PDO $pdo, int $tenantId): void
{
    $token = bin2hex(random_bytes(32));
    $insert = $pdo->prepare(
        'INSERT INTO tenant_qr_login_credentials (token_hash, tenant_id, token_encrypted, created_at, updated_at)
         VALUES (:token_hash, :tenant_id, :token_encrypted, UTC_TIMESTAMP(), UTC_TIMESTAMP())'
    );
    $insert->execute([
        ':token_hash' => hash('sha256', $token),
        ':tenant_id' => $tenantId,
        ':token_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString($token),
    ]);
}

function bamstay_delete_tenant_digital_id_card(int $tenantId): void
{
    if ($tenantId < 1) {
        throw new InvalidArgumentException('Cannot delete a Digital ID for an invalid tenant.');
    }

    $cardPath = dirname(__DIR__) . '/private/digital-ids/tenant-' . $tenantId . '.svg';
    if (is_file($cardPath) && !unlink($cardPath)) {
        error_log('BAMStay could not remove a revoked tenant Digital ID file.');
    }
}

function occupancy(array $room): array
{
    $occupied = count(array_filter($room['bedspaces'], static fn (array $bed): bool => $bed['status'] === 'occupied'));
    $available = count(array_filter($room['bedspaces'], static fn (array $bed): bool => $bed['status'] === 'available'));

    return [
        'total' => count($room['bedspaces']),
        'occupied' => $occupied,
        'available' => $available,
    ];
}

function rate_label(?int $rate): string
{
    return $rate === null ? 'Rate on inquiry' : '₱' . number_format($rate);
}

function image_url(string $filename): string
{
    return 'assets/images/' . rawurlencode($filename);
}

function catalog_uploaded_image_url(string $id): ?string
{
    if (!preg_match('/^room-[a-z0-9-]+$/D', $id)) {
        return null;
    }
    foreach (['jpg', 'png', 'webp'] as $extension) {
        $filename = $id . '.' . $extension;
        $path = dirname(__DIR__) . '/assets/images/room-uploads/' . $filename;
        if (is_file($path)) {
            return 'assets/images/room-uploads/' . rawurlencode($filename) . '?v=' . filemtime($path);
        }
    }
    return null;
}

function room_image_url(array $room): string
{
    return catalog_uploaded_image_url((string) ($room['id'] ?? ''))
        ?? image_url((string) $room['image']);
}

function bed_image(array $room, array $bed): string
{
    $uploadedImage = catalog_uploaded_image_url((string) ($bed['id'] ?? ''));
    if ($uploadedImage !== null) {
        return $uploadedImage;
    }
    return isset($bed['image']) ? image_url($bed['image']) : room_image_url($room);
}

function section_heading(string $title, ?string $accent = null, ?string $sub = null, bool $center = true): void
{
    ?>
    <div class="<?= $center ? 'mx-auto max-w-2xl text-center' : '' ?>">
        <h2 class="text-4xl text-foreground md:text-5xl"><?= e($title) ?><?= $accent !== null ? ' <em class="text-primary">' . e($accent) . '</em>' : '' ?></h2>
        <?php if ($sub !== null): ?><p class="mt-3 text-muted-foreground"><?= e($sub) ?></p><?php endif; ?>
    </div>
    <?php
}

function bamstay_notify_inquiry_received(array $request): bool
{
    $config = require dirname(__DIR__) . '/config.php';
    $notification = is_array($config) ? ($config['notifications'] ?? null) : null;
    $recipient = is_array($notification) ? ($notification['to'] ?? '') : '';
    $sender = bamstay_notification_sender(is_array($notification) ? $notification : null);

    if (
        !is_string($recipient)
        || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
        || !is_string($sender)
        || filter_var($sender, FILTER_VALIDATE_EMAIL) === false
    ) {
        error_log('BAMStay inquiry notification has invalid recipient or sender.');
        return false;
    }

    $requestId = (int) ($request['id'] ?? 0);
    $fullName = trim((string) ($request['full_name'] ?? ''));
    $email = trim((string) ($request['email'] ?? ''));
    $phone = trim((string) ($request['phone'] ?? ''));
    $message = is_string($request['message']) ? trim($request['message']) : '';

    $bodyLines = [
        'A new BAMStay inquiry has been submitted.',
        '',
        'Request number: ' . $requestId,
        'Name: ' . $fullName,
        'Email: ' . $email,
        'Mobile: ' . $phone,
    ];
    if (is_string($message) && trim($message) !== '') {
        $bodyLines[] = '';
        $bodyLines[] = 'Message:';
        $bodyLines[] = trim($message);
    }

    return bamstay_deliver_email(
        $recipient,
        $sender,
        'New BAMStay inquiry #' . $requestId,
        implode("\r\n", $bodyLines),
        is_string($email) ? $email : null
    );
}

function bamstay_notify_registration_request_received(array $request): bool
{
    $config = require dirname(__DIR__) . '/config.php';
    $notification = is_array($config) ? ($config['notifications'] ?? null) : null;
    $recipient = is_array($notification) ? ($notification['to'] ?? '') : '';
    $sender = bamstay_notification_sender(is_array($notification) ? $notification : null);

    if (
        !is_string($recipient)
        || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
        || !is_string($sender)
        || filter_var($sender, FILTER_VALIDATE_EMAIL) === false
    ) {
        error_log('BAMStay registration request notification has invalid recipient or sender.');
        return false;
    }

    $requestId = (int) ($request['id'] ?? 0);
    $fullName = trim((string) ($request['full_name'] ?? ''));
    $email = trim((string) ($request['email'] ?? ''));
    $phone = trim((string) ($request['phone'] ?? ''));

    $bodyLines = [
        'A new BAMStay registration request has been submitted.',
        '',
        'Request number: ' . $requestId,
        'Name: ' . $fullName,
        'Email: ' . $email,
        'Mobile: ' . $phone,
    ];

    return bamstay_deliver_email(
        $recipient,
        $sender,
        'New BAMStay registration request #' . $requestId,
        implode("\r\n", $bodyLines),
        is_string($email) ? $email : null
    );
}

/** Build the dashboard preview URL an administrator can use to view a tenant's Digital ID card photo. */
function bamstay_admin_digital_id_photo_url(mixed $digitalIdPhotoPath, int $tenantId): ?string
{
    if ($tenantId < 1 || !is_string($digitalIdPhotoPath)
        || !preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $digitalIdPhotoPath)) {
        return null;
    }

    return 'api/digital_id_photo.php?photo=1&tenant=' . $tenantId . '&v=' . substr(md5($digitalIdPhotoPath), 0, 12);
}

/** Build the dashboard avatar URL an administrator can use to view a tenant's profile photo. */
function bamstay_admin_profile_photo_url(mixed $profilePhotoPath, int $tenantId): ?string
{
    if ($tenantId < 1 || !is_string($profilePhotoPath)
        || !preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $profilePhotoPath)) {
        return null;
    }

    return 'api/profile_photo.php?photo=1&tenant=' . $tenantId . '&v=' . substr(md5($profilePhotoPath), 0, 12);
}

function icon(string $name, string $class = 'h-5 w-5'): void
{
    $paths = [
        'home' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-6v-7H10v7H4a1 1 0 0 1-1-1z"/>',
        'arrow-right' => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'chevron-left' => '<path d="m15 18-6-6 6-6"/>',
        'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
        'close' => '<path d="m18 6-12 12"/><path d="m6 6 12 12"/>',
        'menu' => '<path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/>',
        'message' => '<path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8z"/>',
        'shield' => '<path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/><path d="m9 12 2 2 4-4"/>',
        'wifi' => '<path d="M5 12.55a11 11 0 0 1 14.08 0"/><path d="M1.42 9a16 16 0 0 1 21.16 0"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><path d="M12 20h.01"/>',
        'droplets' => '<path d="M7 16.3A4 4 0 0 1 3.7 10L10 3l2.3 2.6"/><path d="M16 16.3A4 4 0 0 1 12.7 10L19 3l2.3 2.6A4 4 0 0 1 18 16.3"/><path d="M12 21h.01"/>',
        'zap' => '<path d="m13 2-3 8h7l-6 12 2-9H6l7-11z"/>',
        'shirt' => '<path d="m16 4 4 2 2 5-4 2-2-3v12H8V10l-2 3-4-2 2-5 4-2a4 4 0 0 0 8 0z"/>',
        'utensils' => '<path d="M3 2v7a4 4 0 0 0 4 4h1"/><path d="M7 2v20"/><path d="M21 15V2a5 5 0 0 0-5 5v8h5z"/><path d="M18.5 15v7"/>',
        'cctv' => '<path d="M13 7 5 3 2 8l8 4"/><path d="m8 12 8-4 5 3-8 4"/><path d="M13 15v6"/><path d="M9 21h8"/><circle cx="18" cy="6" r="2"/>',
        'pin' => '<path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
        'navigation' => '<path d="m3 11 18-8-8 18-2-8-8-2z"/>',
        'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.2 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72l.45 3.1a2 2 0 0 1-.57 1.7L7.1 10.4a16 16 0 0 0 6 6l1.88-1.88a2 2 0 0 1 1.7-.57l3.1.45a2 2 0 0 1 1.72 2z"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
    ];
    ?>
    <svg class="<?= e($class) ?>" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $paths[$name] ?? $paths['home'] ?></svg>
    <?php
}
