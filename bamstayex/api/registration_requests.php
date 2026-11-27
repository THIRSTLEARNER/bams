<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/notifications.php';
require_once dirname(__DIR__) . '/includes/registration_deposits.php';
bamstay_start_session();
$admin = bamstay_require_admin(true);
$pdo = bamstay_database();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_GET['image'])) {
        $requestId = filter_var($_GET['image'], FILTER_VALIDATE_INT);
        if ($requestId === false || $requestId < 1) {
            bamstay_json(['error' => 'Choose a valid registration request.'], 422);
        }

        $photoId = filter_var($_GET['photo'] ?? null, FILTER_VALIDATE_INT);
        if ($photoId === false || $photoId < 1) {
            bamstay_json(['error' => 'Choose a valid verification photo.'], 422);
        }
        $statement = $pdo->prepare(
            "SELECT f.filename, f.image_type FROM registration_verification_files f
             JOIN registration_requests r ON r.id = f.registration_request_id
             WHERE r.id = :request_id AND r.status = 'pending' AND f.id = :photo_id
             LIMIT 1"
        );
        $statement->execute([':request_id' => $requestId, ':photo_id' => $photoId]);
        $photo = $statement->fetch();
        $filename = is_array($photo) ? $photo['filename'] : null;
        if (
            !is_string($filename)
            || !preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $filename)
            || !in_array($photo['image_type'] ?? null, ['document', 'selfie'], true)
        ) {
            bamstay_json(['error' => 'This verification image is no longer available.'], 404);
        }

        $path = dirname(__DIR__) . '/private/registration-verifications/' . $filename;
        $image = fopen($path, 'rb');
        if ($image === false) {
            error_log('BAMStay could not open a stored registration verification image.');
            bamstay_json(['error' => 'The verification image could not be opened.'], 500);
        }

        $mimeTypes = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        header('Content-Type: ' . $mimeTypes[$extension]);
        header('Content-Disposition: inline; filename="registration-' . $photo['image_type'] . '.' . $extension . '"');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        fpassthru($image);
        fclose($image);
        exit;
    }

    $requestType = $_GET['type'] ?? null;
    if ($requestType !== null && (!is_string($requestType) || !in_array($requestType, ['inquiry', 'registration'], true))) {
        bamstay_json(['error' => 'Choose a valid request type.'], 422);
    }

    $query = 'SELECT rr.id, rr.tenant_id, rr.full_name, rr.email, rr.request_type, rr.phone,
                     rr.gcash_account_name, rr.gcash_number, rr.preferred_room, rr.preferred_bedspace,
                     rr.birth_date, rr.gender, rr.religion, rr.permanent_address, rr.school, rr.course, rr.school_year,
                     rr.facebook_account, rr.guardian_name, rr.guardian_birth_date, rr.guardian_phone,
                     rr.guardian_occupation, rr.move_in_date, rr.stay_type, rr.rules_agreed, rr.terms_agreed,
                     rr.message, rr.document_type, rr.status, rr.created_at,
                     rr.deposit_payment_code, rr.deposit_hold_expires_at, rr.deposit_payment_reference,
                     rr.deposit_payment_submitted_at, rr.deposit_verified_at, rr.deposit_receipt_number,
                     rr.deposit_email_status, rr.deposit_email_attempted_at, rr.deposit_email_sent_at,
                     deposit_admin.email AS deposit_verified_by_email, rr.refund_amount,
                     rr.refund_reference, rr.refund_receipt_number, rr.refund_at,
                     rr.decline_email_status, rr.decline_email_attempted_at, rr.decline_email_sent_at,
                     pr.name AS preferred_room_name, pb.label AS preferred_bed_label,
                     assigned_room.name AS assigned_room_name, assigned_bed.label AS assigned_bed_label,
                     t.move_in_date AS assigned_move_in_date, t.monthly_rent AS assigned_monthly_rent,
                     w.birth_date AS worksheet_birth_date, w.gender AS worksheet_gender,
                     w.religion AS worksheet_religion, w.permanent_address AS worksheet_permanent_address,
                     w.school AS worksheet_school, w.course AS worksheet_course,
                     w.school_year AS worksheet_school_year, w.facebook_account AS worksheet_facebook_account,
                     w.guardian_name AS worksheet_guardian_name, w.guardian_age AS worksheet_guardian_age,
                     w.guardian_birth_date AS worksheet_guardian_birth_date,
                     w.guardian_phone AS worksheet_guardian_phone,
                     w.guardian_occupation AS worksheet_guardian_occupation,
                     w.valid_id_submitted AS worksheet_valid_id_submitted,
                     w.barangay_clearance_submitted AS worksheet_barangay_clearance_submitted,
                     w.advance_deposit AS worksheet_advance_deposit,
                     w.payment_due_day AS worksheet_payment_due_day,
                     refund_admin.email AS refund_processed_by_email
              FROM registration_requests rr
              LEFT JOIN property_rooms pr ON pr.id = rr.preferred_room
              LEFT JOIN property_bedspaces pb ON pb.id = rr.preferred_bedspace AND pb.room_id = pr.id
              LEFT JOIN tenants t ON t.id = rr.tenant_id
              LEFT JOIN property_rooms assigned_room ON assigned_room.id = t.room_id
              LEFT JOIN property_bedspaces assigned_bed ON assigned_bed.id = t.bedspace_id AND assigned_bed.room_id = t.room_id
              LEFT JOIN tenant_worksheets w ON w.tenant_id = rr.tenant_id
              LEFT JOIN admin_users deposit_admin ON deposit_admin.id = rr.deposit_verified_by
              LEFT JOIN admin_users refund_admin ON refund_admin.id = rr.refund_processed_by';
    $query .= " WHERE (rr.request_type <> 'registration' OR rr.status NOT IN ('awaiting_deposit', 'expired'))";
    if ($requestType !== null) {
        $query .= ' AND rr.request_type = :request_type';
    }
    $query .= ' ORDER BY FIELD(rr.status, "pending", "converted", "declined", "closed"), rr.created_at DESC LIMIT 200';
    $statement = $pdo->prepare($query);
    if ($requestType !== null) {
        $statement->bindValue(':request_type', $requestType, PDO::PARAM_STR);
    }
    $statement->execute();
    $requests = $statement->fetchAll();
    $requestIds = array_column($requests, 'id');
    $photosByRequest = [];
    if ($requestIds !== []) {
        $placeholders = implode(',', array_fill(0, count($requestIds), '?'));
        $photos = $pdo->prepare(
            "SELECT id, registration_request_id, image_type FROM registration_verification_files
             WHERE registration_request_id IN ($placeholders) ORDER BY id"
        );
        $photos->execute($requestIds);
        foreach ($photos->fetchAll() as $photo) {
            $photosByRequest[(string) $photo['registration_request_id']][] = [
                'id' => (int) $photo['id'],
                'image_type' => $photo['image_type'],
            ];
        }
    }
    foreach ($requests as &$request) {
        $request['verification_images'] = $photosByRequest[(string) $request['id']] ?? [];
    }
    unset($request);
    $pendingInquiries = (int) $pdo->query(
        "SELECT COUNT(*) FROM registration_requests WHERE request_type = 'inquiry' AND status = 'pending'"
    )->fetchColumn();
    bamstay_json(['requests' => $requests, 'pending_inquiries' => $pendingInquiries]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST');
    bamstay_json(['error' => 'Method not allowed.'], 405);
}

bamstay_check_csrf();
$input = json_decode((string) file_get_contents('php://input'), true);
$action = is_array($input) ? ($input['action'] ?? '') : '';
$requestId = is_array($input) ? filter_var($input['requestId'] ?? null, FILTER_VALIDATE_INT) : false;
if (!is_array($input) || !in_array($action, ['close', 'decline', 'resend_decline_email', 'verify_deposit', 'resend_deposit_receipt', 'delete', 'reply'], true) || $requestId === false || $requestId < 1) {
    bamstay_json(['error' => 'Choose a valid pending registration request.'], 422);
}

if ($action === 'reply') {
    $replyMessage = is_string($input['message'] ?? null) ? trim($input['message']) : '';
    $length = mb_strlen($replyMessage);
    if ($length < 2 || $length > 2000) {
        bamstay_json(['error' => 'Enter a reply between 2 and 2,000 characters.'], 422);
    }
    $lookup = $pdo->prepare(
        'SELECT id, full_name, email, request_type, status FROM registration_requests WHERE id = :id LIMIT 1'
    );
    $lookup->execute([':id' => $requestId]);
    $inquiry = $lookup->fetch();
    if ($inquiry === false) {
        bamstay_json(['error' => 'This inquiry could not be found.'], 404);
    }
    if (($inquiry['request_type'] ?? '') !== 'inquiry') {
        bamstay_json(['error' => 'Replies can only be sent to inquiries.'], 409);
    }
    $recipient = trim((string) ($inquiry['email'] ?? ''));
    if ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
        bamstay_json(['error' => 'This inquiry does not have a valid email address.'], 422);
    }
    $delivered = bamstay_send_inquiry_reply_email($recipient, (string) ($inquiry['full_name'] ?? ''), $replyMessage);
    if (!$delivered) {
        bamstay_json(['error' => 'The reply email could not be sent. Check the mail settings and try again.'], 500);
    }
    bamstay_json(['success' => true, 'recipient' => $recipient]);
}

if ($action === 'delete') {
    $deletedFilenames = [];
    try {
        $pdo->beginTransaction();
        $select = $pdo->prepare('SELECT request_type FROM registration_requests WHERE id = :id LIMIT 1 FOR UPDATE');
        $select->execute([':id' => $requestId]);
        $requestType = $select->fetchColumn();
        if ($requestType === false) {
            $pdo->rollBack();
            bamstay_json(['error' => 'That inquiry no longer exists. Refresh the list and try again.'], 404);
        }
        if ($requestType !== 'inquiry') {
            $pdo->rollBack();
            bamstay_json(['error' => 'Only inquiries can be deleted.'], 422);
        }
        $photos = $pdo->prepare('SELECT filename FROM registration_verification_files WHERE registration_request_id = :id');
        $photos->execute([':id' => $requestId]);
        $deletedFilenames = array_column($photos->fetchAll(), 'filename');
        $pdo->prepare('DELETE FROM registration_verification_files WHERE registration_request_id = :id')->execute([':id' => $requestId]);
        $pdo->prepare('DELETE FROM registration_requests WHERE id = :id')->execute([':id' => $requestId]);
        $pdo->commit();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay inquiry deletion failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'The inquiry could not be deleted. Try again.'], 500);
    }
    foreach ($deletedFilenames as $filename) {
        if (is_string($filename) && preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $filename)) {
            $path = dirname(__DIR__) . '/private/registration-verifications/' . $filename;
            if (is_file($path) && !unlink($path)) {
                error_log('BAMStay could not delete a photo while removing an inquiry.');
            }
        }
    }
    bamstay_json(['deleted' => true]);
}

if (in_array($action, ['verify_deposit', 'resend_deposit_receipt'], true)) {
    try {
        $pdo->beginTransaction();
        $select = $pdo->prepare(
            'SELECT rr.*, pr.name AS preferred_room_name, pb.label AS preferred_bed_label
             FROM registration_requests rr
             LEFT JOIN property_rooms pr ON pr.id = rr.preferred_room
             LEFT JOIN property_bedspaces pb ON pb.id = rr.preferred_bedspace AND pb.room_id = pr.id
             WHERE rr.id = :id AND rr.request_type = \'registration\'
             LIMIT 1 FOR UPDATE'
        );
        $select->execute([':id' => $requestId]);
        $request = $select->fetch();
        if ($request === false || $request['status'] !== 'pending') {
            $pdo->rollBack();
            bamstay_json(['error' => 'That paid registration application is no longer pending. Refresh the list and try again.'], 409);
        }

        if ($action === 'verify_deposit') {
            if (
                !bamstay_valid_registration_deposit_reference((string) ($request['deposit_payment_reference'] ?? ''))
                || !bamstay_valid_registration_deposit_payment_code(
                    (int) $request['id'],
                    (string) ($request['deposit_payment_code'] ?? '')
                )
                || !is_string($request['deposit_payment_submitted_at'])
            ) {
                $pdo->rollBack();
                bamstay_json(['error' => 'This application has no submitted GCash transaction reference to verify.'], 409);
            }
            if ($request['deposit_verified_at'] !== null) {
                $pdo->rollBack();
                bamstay_json(['error' => 'This deposit has already been verified.'], 409);
            }
            $receiptNumber = 'BD-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $update = $pdo->prepare(
                "UPDATE registration_requests
                 SET deposit_verified_at = UTC_TIMESTAMP(), deposit_verified_by = :admin_id,
                     deposit_receipt_number = :receipt_number,
                     deposit_email_status = 'sending', deposit_email_attempted_at = UTC_TIMESTAMP(),
                     deposit_email_sent_at = NULL
                 WHERE id = :id AND status = 'pending' AND deposit_verified_at IS NULL"
            );
            $update->execute([
                ':admin_id' => $admin['id'],
                ':receipt_number' => $receiptNumber,
                ':id' => $requestId,
            ]);
            if ($update->rowCount() !== 1) {
                $pdo->rollBack();
                bamstay_json(['error' => 'This deposit was already verified by another administrator. Refresh the list.'], 409);
            }
            $request['deposit_verified_at'] = gmdate('Y-m-d H:i:s');
            $request['deposit_receipt_number'] = $receiptNumber;
        } else {
            if ($request['deposit_verified_at'] === null || !is_string($request['deposit_receipt_number'])) {
                $pdo->rollBack();
                bamstay_json(['error' => 'Verify this deposit before sending its official receipt.'], 409);
            }
            if ($request['deposit_email_status'] === 'sent') {
                $pdo->rollBack();
                bamstay_json(['error' => 'The official deposit receipt email was already sent.'], 409);
            }
            if (
                $request['deposit_email_status'] === 'sending'
                && is_string($request['deposit_email_attempted_at'])
                && strtotime($request['deposit_email_attempted_at'] . ' UTC') > time() - 300
            ) {
                $pdo->rollBack();
                bamstay_json(['error' => 'The receipt email is still being sent. Wait a few minutes before retrying.'], 409);
            }
            $markSending = $pdo->prepare(
                "UPDATE registration_requests
                 SET deposit_email_status = 'sending', deposit_email_attempted_at = UTC_TIMESTAMP(),
                     deposit_email_sent_at = NULL
                 WHERE id = :id AND deposit_verified_at IS NOT NULL AND deposit_email_status <> 'sent'"
            );
            $markSending->execute([':id' => $requestId]);
        }
        $pdo->commit();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay deposit verification action failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'The deposit verification could not be saved. Try again.'], 500);
    }

    $emailSent = bamstay_send_registration_deposit_receipt($request);
    try {
        bamstay_update_registration_deposit_email_status($pdo, $requestId, $emailSent);
    } catch (Throwable $exception) {
        error_log('BAMStay could not save deposit receipt email status: ' . $exception->getMessage());
        bamstay_json([
            'depositVerified' => true,
            'emailSent' => $emailSent,
            'receiptNumber' => $request['deposit_receipt_number'],
            'message' => 'The deposit was verified, but receipt email delivery status could not be recorded. Check mail settings and the application history.',
        ], 500);
    }
    bamstay_json([
        'depositVerified' => true,
        'emailSent' => $emailSent,
        'receiptNumber' => $request['deposit_receipt_number'],
        'message' => $emailSent
            ? 'The deposit was verified and the official receipt was emailed.'
            : 'The deposit was verified, but the official receipt email failed. Retry it from the application list.',
    ]);
}

if ($action === 'decline') {
    $refundInput = $input['refundAmount'] ?? null;
    $refundText = is_string($refundInput) || is_int($refundInput) ? trim((string) $refundInput) : '';
    $refundReference = trim(is_string($input['refundReference'] ?? null) ? $input['refundReference'] : '');
    if (!preg_match('/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/D', $refundText)) {
        bamstay_json(['error' => 'Enter the actual refund amount, from ₱0.00 to ₱99,999,999.99.', 'field' => 'refundAmount'], 422);
    }
    [$wholeAmount, $fractionalAmount] = array_pad(explode('.', $refundText, 2), 2, '0');
    $refundCents = ((int) $wholeAmount * 100) + (int) str_pad($fractionalAmount, 2, '0');
    if ($refundCents > 0 && !preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._\/-]{2,99}$/D', $refundReference)) {
        bamstay_json(['error' => 'Enter the refund transaction reference (3 to 100 letters, numbers, spaces, or . _ / -).', 'field' => 'refundReference'], 422);
    }
    if ($refundCents > BAMSTAY_REGISTRATION_DEPOSIT_AMOUNT * 100) {
        bamstay_json(['error' => 'The refund cannot exceed the fixed ₱1,800 registration deposit.', 'field' => 'refundAmount'], 422);
    }
    if ($refundCents === 0 && $refundReference !== '') {
        bamstay_json(['error' => 'Leave the refund reference blank when no money was refunded.', 'field' => 'refundReference'], 422);
    }
} else {
    $refundCents = 0;
    $refundReference = '';
}

try {
    $pdo->beginTransaction();
    $select = $pdo->prepare(
        'SELECT rr.*, pr.name AS preferred_room_name, pb.label AS preferred_bed_label,
                refund_admin.email AS refund_processed_by_email
         FROM registration_requests rr
         LEFT JOIN property_rooms pr ON pr.id = rr.preferred_room
         LEFT JOIN property_bedspaces pb ON pb.id = rr.preferred_bedspace AND pb.room_id = pr.id
         LEFT JOIN admin_users refund_admin ON refund_admin.id = rr.refund_processed_by
         WHERE rr.id = :id LIMIT 1 FOR UPDATE'
    );
    $select->execute([':id' => $requestId]);
    $request = $select->fetch();
    if ($request === false || ($action !== 'close' && $request['request_type'] !== 'registration')) {
        $pdo->rollBack();
        bamstay_json(['error' => 'That registration application is no longer available. Refresh the list and try again.'], 409);
    }
    if ($action === 'decline' && $request['status'] !== 'pending') {
        $pdo->rollBack();
        bamstay_json(['error' => 'That registration application is no longer pending. Refresh the list and try again.'], 409);
    }
    if ($action === 'decline') {
        if ($refundCents > 0 && $request['deposit_verified_at'] === null) {
            $pdo->rollBack();
            bamstay_json(['error' => 'A refund can be recorded only after the registration deposit has been verified.'], 409);
        }
        if ($refundCents > 0 && (
            !is_string($request['gcash_account_name'])
            || trim($request['gcash_account_name']) === ''
            || !is_string($request['gcash_number'])
            || !preg_match('/^(?:\+?63|0)9[0-9]{9}$/D', trim($request['gcash_number']))
        )) {
            $pdo->rollBack();
            bamstay_json(['error' => 'This applicant has no saved GCash refund details. Contact them to arrange the refund before declining this application.'], 409);
        }
        $photos = $pdo->prepare(
            'SELECT filename FROM registration_verification_files WHERE registration_request_id = :id FOR UPDATE'
        );
        $photos->execute([':id' => $requestId]);
        $filenames = array_column($photos->fetchAll(), 'filename');
        $receiptNumber = $refundCents > 0
            ? 'BR-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)))
            : null;
        $statement = $pdo->prepare(
            "UPDATE registration_requests
             SET status = 'declined', reviewed_by = :admin_id, reviewed_at = UTC_TIMESTAMP(),
                 refund_amount = :refund_amount, refund_reference = :refund_reference,
                 refund_receipt_number = :refund_receipt_number,
                 refund_at = CASE WHEN :has_refund_at = 1 THEN UTC_TIMESTAMP() ELSE NULL END,
                 refund_processed_by = CASE WHEN :has_refund_admin = 1 THEN :refund_admin_id ELSE NULL END,
                 decline_email_status = 'sending', decline_email_attempted_at = UTC_TIMESTAMP(),
                 decline_email_sent_at = NULL
             WHERE id = :id AND status = 'pending'"
        );
        $statement->execute([
            ':admin_id' => $admin['id'],
            ':refund_amount' => $refundCents > 0
                ? intdiv($refundCents, 100) . '.' . str_pad((string) ($refundCents % 100), 2, '0', STR_PAD_LEFT)
                : null,
            ':refund_reference' => $refundCents > 0 ? $refundReference : null,
            ':refund_receipt_number' => $receiptNumber,
            ':has_refund_at' => $refundCents > 0 ? 1 : 0,
            ':has_refund_admin' => $refundCents > 0 ? 1 : 0,
            ':refund_admin_id' => $admin['id'],
            ':id' => $requestId,
        ]);
        if ($statement->rowCount() !== 1) {
            $pdo->rollBack();
            bamstay_json(['error' => 'That registration application is no longer pending. Refresh the list and try again.'], 409);
        }
        $deletePhotos = $pdo->prepare('DELETE FROM registration_verification_files WHERE registration_request_id = :id');
        $deletePhotos->execute([':id' => $requestId]);
        $pdo->commit();
    } elseif ($action === 'close') {
        if ($request['status'] !== 'pending') {
            $pdo->rollBack();
            bamstay_json(['error' => 'That request is no longer pending. Refresh the list and try again.'], 409);
        }
        $photos = $pdo->prepare(
            'SELECT filename FROM registration_verification_files WHERE registration_request_id = :id FOR UPDATE'
        );
        $photos->execute([':id' => $requestId]);
        $filenames = array_column($photos->fetchAll(), 'filename');
        $statement = $pdo->prepare(
            "UPDATE registration_requests SET status = 'closed', reviewed_by = :admin_id, reviewed_at = UTC_TIMESTAMP()
             WHERE id = :id AND status = 'pending'"
        );
        $statement->execute([':admin_id' => $admin['id'], ':id' => $requestId]);
        if ($statement->rowCount() !== 1) {
            $pdo->rollBack();
            bamstay_json(['error' => 'That request is no longer pending. Refresh the list and try again.'], 409);
        }
        $deletePhotos = $pdo->prepare('DELETE FROM registration_verification_files WHERE registration_request_id = :id');
        $deletePhotos->execute([':id' => $requestId]);
        $pdo->commit();
    } else {
        if ($request['status'] !== 'declined') {
            $pdo->rollBack();
            bamstay_json(['error' => 'Only declined registration applications can have their email resent.'], 409);
        }
        if ($request['decline_email_status'] === 'sent') {
            $pdo->rollBack();
            bamstay_json(['error' => 'The decline email was already sent.'], 409);
        }
        if (
            $request['decline_email_status'] === 'sending'
            && is_string($request['decline_email_attempted_at'])
            && strtotime($request['decline_email_attempted_at'] . ' UTC') > time() - 300
        ) {
            $pdo->rollBack();
            bamstay_json(['error' => 'The decline email is still being sent. Wait a few minutes before retrying.'], 409);
        }
        $markEmailSending = $pdo->prepare(
            "UPDATE registration_requests
             SET decline_email_status = 'sending', decline_email_attempted_at = UTC_TIMESTAMP()
             WHERE id = :id AND status = 'declined'"
        );
        $markEmailSending->execute([':id' => $requestId]);
        $pdo->commit();
    }
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('BAMStay registration request action failed: ' . $exception->getMessage());
    bamstay_json(['error' => 'The registration request could not be updated. Try again.'], 500);
}

if ($action === 'close' || $action === 'decline') {
    foreach ($filenames as $filename) {
        if (is_string($filename) && preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $filename)) {
            $path = dirname(__DIR__) . '/private/registration-verifications/' . $filename;
            if (is_file($path) && !unlink($path)) {
                error_log('BAMStay could not delete a private image after removing it from the review queue.');
            }
        }
    }
}
if ($action === 'close') {
    bamstay_json(['closed' => true]);
}

$request['id'] = (int) $request['id'];
if ($action === 'decline') {
    $request['status'] = 'declined';
    $request['refund_amount'] = $refundCents > 0
        ? intdiv($refundCents, 100) . '.' . str_pad((string) ($refundCents % 100), 2, '0', STR_PAD_LEFT)
        : null;
    $request['refund_reference'] = $refundCents > 0 ? $refundReference : null;
    $request['refund_receipt_number'] = $receiptNumber;
    $request['refund_at'] = $refundCents > 0 ? gmdate('Y-m-d H:i:s') : null;
    $request['refund_processed_by_email'] = is_string($admin['email'] ?? null) ? $admin['email'] : 'BAMStay administrator';
}
$emailSent = bamstay_send_registration_decline_email($request);
$emailStatus = $emailSent ? 'sent' : 'failed';
$saveEmailStatus = $pdo->prepare(
    'UPDATE registration_requests
     SET decline_email_status = :email_status,
         decline_email_sent_at = CASE WHEN :sent = 1 THEN UTC_TIMESTAMP() ELSE NULL END
     WHERE id = :id AND status = \'declined\''
);
try {
    $saveEmailStatus->execute([
        ':email_status' => $emailStatus,
        ':sent' => $emailSent ? 1 : 0,
        ':id' => $requestId,
    ]);
} catch (PDOException $exception) {
    error_log('BAMStay could not save registration decline email status: ' . $exception->getMessage());
    bamstay_json([
        'declined' => $action === 'decline',
        'emailSent' => $emailSent,
        'refundReceiptNumber' => $request['refund_receipt_number'] ?: null,
        'message' => $emailSent
            ? 'The application was declined and the email was sent, but its delivery status could not be recorded.'
            : 'The application decision was saved, but the email could not be sent or its status recorded. Retry it after checking the mail settings.',
    ]);
}

if ($emailSent) {
    bamstay_json([
        'declined' => $action === 'decline',
        'emailSent' => true,
        'refundReceiptNumber' => $request['refund_receipt_number'] ?: null,
    ]);
}
bamstay_json([
    'declined' => $action === 'decline',
    'emailSent' => false,
    'refundReceiptNumber' => $request['refund_receipt_number'] ?: null,
    'message' => 'The application decision was saved, but the email could not be sent. Retry the decline email after checking mail settings.',
]);
