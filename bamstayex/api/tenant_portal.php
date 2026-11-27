<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/payment_service.php';
require_once dirname(__DIR__) . '/data/site.php';

// Digital ID rendering uses Laravel's Crypt facade and route() helper. Bootstrap
// the app when this endpoint is called outside the Laravel front controller.
$autoloadPath = dirname(__DIR__) . '/vendor/autoload.php';
$bootstrapPath = dirname(__DIR__) . '/bootstrap/app.php';
if (is_file($autoloadPath) && is_file($bootstrapPath) && !class_exists(\Illuminate\Support\Facades\Crypt::class)) {
    require_once $autoloadPath;
    $app = require_once $bootstrapPath;
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
}

bamstay_start_session();
$user = bamstay_require_portal_user(true);
if ($user['role'] !== 'tenant' || $user['tenant_id'] === null) {
    bamstay_json(['error' => 'This information is available to tenant accounts only.'], 403);
}

try {
    $pdo = bamstay_database();
    if (($_GET['digital_id_photo'] ?? '') === '1') {
        $photoQuery = $pdo->prepare(
            "SELECT f.filename
             FROM registration_requests r
             JOIN registration_verification_files f ON f.registration_request_id = r.id
             JOIN tenants t ON t.id = r.tenant_id AND t.status = 'active'
             WHERE r.tenant_id = :tenant_id AND r.status = 'converted' AND f.image_type = 'selfie'
             LIMIT 1"
        );
        $photoQuery->execute([':tenant_id' => $user['tenant_id']]);
        $filename = $photoQuery->fetchColumn();
        if (!is_string($filename) || !preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $filename)) {
            bamstay_json(['error' => 'No verified profile photo is available.'], 404);
        }

        $photoPath = dirname(__DIR__) . '/private/registration-verifications/' . $filename;
        if (!is_file($photoPath) || !is_readable($photoPath)) {
            error_log('BAMStay approved tenant selfie is missing from private storage.');
            bamstay_json(['error' => 'The verified profile photo is temporarily unavailable.'], 404);
        }
        $image = getimagesize($photoPath);
        $mimeTypes = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        if ($image === false || ($mimeTypes[$extension] ?? null) !== ($image['mime'] ?? null)) {
            error_log('BAMStay approved tenant selfie failed image validation.');
            bamstay_json(['error' => 'The verified profile photo could not be displayed.'], 500);
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        header('Content-Type: ' . $image['mime']);
        header('Content-Disposition: inline; filename="bamstay-tenant-photo.' . $extension . '"');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        readfile($photoPath);
        exit;
    }

    if (($_GET['qr_code'] ?? '') === '1') {
        try {
            $credentialQuery = $pdo->prepare(
                'SELECT token_encrypted FROM tenant_qr_login_credentials WHERE tenant_id = :tenant_id LIMIT 1'
            );
            $credentialQuery->execute([':tenant_id' => $user['tenant_id']]);
            $encryptedToken = $credentialQuery->fetchColumn();
            $token = null;
            if (is_string($encryptedToken)) {
                try {
                    $decrypted = \Illuminate\Support\Facades\Crypt::decryptString($encryptedToken);
                    if (is_string($decrypted) && preg_match('/^[a-f0-9]{64}$/D', $decrypted)) {
                        $token = $decrypted;
                    }
                } catch (\Illuminate\Contracts\Encryption\DecryptException) {
                    $token = null;
                }
            }
            if ($token === null) {
                $newToken = bin2hex(random_bytes(32));
                $now = gmdate('Y-m-d H:i:s');
                $stmt = $pdo->prepare(
                    'INSERT INTO tenant_qr_login_credentials (token_hash, tenant_id, token_encrypted, created_at, updated_at)
                     VALUES (:hash, :tenant_id, :encrypted, :created, :updated)
                     ON DUPLICATE KEY UPDATE token_hash = VALUES(token_hash), token_encrypted = VALUES(token_encrypted), updated_at = VALUES(updated_at)'
                );
                $stmt->execute([
                    ':hash' => hash('sha256', $newToken),
                    ':tenant_id' => $user['tenant_id'],
                    ':encrypted' => \Illuminate\Support\Facades\Crypt::encryptString($newToken),
                    ':created' => $now,
                    ':updated' => $now,
                ]);
                $token = $newToken;
            }
            $loginUrl = route('login') . '#qr_login=' . $token;
            $qrCode = \Endroid\QrCode\QrCode::create($loginUrl)->setSize(360)->setMargin(6);
            $svg = (new \Endroid\QrCode\Writer\SvgWriter())->write($qrCode)->getString();
            header('Content-Type: image/svg+xml; charset=UTF-8');
            header('Content-Disposition: ' . (($_GET['download'] ?? '') === '1' ? 'attachment' : 'inline') . '; filename="bamstay-tenant-qr.svg"');
            header('Cache-Control: private, no-store, max-age=0');
            header('X-Content-Type-Options: nosniff');
            header('Content-Security-Policy: default-src \'none\'; style-src \'unsafe-inline\'');
            echo $svg;
            exit;
        } catch (Throwable $exception) {
            error_log('BAMStay tenant sign-in QR generation failed: ' . $exception->getMessage());
            bamstay_json(['error' => 'Your sign-in QR could not be loaded.'], 500);
        }
    }

    if (($_GET['digital_id_card'] ?? '') === '1') {
        try {
            try {
                $pdo->query('SELECT digital_id_photo_path FROM tenants LIMIT 0');
                $digitalIdPhotoSelect = ', t.digital_id_photo_path';
            } catch (PDOException $exception) {
                // Migration 20261119 may not be applied yet; fall back to the selfie flow.
                error_log('BAMStay tenant Digital ID column missing; apply migrations/20261119_add_tenant_digital_id_photo.sql: ' . $exception->getMessage());
                $digitalIdPhotoSelect = '';
            }
            $cardQuery = $pdo->prepare(
                "SELECT t.id, t.full_name, t.user_number, r.name AS room_name, b.label AS bed_label{$digitalIdPhotoSelect}
                 FROM tenants t
                 JOIN property_rooms r ON r.id = t.room_id
                 JOIN property_bedspaces b ON b.id = t.bedspace_id AND b.room_id = t.room_id
                 WHERE t.id = :tenant_id AND t.status = 'active'
                 LIMIT 1"
            );
            $cardQuery->execute([':tenant_id' => $user['tenant_id']]);
            $card = $cardQuery->fetch();
            if ($card === false) {
                bamstay_json(['error' => 'The tenant Digital ID is unavailable.'], 404);
            }

            // A card photo uploaded by the tenant or an administrator wins over the registration selfie.
            $photoDataUri = null;
            $hasVerifiedPhoto = false;
            $photoSourceDescription = 'verified selfie';
            $customPhotoPath = $card['digital_id_photo_path'] ?? null;
            if (is_string($customPhotoPath) && preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $customPhotoPath)) {
                $customFullPath = dirname(__DIR__) . '/private/digital-id-photos/' . $customPhotoPath;
                $customImage = is_file($customFullPath) && is_readable($customFullPath) ? getimagesize($customFullPath) : false;
                $customTypes = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
                $customExtension = pathinfo($customPhotoPath, PATHINFO_EXTENSION);
                if ($customImage !== false && ($customTypes[$customExtension] ?? null) === ($customImage['mime'] ?? null)) {
                    $customContents = file_get_contents($customFullPath);
                    if (is_string($customContents)) {
                        $photoDataUri = 'data:' . $customImage['mime'] . ';base64,' . base64_encode($customContents);
                        $hasVerifiedPhoto = true;
                        $photoSourceDescription = 'card photo';
                    }
                }
                if (!$hasVerifiedPhoto) {
                    error_log('BAMStay tenant Digital ID could not read the card photo for tenant #' . (int) $user['tenant_id'] . '.');
                }
            }

            if (!$hasVerifiedPhoto) {
            $selfieQuery = $pdo->prepare(
                "SELECT f.filename
                 FROM registration_requests r
                 JOIN registration_verification_files f ON f.registration_request_id = r.id
                 WHERE r.tenant_id = :tenant_id AND r.status = 'converted' AND f.image_type = 'selfie'
                 LIMIT 1"
            );
            $selfieQuery->execute([':tenant_id' => $user['tenant_id']]);
            $selfieFilename = $selfieQuery->fetchColumn();

            // Tenants created directly by the administrator have no approved
            // registration selfie. The sign-in QR is still the credential, so the
            // card is rendered with an initials monogram instead of failing.
            if (is_string($selfieFilename) && preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $selfieFilename)) {
                $selfiePath = dirname(__DIR__) . '/private/registration-verifications/' . $selfieFilename;
                $selfieImage = is_file($selfiePath) && is_readable($selfiePath) ? getimagesize($selfiePath) : false;
                $selfieTypes = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
                $selfieExtension = pathinfo($selfieFilename, PATHINFO_EXTENSION);
                if ($selfieImage !== false && ($selfieTypes[$selfieExtension] ?? null) === ($selfieImage['mime'] ?? null)) {
                    $selfieContents = file_get_contents($selfiePath);
                    if (is_string($selfieContents)) {
                        $photoDataUri = 'data:' . $selfieImage['mime'] . ';base64,' . base64_encode($selfieContents);
                        $hasVerifiedPhoto = true;
                    }
                }
                if (!$hasVerifiedPhoto) {
                    error_log('BAMStay tenant Digital ID could not read the verified selfie for tenant #' . (int) $user['tenant_id'] . '.');
                }
            }
            }

            $credentialQuery = $pdo->prepare(
                'SELECT token_encrypted FROM tenant_qr_login_credentials WHERE tenant_id = :tenant_id LIMIT 1'
            );
            $credentialQuery->execute([':tenant_id' => $user['tenant_id']]);
            $encryptedToken = $credentialQuery->fetchColumn();

            // Tenants created directly by an administrator may never have had a
            // QR credential issued. Issue one on first Digital ID open so every
            // account gets a working sign-in QR, not just registration converts.
            $token = null;
            if (is_string($encryptedToken)) {
                try {
                    $decrypted = \Illuminate\Support\Facades\Crypt::decryptString($encryptedToken);
                    if (is_string($decrypted) && preg_match('/^[a-f0-9]{64}$/D', $decrypted)) {
                        $token = $decrypted;
                    }
                } catch (\Illuminate\Contracts\Encryption\DecryptException) {
                    $token = null;
                }
            }
            if ($token === null) {
                $newToken = bin2hex(random_bytes(32));
                $now = gmdate('Y-m-d H:i:s');
                $stmt = $pdo->prepare(
                    'INSERT INTO tenant_qr_login_credentials (token_hash, tenant_id, token_encrypted, created_at, updated_at)
                     VALUES (:hash, :tenant_id, :encrypted, :created, :updated)
                     ON DUPLICATE KEY UPDATE token_hash = VALUES(token_hash), token_encrypted = VALUES(token_encrypted), updated_at = VALUES(updated_at)'
                );
                $stmt->execute([
                    ':hash' => hash('sha256', $newToken),
                    ':tenant_id' => $user['tenant_id'],
                    ':encrypted' => \Illuminate\Support\Facades\Crypt::encryptString($newToken),
                    ':created' => $now,
                    ':updated' => $now,
                ]);
                $token = $newToken;
            }

            $loginUrl = route('login') . '#qr_login=' . $token;
            $qrCode = \Endroid\QrCode\QrCode::create($loginUrl)
                ->setSize(220)
                ->setMargin(4);
            $qrSvg = (new \Endroid\QrCode\Writer\SvgWriter())->write($qrCode)->getString();
            $escapeXml = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
            $name = $escapeXml((string) $card['full_name']);
            $userNumber = $escapeXml((string) $card['user_number']);
            $room = $escapeXml((string) $card['room_name'] . ' · ' . (string) $card['bed_label']);
            $qrDataUri = 'data:image/svg+xml;base64,' . base64_encode($qrSvg);

            if ($hasVerifiedPhoto) {
                $photoMarkup = '<image x="31" y="169" width="202" height="252" preserveAspectRatio="xMidYMid slice" href="' . $photoDataUri . '" xlink:href="' . $photoDataUri . '"/>';
                $photoDescription = $photoSourceDescription;
            } else {
                $nameParts = preg_split('/\s+/u', trim((string) $card['full_name'])) ?: [];
                $initials = '';
                foreach ([$nameParts[0] ?? '', $nameParts[count($nameParts) - 1] ?? ''] as $part) {
                    if ($part !== '') {
                        $initials .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
                    }
                }
                if ($initials === '') {
                    $initials = 'B';
                }
                $photoMarkup = '<rect x="31" y="169" width="202" height="252" rx="9" fill="#efe0cf"/>'
                    . '<text x="132" y="304" text-anchor="middle" fill="#7a3348" font-family="Georgia,serif" font-size="78" font-weight="bold">' . $escapeXml($initials) . '</text>'
                    . '<text x="132" y="338" text-anchor="middle" fill="#8a4a5c" font-family="Arial,sans-serif" font-size="11" font-weight="bold" letter-spacing="2">NO VERIFIED PHOTO</text>';
                $photoDescription = 'initials monogram because no verified photo is on file';
            }
            $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="85.6mm" height="54mm" viewBox="0 0 856 540" role="img" aria-labelledby="title description">
<title id="title">BAMStay Tenant ID</title><desc id="description">BAMStay resident card with {$photoDescription} and sign-in QR.</desc>
<defs><linearGradient id="card" x1="0" x2="1" y1="0" y2="1"><stop stop-color="#762a42"/><stop offset="1" stop-color="#3e1528"/></linearGradient><radialGradient id="glow"><stop stop-color="#dfb578" stop-opacity=".25"/><stop offset="1" stop-color="#dfb578" stop-opacity="0"/></radialGradient></defs>
<rect x="1" y="1" width="854" height="538" rx="24" fill="url(#card)" stroke="#d7b987" stroke-width="2"/><circle cx="740" cy="65" r="200" fill="url(#glow)"/>
<path d="M24 96H832" stroke="#eed7bb" stroke-opacity=".28"/>
<rect x="28" y="24" width="48" height="48" rx="12" fill="none" stroke="#d5b17d" stroke-width="2"/><text x="52" y="60" text-anchor="middle" fill="#f0d7b5" font-family="Georgia,serif" font-size="36" font-weight="bold">B</text>
<text x="91" y="50" fill="#fffaf3" font-family="Georgia,serif" font-size="25" font-weight="bold" letter-spacing="2">BAMSTAY</text><text x="92" y="72" fill="#e7c89f" font-family="Arial,sans-serif" font-size="10" letter-spacing="2">RESIDENT CREDENTIAL</text>
<rect x="704" y="35" width="126" height="28" rx="14" fill="none" stroke="#e7c89f" stroke-opacity=".7"/><text x="767" y="54" text-anchor="middle" fill="#e7c89f" font-family="Arial,sans-serif" font-size="10" font-weight="bold" letter-spacing="1">ACTIVE TENANT</text>
<rect x="28" y="166" width="208" height="258" rx="12" fill="#e8d2bb" stroke="#d7b987" stroke-width="3"/>{$photoMarkup}
<text x="258" y="214" fill="#e7c89f" font-family="Arial,sans-serif" font-size="12" font-weight="bold" letter-spacing="2">TENANT NAME</text><text x="258" y="254" textLength="310" lengthAdjust="spacingAndGlyphs" fill="#fffaf3" font-family="Georgia,serif" font-size="36" font-weight="bold">{$name}</text>
<text x="258" y="306" fill="#e7c89f" font-family="Arial,sans-serif" font-size="12" font-weight="bold" letter-spacing="1">USER NUMBER</text><text x="258" y="330" fill="#fffaf3" font-family="Arial,sans-serif" font-size="18" font-weight="bold">{$userNumber}</text>
<text x="258" y="366" fill="#e7c89f" font-family="Arial,sans-serif" font-size="12" font-weight="bold" letter-spacing="1">ASSIGNED ROOM · BEDSPACE</text><text x="258" y="394" fill="#fffaf3" font-family="Arial,sans-serif" font-size="18" font-weight="bold">{$room}</text>
<rect x="596" y="174" width="244" height="244" rx="7" fill="#fff" stroke="#e7c89f" stroke-width="4"/><image x="604" y="182" width="228" height="228" href="{$qrDataUri}" xlink:href="{$qrDataUri}"/>
</svg>
SVG;

            $privateDirectory = dirname(__DIR__) . '/private/digital-ids';
            if (!is_dir($privateDirectory) && !mkdir($privateDirectory, 0700, true) && !is_dir($privateDirectory)) {
                throw new RuntimeException('The private Digital ID directory could not be created.');
            }
            $cardPath = $privateDirectory . '/tenant-' . (int) $card['id'] . '.svg';
            $bytesWritten = file_put_contents($cardPath, $svg, LOCK_EX);
            if ($bytesWritten !== strlen($svg)) {
                throw new RuntimeException('The private Digital ID file could not be saved.');
            }
            bamstay_delete_registration_documents_after_digital_id(
                $pdo,
                (int) $user['tenant_id'],
                dirname(__DIR__) . '/private/registration-verifications'
            );
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            header('Content-Type: image/svg+xml; charset=UTF-8');
            header('Content-Disposition: ' . (($_GET['download'] ?? '') === '1' ? 'attachment' : 'inline') . '; filename="bamstay-tenant-id.svg"');
            header('Cache-Control: private, no-store, max-age=0');
            header('Content-Security-Policy: default-src \'none\'; img-src data:; style-src \'unsafe-inline\'');
            header('X-Content-Type-Options: nosniff');
            header('X-Bamstay-Card-Photo: ' . ($hasVerifiedPhoto ? '1' : '0'));
            header('X-Bamstay-Verified-Photo: ' . ($hasVerifiedPhoto ? '1' : '0'));
            echo $svg;
            exit;
        } catch (Throwable $exception) {
            error_log('BAMStay tenant Digital ID generation failed: ' . $exception->getMessage());
            bamstay_json(['error' => 'The Digital ID could not be saved. Please try again.'], 500);
        }
    }

    $tenantQuery = $pdo->prepare(
        "SELECT id, full_name, username, user_number, email, phone, emergency_contact, room_id, bedspace_id, move_in_date, monthly_rent, profile_photo_path
         FROM tenants WHERE id = :id AND status = 'active'"
    );
    $tenantQuery->execute([':id' => $user['tenant_id']]);
    $tenant = $tenantQuery->fetch();
    if ($tenant === false) {
        bamstay_json(['error' => 'The tenant account is inactive or no longer exists.'], 404);
    }

    $room = null;
    foreach ($rooms as $candidate) {
        if ($candidate['id'] === $tenant['room_id']) {
            $room = $candidate;
            break;
        }
    }
    $roomImage = $room['image'] ?? 'room1.jpg';
    $seedBeds = $room['bedspaces'] ?? [];
    $roomQuery = $pdo->prepare(
        'SELECT id, name, description, features FROM property_rooms WHERE id = :id'
    );
    $roomQuery->execute([':id' => $tenant['room_id']]);
    $roomRecord = $roomQuery->fetch();
    if ($roomRecord === false) {
        bamstay_json(['error' => 'The assigned room is not present in the room catalogue. Contact the property administrator.'], 409);
    }
    $room = array_merge($roomRecord, ['image' => $roomImage]);
    $features = json_decode((string) $roomRecord['features'], true);
    $room['features'] = is_array($features) ? array_values(array_filter($features, 'is_string')) : [];
    $beds = [];
    $bedspacesQuery = $pdo->prepare(
        "SELECT b.id, b.label, b.status, active.id AS tenant_id, active.full_name AS tenant_name
         FROM property_bedspaces b
         LEFT JOIN tenants active
           ON active.room_id = b.room_id AND active.bedspace_id = b.id AND active.status = 'active'
         WHERE b.room_id = :room_id ORDER BY b.label"
    );
    $bedspacesQuery->execute([':room_id' => $tenant['room_id']]);
    foreach ($bedspacesQuery->fetchAll() as $bed) {
        $isYou = $bed['tenant_id'] !== null && (int) $bed['tenant_id'] === $user['tenant_id'];
        $status = $bed['tenant_id'] !== null
            ? 'Occupied'
            : ($bed['status'] === 'maintenance' ? 'Maintenance' : 'Available');
        $seedBed = null;
        foreach ($seedBeds as $candidateBed) {
            if ($candidateBed['id'] === $bed['id']) {
                $seedBed = $candidateBed;
                break;
            }
        }
        $beds[] = [
            'id' => $bed['id'],
            'label' => $bed['label'],
            'status' => $status,
            'tenantName' => $bed['tenant_name'],
            'isYou' => $isYou,
            'image' => bed_image($room, array_merge($seedBed ?? [], ['id' => (string) $bed['id']])),
        ];
    }

    try {
        $pdo->beginTransaction();
        bamstay_ensure_obligations($pdo, (int) $tenant['id']);
        bamstay_apply_available_credits($pdo, (int) $tenant['id']);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay tenant billing summary failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'Your current rent balance could not be loaded.'], 500);
    }
    $currentBilling = bamstay_tenant_current_billing(
        $pdo,
        $tenant,
        (new DateTimeImmutable('today'))->format('Y-m-d')
    );

    $latestPaymentQuery = $pdo->prepare(
        "SELECT p.id, p.receipt_number, p.amount_received, p.payment_method, p.payment_date,
                p.status AS payment_status, o.billing_month
         FROM payments p
         JOIN rental_obligations o ON o.id = p.obligation_id
         WHERE o.tenant_id = :tenant_id AND p.status = 'confirmed'
         ORDER BY p.payment_date DESC, p.created_at DESC LIMIT 1"
    );
    $latestPaymentQuery->execute([':tenant_id' => (int) $tenant['id']]);
    $latestPaymentRow = $latestPaymentQuery->fetch();
    $latestPayment = $latestPaymentRow === false ? null : [
        'id' => (int) $latestPaymentRow['id'],
        'receiptNumber' => (string) $latestPaymentRow['receipt_number'],
        'billingMonth' => (string) $latestPaymentRow['billing_month'],
        'paymentDate' => (string) $latestPaymentRow['payment_date'],
        'paymentMethod' => (string) $latestPaymentRow['payment_method'],
        'paymentStatus' => (string) $latestPaymentRow['payment_status'],
        'confirmedAmount' => bamstay_money(bamstay_parse_amount((string) $latestPaymentRow['amount_received']) ?? 0),
    ];

    bamstay_json([
        'tenant' => [
            'id' => (int) $tenant['id'],
            'fullName' => $tenant['full_name'],
            'username' => $tenant['username'],
            'userNumber' => $tenant['user_number'],
            'email' => $tenant['email'],
            'phone' => $tenant['phone'],
            'emergencyContact' => $tenant['emergency_contact'],
            'roomId' => $tenant['room_id'],
            'roomName' => $roomRecord['name'],
            'bedspaceId' => $tenant['bedspace_id'],
            'bedspaceLabel' => array_values(array_filter($beds, static fn (array $bed): bool => $bed['id'] === $tenant['bedspace_id']))[0]['label'] ?? $tenant['bedspace_id'],
            'moveInDate' => $tenant['move_in_date'],
            'monthlyRent' => $tenant['monthly_rent'],
        ],
        'room' => [
            'name' => $roomRecord['name'],
            'image' => room_image_url($room),
            'description' => $room['description'],
            'features' => $room['features'],
            'beds' => $beds,
        ],
        'currentBilling' => $currentBilling,
        'latestPayment' => $latestPayment,
        'profilePhotoUrl' => is_string($tenant['profile_photo_path'] ?? null) && $tenant['profile_photo_path'] !== ''
            ? 'api/profile_photo.php?photo=1'
            : null,
    ]);
} catch (PDOException $exception) {
    error_log('BAMStay tenant profile lookup failed: ' . $exception->getMessage());
    bamstay_json(['error' => 'Your resident information could not be loaded.'], 500);
}
