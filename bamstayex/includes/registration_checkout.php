<?php

declare(strict_types=1);

/* Registration deposit checkout lookup, payment-reference submission and
   the room/bed query prefill. Extracted from register.php; behavior unchanged. */

/** @return array{checkout: array<string, mixed>|null, checkoutError: string} */
function bamstay_registration_checkout_from_get(): array
{
    $checkoutError = '';
    $checkout = null;

    if (!isset($_GET['application'], $_GET['token'])) {
        return ['checkout' => null, 'checkoutError' => ''];
    }

    $applicationId = filter_var($_GET['application'], FILTER_VALIDATE_INT);
    $paymentToken = is_string($_GET['token']) ? $_GET['token'] : '';
    if ($applicationId !== false && $applicationId > 0 && preg_match('/^[a-f0-9]{64}$/D', $paymentToken)) {
        try {
            $pdo = bamstay_database();
            $statement = $pdo->prepare(
                'SELECT rr.id, rr.full_name, rr.status, rr.deposit_payment_code,
                        rr.deposit_hold_expires_at, rr.deposit_payment_reference,
                        rr.deposit_verified_at, rr.deposit_receipt_number,
                        rr.deposit_email_status, pr.name AS preferred_room_name,
                        pb.label AS preferred_bed_label
                 FROM registration_requests rr
                 LEFT JOIN property_rooms pr ON pr.id = rr.preferred_room
                 LEFT JOIN property_bedspaces pb ON pb.id = rr.preferred_bedspace AND pb.room_id = pr.id
                 WHERE rr.id = :id AND rr.deposit_payment_token_hash = :token_hash
                   AND rr.request_type = \'registration\'
                 LIMIT 1'
            );
            $statement->execute([
                ':id' => $applicationId,
                ':token_hash' => hash('sha256', $paymentToken),
            ]);
            $checkout = $statement->fetch();
            if ($checkout !== false) {
                $checkout['payment_token'] = $paymentToken;
                if ($checkout['status'] === 'awaiting_deposit') {
                    $expiredFiles = [];
                    $pdo->beginTransaction();
                    $expire = $pdo->prepare(
                        "UPDATE registration_requests SET status = 'expired'
                         WHERE id = :id AND status = 'awaiting_deposit'
                           AND deposit_hold_expires_at <= UTC_TIMESTAMP()"
                    );
                    $expire->execute([':id' => $applicationId]);
                    if ($expire->rowCount() === 1) {
                        $expiredFiles = bamstay_remove_expired_registration_documents($pdo, $applicationId);
                        $checkout['status'] = 'expired';
                    }
                    $pdo->commit();
                    bamstay_delete_expired_registration_files(
                        $expiredFiles,
                        __DIR__ . '/../private/registration-verifications'
                    );
                }
            } else {
                $checkout = null;
            }
        } catch (PDOException $exception) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BAMStay registration deposit link lookup failed: ' . $exception->getMessage());
            $checkoutError = 'Your payment page could not be loaded right now. Please try again later.';
        }
    } else {
        $checkoutError = 'That payment link is invalid or no longer available.';
    }

    return ['checkout' => $checkout, 'checkoutError' => $checkoutError];
}

/**
 * Apply the ?room / ?bedspace / ?type query parameters to the form and catalog.
 *
 * @param array<string, mixed> $form
 */
function bamstay_registration_apply_query_prefill(array &$form, array $registrationRooms): void
{
    $roomQuery = $_GET['room'] ?? '';
    $bedQuery = $_GET['bedspace'] ?? '';
    $typeQuery = $_GET['type'] ?? '';
    if ($typeQuery === 'inquiry') {
        $form['request_type'] = 'inquiry';
    }
    if (is_string($roomQuery) && bamstay_find_room($registrationRooms, $roomQuery) !== null) {
        $form['preferred_room'] = $roomQuery;
    }
    if (is_string($bedQuery)) {
        $preferredBed = bamstay_find_available_bed($registrationRooms, $bedQuery);
        if ($preferredBed !== null && ($form['preferred_room'] === '' || $form['preferred_room'] === $preferredBed['room']['id'])) {
            $form['preferred_room'] = $preferredBed['room']['id'];
            $form['preferred_bedspace'] = $preferredBed['bed']['id'];
        }
    }
}

/**
 * Handle the "submit_deposit_payment" POST (GCash reference submission).
 *
 * @return array{checkout: array<string, mixed>|null, checkoutError: string, paymentSubmitted: bool, paymentReferenceInput: string}
 */
function bamstay_registration_submit_deposit_payment(): array
{
    $paymentRequestId = filter_var($_POST['application_id'] ?? null, FILTER_VALIDATE_INT);
    $paymentToken = is_string($_POST['payment_token'] ?? null) ? $_POST['payment_token'] : '';
    $paymentReference = trim(is_string($_POST['payment_reference'] ?? null) ? $_POST['payment_reference'] : '');
    $paymentReferenceInput = $paymentReference;
    $csrfToken = $_POST['csrf_token'] ?? '';
    $checkout = null;
    $checkoutError = '';
    $paymentSubmitted = false;

    if (!is_string($csrfToken) || !hash_equals(bamstay_csrf_token(), $csrfToken)) {
        $checkoutError = 'Your session expired. Refresh the payment page and try again.';
    } elseif (
        $paymentRequestId === false
        || $paymentRequestId < 1
        || !preg_match('/^[a-f0-9]{64}$/D', $paymentToken)
    ) {
        $checkoutError = 'That payment link is invalid or no longer available.';
    } else {
        try {
            $pdo = bamstay_database();
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'SELECT rr.id, rr.full_name, rr.email, rr.phone, rr.request_type, rr.status,
                        rr.message, rr.deposit_payment_code, rr.deposit_hold_expires_at,
                        rr.deposit_payment_reference, rr.deposit_verified_at,
                        rr.deposit_receipt_number, rr.deposit_email_status,
                        pr.name AS preferred_room_name, pb.label AS preferred_bed_label
                 FROM registration_requests rr
                 LEFT JOIN property_rooms pr ON pr.id = rr.preferred_room
                 LEFT JOIN property_bedspaces pb ON pb.id = rr.preferred_bedspace AND pb.room_id = pr.id
                 WHERE rr.id = :id AND rr.deposit_payment_token_hash = :token_hash
                   AND rr.request_type = \'registration\'
                 LIMIT 1 FOR UPDATE'
            );
            $statement->execute([
                ':id' => $paymentRequestId,
                ':token_hash' => hash('sha256', $paymentToken),
            ]);
            $request = $statement->fetch();
            if ($request === false) {
                $pdo->rollBack();
                $checkoutError = 'That secure payment link is invalid or no longer available.';
            } elseif ($request['status'] === 'awaiting_deposit') {
                if (strtotime((string) ($request['deposit_hold_expires_at'] ?? '')) <= time()) {
                    $expire = $pdo->prepare("UPDATE registration_requests SET status = 'expired' WHERE id = :id");
                    $expire->execute([':id' => $paymentRequestId]);
                    $expiredFiles = bamstay_remove_expired_registration_documents($pdo, $paymentRequestId);
                    $pdo->commit();
                    bamstay_delete_expired_registration_files(
                        $expiredFiles,
                        __DIR__ . '/../private/registration-verifications'
                    );
                    $checkout = array_merge($request, ['status' => 'expired', 'payment_token' => $paymentToken]);
                } elseif ($paymentReference === '') {
                    $pdo->rollBack();
                    $checkoutError = 'Enter the GCash transaction reference from your payment confirmation.';
                    $checkout = array_merge($request, ['payment_token' => $paymentToken]);
                } else {
                    $update = $pdo->prepare(
                        "UPDATE registration_requests
                         SET deposit_payment_reference = :reference,
                             status = 'pending'
                         WHERE id = :id AND status = 'awaiting_deposit'"
                    );
                    $update->execute([
                        ':id' => $paymentRequestId,
                        ':reference' => $paymentReference,
                    ]);
                    $pdo->commit();
                    $paymentSubmitted = true;
                    $checkout = array_merge($request, [
                        'status' => 'pending',
                        'deposit_payment_reference' => $paymentReference,
                        'payment_token' => $paymentToken,
                    ]);
                }
            } else {
                $pdo->rollBack();
                $checkout = array_merge($request, ['payment_token' => $paymentToken]);
            }
        } catch (PDOException $exception) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BAMStay deposit submission failed: ' . $exception->getMessage());
            $checkoutError = 'We could not save your payment reference right now. Try again shortly.';
        }
    }

    return [
        'checkout' => $checkout,
        'checkoutError' => $checkoutError,
        'paymentSubmitted' => $paymentSubmitted,
        'paymentReferenceInput' => $paymentReferenceInput,
    ];
}
