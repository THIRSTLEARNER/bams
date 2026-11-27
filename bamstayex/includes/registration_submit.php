<?php

declare(strict_types=1);

/* Registration + inquiry submission handler. Extracted from register.php;
   behavior unchanged. */

/**
 * Process the registration/inquiry form submission. Mutates $form in place.
 *
 * @return array{error: string, success: bool, rulesAgreed: bool, termsAgreed: bool, notificationSent: mixed, checkout: array<string, mixed>|null}
 */
function bamstay_registration_submit(array &$form, array $registrationRooms): array
{
    $maxPhotos = 10;
    $maxPhotoSize = 5 * 1024 * 1024;
    $maxTotalPhotoSize = 30 * 1024 * 1024;

    $error = '';
    $success = false;
    $notificationSent = null;
    $rulesAgreed = false;
    $termsAgreed = false;
    $checkout = null;

    $csrfToken = $_POST['csrf_token'] ?? '';
    $form['request_type'] = ($_POST['request_type'] ?? '') === 'inquiry' ? 'inquiry' : 'registration';
    $form['full_name'] = trim((string) ($_POST['full_name'] ?? ''));
    $form['email'] = strtolower(trim((string) ($_POST['email'] ?? '')));
    $form['phone'] = trim((string) ($_POST['phone'] ?? ''));
    $form['preferred_room'] = trim((string) ($_POST['preferred_room'] ?? ''));
    $form['preferred_bedspace'] = trim((string) ($_POST['preferred_bedspace'] ?? ''));
    $form['birth_date'] = trim((string) ($_POST['birth_date'] ?? ''));
    $form['gender'] = trim((string) ($_POST['gender'] ?? ''));
    $form['religion'] = trim((string) ($_POST['religion'] ?? ''));
    $form['permanent_address'] = trim((string) ($_POST['permanent_address'] ?? ''));
    $form['school'] = trim((string) ($_POST['school'] ?? ''));
    $form['course'] = trim((string) ($_POST['course'] ?? ''));
    $form['school_year'] = trim((string) ($_POST['school_year'] ?? ''));
    $form['facebook_account'] = trim((string) ($_POST['facebook_account'] ?? ''));
    $form['guardian_name'] = trim((string) ($_POST['guardian_name'] ?? ''));
    $form['guardian_birth_date'] = trim((string) ($_POST['guardian_birth_date'] ?? ''));
    $form['guardian_phone'] = trim((string) ($_POST['guardian_phone'] ?? ''));
    $form['guardian_occupation'] = trim((string) ($_POST['guardian_occupation'] ?? ''));
    $form['move_in_date'] = trim((string) ($_POST['move_in_date'] ?? ''));
    $form['gcash_account_name'] = trim((string) ($_POST['gcash_account_name'] ?? ''));
    $form['gcash_number'] = trim((string) ($_POST['gcash_number'] ?? ''));
    $form['message'] = $form['request_type'] === 'inquiry'
        ? trim((string) ($_POST['inquiry_message'] ?? $_POST['message'] ?? ''))
        : trim((string) ($_POST['message'] ?? $_POST['inquiry_message'] ?? ''));
    $rulesAgreed = isset($_POST['rules_agreed']);
    $termsAgreed = isset($_POST['terms_agreed']);
    $honeypot = trim((string) ($_POST['website'] ?? ''));

    if (!is_string($csrfToken) || !hash_equals(bamstay_csrf_token(), $csrfToken)) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif ($honeypot !== '') {
        $success = true;
    } elseif ($form['full_name'] === '' || strlen($form['full_name']) > 150) {
        $error = 'Enter your full name (up to 150 characters).';
    } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || strlen($form['email']) > 254) {
        $error = 'Enter a valid email address.';
    } elseif ($form['phone'] === '' || strlen($form['phone']) > 30) {
        $error = 'Enter a contact mobile number.';
    } elseif ($form['request_type'] === 'inquiry') {
        if ($form['message'] === '') {
            $error = 'Enter your question or message for the BAMStay team.';
        } elseif (strlen($form['message']) > 1000) {
            $error = 'Your message cannot exceed 1,000 characters.';
        } else {
            try {
                $pdo = bamstay_database();
                $insert = $pdo->prepare(
                    'INSERT INTO registration_requests (
                        request_type, full_name, email, phone, preferred_room, preferred_bedspace,
                        message, status, created_at, updated_at
                    ) VALUES (
                        :request_type, :full_name, :email, :phone, :preferred_room, :preferred_bedspace,
                        :message, :status, UTC_TIMESTAMP(), UTC_TIMESTAMP()
                    )'
                );
                $insert->execute([
                    ':request_type' => 'inquiry',
                    ':full_name' => $form['full_name'],
                    ':email' => $form['email'],
                    ':phone' => $form['phone'],
                    ':preferred_room' => $form['preferred_room'] !== '' ? $form['preferred_room'] : null,
                    ':preferred_bedspace' => $form['preferred_bedspace'] !== '' ? $form['preferred_bedspace'] : null,
                    ':message' => $form['message'],
                    ':status' => 'pending',
                ]);
                $success = true;
                $notificationSent = bamstay_notify_inquiry_received([
                    'id' => (int) $pdo->lastInsertId(),
                    'full_name' => $form['full_name'],
                    'email' => $form['email'],
                    'phone' => $form['phone'],
                    'message' => $form['message'],
                ]);
            } catch (PDOException $exception) {
                error_log('BAMStay inquiry submission failed: ' . $exception->getMessage());
                $error = 'Your message could not be sent right now. Please try again later.';
            }
        }
    } else {
        $preferredRoom = bamstay_find_room($registrationRooms, $form['preferred_room']);
        $preferredBed = bamstay_find_available_bed($registrationRooms, $form['preferred_bedspace']);
        $validUploads = [];

        $extensions = [
            'image/jpeg' => ['extension' => 'jpg', 'type' => IMAGETYPE_JPEG],
            'image/png' => ['extension' => 'png', 'type' => IMAGETYPE_PNG],
            'image/webp' => ['extension' => 'webp', 'type' => IMAGETYPE_WEBP],
        ];
        $fileInfo = class_exists(finfo::class) ? new finfo(FILEINFO_MIME_TYPE) : null;

        $validateImages = static function (mixed $upload, string $imageType, bool $multiple) use (
            $maxPhotoSize,
            $maxTotalPhotoSize,
            $maxPhotos,
            $extensions,
            $fileInfo
        ): array {
            if (!is_array($upload) || !isset($upload['error'], $upload['tmp_name'], $upload['size'])) {
                return ['files' => [], 'error' => 'Choose the required verification photos and try again.'];
            }
            if ($multiple && is_array($upload['error'])) {
                if (
                    !is_array($upload['tmp_name'])
                    || !is_array($upload['size'])
                    || count($upload['tmp_name']) !== count($upload['error'])
                    || count($upload['size']) !== count($upload['error'])
                ) {
                    return ['files' => [], 'error' => 'The selected photos could not be read. Choose them again and resubmit.'];
                }
                $uploads = array_map(
                    static fn ($error, $index) => [
                        'error' => $error,
                        'temporary_path' => array_values($upload['tmp_name'])[$index],
                        'size' => array_values($upload['size'])[$index],
                    ],
                    array_values($upload['error']),
                    array_keys(array_values($upload['error']))
                );
            } elseif (!$multiple && is_int($upload['error'])) {
                $uploads = [[
                    'error' => $upload['error'],
                    'temporary_path' => $upload['tmp_name'],
                    'size' => $upload['size'],
                ]];
            } else {
                return ['files' => [], 'error' => 'The selected photos could not be read. Choose them again and resubmit.'];
            }

            if (count($uploads) > ($multiple ? $maxPhotos : 1)) {
                return ['files' => [], 'error' => $multiple ? 'Upload between 1 and 10 document photos.' : 'Upload one clear selfie photo.'];
            }

            $valid = [];
            $totalSize = 0;
            foreach ($uploads as $file) {
                if ($file['error'] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                if ($file['error'] !== UPLOAD_ERR_OK) {
                    $message = in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                        ? 'Each photo must be no larger than 5 MB.'
                        : 'A photo could not be uploaded. Choose a JPG, PNG, or WebP image and try again.';
                    return ['files' => [], 'error' => $message];
                }
                $temporaryPath = $file['temporary_path'];
                $reportedSize = $file['size'];
                if (
                    !is_string($temporaryPath)
                    || !is_file($temporaryPath)
                    || !is_uploaded_file($temporaryPath)
                ) {
                    return ['files' => [], 'error' => 'A selected photo could not be read. Choose it again and resubmit.'];
                }

                $actualSize = filesize($temporaryPath);
                if ($actualSize === false || $actualSize < 1 || $actualSize > $maxPhotoSize || (int) $reportedSize !== $actualSize) {
                    return ['files' => [], 'error' => 'Each photo must be no larger than 5 MB. Choose the photos again and resubmit.'];
                }
                $totalSize += $actualSize;
                if ($totalSize > $maxTotalPhotoSize) {
                    return ['files' => [], 'error' => 'The combined document and selfie size must be no larger than 30 MB.'];
                }

                $imageInfo = @getimagesize($temporaryPath);
                $mimeType = $fileInfo !== null ? $fileInfo->file($temporaryPath) : ($imageInfo['mime'] ?? null);
                if (
                    !is_array($imageInfo)
                    || !is_string($mimeType)
                    || !isset($extensions[$mimeType])
                    || $imageInfo[2] !== $extensions[$mimeType]['type']
                    || $imageInfo[0] < 200
                    || $imageInfo[1] < 120
                    || $imageInfo[0] > 10000
                    || $imageInfo[1] > 10000
                    || $imageInfo[0] * $imageInfo[1] > 40000000
                ) {
                    return ['files' => [], 'error' => 'Each photo must be a clear JPG, PNG, or WebP image at least 200 × 120 pixels.'];
                }

                $valid[] = [
                    'source_path' => $temporaryPath,
                    'extension' => $extensions[$mimeType]['extension'],
                    'mime_type' => $mimeType,
                    'image_type' => $imageType,
                ];
            }

            if ($valid === []) {
                return ['files' => [], 'error' => $imageType === 'selfie'
                    ? 'Upload a clear selfie so the administrator can compare it with your ID.'
                    : 'Upload at least one clear photo of your valid ID or Barangay Clearance.'];
            }

            return ['files' => $valid, 'error' => ''];
        };

        $documents = $validateImages($_FILES['verification_images'] ?? null, 'document', true);
        $selfie = $validateImages($_FILES['selfie_image'] ?? null, 'selfie', false);
        if ($documents['error'] !== '') {
            $error = $documents['error'];
        } elseif ($selfie['error'] !== '') {
            $error = $selfie['error'];
        } else {
            $validUploads = array_merge($documents['files'], $selfie['files']);
        }

        if ($error === '') {
            if ($preferredRoom === null) {
                $error = 'Choose an available room of interest.';
            } elseif ($preferredBed === null || $preferredBed['room']['id'] !== $preferredRoom['id']) {
                $error = 'Choose an available bedspace in your selected room.';
            } elseif ($form['birth_date'] === '' || strtotime($form['birth_date']) === false) {
                $error = 'Enter a valid birthday.';
            } elseif ($form['gender'] === '') {
                $error = 'Select your gender.';
            } elseif ($form['permanent_address'] === '' || strlen($form['permanent_address']) > 500) {
                $error = 'Enter your permanent address (up to 500 characters).';
            } elseif ($form['guardian_name'] === '' || strlen($form['guardian_name']) > 150) {
                $error = 'Enter your guardian’s full name.';
            } elseif ($form['guardian_birth_date'] === '' || strtotime($form['guardian_birth_date']) === false) {
                $error = 'Enter a valid guardian birthday.';
            } elseif ($form['guardian_phone'] === '' || strlen($form['guardian_phone']) > 30) {
                $error = 'Enter your guardian’s mobile number.';
            } elseif ($form['guardian_occupation'] === '' || strlen($form['guardian_occupation']) > 150) {
                $error = 'Enter your guardian’s occupation.';
            } elseif ($form['move_in_date'] === '' || strtotime($form['move_in_date']) === false) {
                $error = 'Select your expected move-in date.';
            } elseif ($form['gcash_account_name'] === '' || strlen($form['gcash_account_name']) > 150) {
                $error = 'Enter your GCash account name for deposit refund protection.';
            } elseif ($form['gcash_number'] === '' || strlen($form['gcash_number']) > 13) {
                $error = 'Enter your 11-digit GCash mobile number.';
            } elseif (!$rulesAgreed) {
                $error = 'You must read and agree to the dormitory rules.';
            } elseif (!$termsAgreed) {
                $error = 'You must read and agree to the stay terms.';
            } else {
                $savedFiles = [];
                try {
                    $pdo = bamstay_database();
                    $pdo->beginTransaction();

                    $depositPaymentToken = bin2hex(random_bytes(32));
                    $depositPaymentTokenHash = hash('sha256', $depositPaymentToken);
                    $depositPaymentCode = bamstay_generate_deposit_payment_code($pdo);
                    $depositHoldExpiresAt = gmdate('Y-m-d H:i:s', time() + BAMSTAY_REGISTRATION_HOLD_HOURS * 3600);

                    $insert = $pdo->prepare(
                        'INSERT INTO registration_requests (
                            request_type, full_name, email, phone, preferred_room, preferred_bedspace,
                            birth_date, gender, religion, permanent_address, school, course, school_year,
                            facebook_account, guardian_name, guardian_birth_date, guardian_phone,
                            guardian_occupation, move_in_date, gcash_account_name, gcash_number,
                            message, rules_agreed, terms_agreed, deposit_payment_token_hash,
                            deposit_payment_code, deposit_hold_expires_at, status, created_at, updated_at
                        ) VALUES (
                            :request_type, :full_name, :email, :phone, :preferred_room, :preferred_bedspace,
                            :birth_date, :gender, :religion, :permanent_address, :school, :course, :school_year,
                            :facebook_account, :guardian_name, :guardian_birth_date, :guardian_phone,
                            :guardian_occupation, :move_in_date, :gcash_account_name, :gcash_number,
                            :message, 1, 1, :deposit_payment_token_hash, :deposit_payment_code,
                            :deposit_hold_expires_at, :status, UTC_TIMESTAMP(), UTC_TIMESTAMP()
                        )'
                    );
                    $insert->execute([
                        ':request_type' => 'registration',
                        ':full_name' => $form['full_name'],
                        ':email' => $form['email'],
                        ':phone' => $form['phone'],
                        ':preferred_room' => $preferredRoom['id'],
                        ':preferred_bedspace' => $preferredBed['bed']['id'],
                        ':birth_date' => $form['birth_date'],
                        ':gender' => $form['gender'],
                        ':religion' => $form['religion'] !== '' ? $form['religion'] : null,
                        ':permanent_address' => $form['permanent_address'],
                        ':school' => $form['school'] !== '' ? $form['school'] : null,
                        ':course' => $form['course'] !== '' ? $form['course'] : null,
                        ':school_year' => $form['school_year'] !== '' ? $form['school_year'] : null,
                        ':facebook_account' => $form['facebook_account'] !== '' ? $form['facebook_account'] : null,
                        ':guardian_name' => $form['guardian_name'],
                        ':guardian_birth_date' => $form['guardian_birth_date'],
                        ':guardian_phone' => $form['guardian_phone'],
                        ':guardian_occupation' => $form['guardian_occupation'],
                        ':move_in_date' => $form['move_in_date'],
                        ':gcash_account_name' => $form['gcash_account_name'],
                        ':gcash_number' => $form['gcash_number'],
                        ':message' => $form['message'] !== '' ? $form['message'] : '',
                        ':deposit_payment_token_hash' => $depositPaymentTokenHash,
                        ':deposit_payment_code' => $depositPaymentCode,
                        ':deposit_hold_expires_at' => $depositHoldExpiresAt,
                        ':status' => 'awaiting_deposit',
                    ]);

                    $requestId = (int) $pdo->lastInsertId();
                    $destinationDirectory = __DIR__ . '/../private/registration-verifications';
                    if (!is_dir($destinationDirectory) && !mkdir($destinationDirectory, 0750, true) && !is_dir($destinationDirectory)) {
                        throw new RuntimeException('Could not create the private verification-image directory.');
                    }

                    foreach ($validUploads as $file) {
                        $storedName = bamstay_string_random(32) . '.' . $file['extension'];
                        $destinationPath = $destinationDirectory . '/' . $storedName;
                        if (!move_uploaded_file($file['source_path'], $destinationPath)) {
                            throw new RuntimeException('Could not save a verification photo.');
                        }
                        $savedFiles[] = $destinationPath;
                        $insertImage = $pdo->prepare(
                            'INSERT INTO registration_verification_files (
                                registration_request_id, image_type, filename, file_path, mime_type, file_size, created_at
                            ) VALUES (
                                :registration_request_id, :image_type, :filename, :file_path, :mime_type, :file_size, UTC_TIMESTAMP()
                            )'
                        );
                        $insertImage->execute([
                            ':registration_request_id' => $requestId,
                            ':image_type' => $file['image_type'],
                            ':filename' => $storedName,
                            ':file_path' => $storedName,
                            ':mime_type' => $file['mime_type'],
                            ':file_size' => filesize($destinationPath),
                        ]);
                    }

                    $pdo->commit();
                    $success = true;

                    $checkout = [
                        'id' => $requestId,
                        'full_name' => $form['full_name'],
                        'status' => 'awaiting_deposit',
                        'deposit_payment_code' => $depositPaymentCode,
                        'deposit_hold_expires_at' => $depositHoldExpiresAt,
                        'preferred_room_name' => $preferredRoom['name'],
                        'preferred_bed_label' => $preferredBed['bed']['label'],
                        'payment_token' => $depositPaymentToken,
                    ];
                    // The QR code and the manual reference-number form are shown on this page; no payment-link email is sent.
                    $notificationSent = bamstay_notify_registration_request_received([
                        'id' => $requestId,
                        'full_name' => $form['full_name'],
                        'email' => $form['email'],
                        'phone' => $form['phone'],
                        'preferred_room' => $preferredRoom['name'],
                        'preferred_bedspace' => $preferredBed['bed']['label'],
                        'move_in_date' => $form['move_in_date'],
                    ]);
                } catch (Throwable $exception) {
                    if (isset($pdo) && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    foreach ($savedFiles as $path) {
                        if (is_file($path)) {
                            unlink($path);
                        }
                    }
                    error_log('BAMStay registration request failed: ' . $exception->getMessage());
                    $error = 'Your registration request could not be saved. Please try again later.';
                }
            }
        }
    }

    return [
        'error' => $error,
        'success' => $success,
        'rulesAgreed' => $rulesAgreed,
        'termsAgreed' => $termsAgreed,
        'notificationSent' => $notificationSent,
        'checkout' => $checkout,
    ];
}
