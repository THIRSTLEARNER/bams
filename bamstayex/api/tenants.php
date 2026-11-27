<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/notifications.php';
require_once dirname(__DIR__) . '/data/site.php';

bamstay_start_session();
$admin = bamstay_require_admin(true);
$pdo = bamstay_database();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $registrationRequestId = null;
    if (isset($_GET['registrationRequestId'])) {
        $registrationRequestId = filter_var($_GET['registrationRequestId'], FILTER_VALIDATE_INT);
        if ($registrationRequestId === false || $registrationRequestId < 1) {
            bamstay_json(['error' => 'Choose a valid registration request.'], 422);
        }
    }
    if ($registrationRequestId !== null) {
        $registration = $pdo->prepare(
            "SELECT preferred_room, preferred_bedspace
             FROM registration_requests
             WHERE id = :id AND request_type = 'registration'
               AND status = 'pending' AND deposit_verified_at IS NOT NULL
             LIMIT 1"
        );
        $registration->execute([':id' => $registrationRequestId]);
        if ($registration->fetch() === false) {
            bamstay_json(['error' => 'That paid and verified registration is no longer available. Refresh the applications list.'], 409);
        }
    }
    try {
        $pdo->query('SELECT digital_id_photo_path FROM tenants LIMIT 0');
        $digitalIdPhotoSelect = ', t.digital_id_photo_path';
    } catch (PDOException $exception) {
        // Migration 20261119 may not be applied yet; the Digital ID photo controls stay empty.
        error_log('BAMStay tenants list missing Digital ID photo column; apply migrations/20261119_add_tenant_digital_id_photo.sql: ' . $exception->getMessage());
        $digitalIdPhotoSelect = '';
    }
    $rows = $pdo->query(
        "SELECT t.id, t.full_name, t.email, t.username, t.user_number, t.phone, t.emergency_contact,
                t.room_id, t.bedspace_id, t.move_in_date, t.monthly_rent, t.status,
                t.must_change_password, t.password_changed_at, t.credentials_email_status,
                t.credentials_email_sent_at, t.account_activated_at, t.created_at,
                t.profile_photo_path{$digitalIdPhotoSelect}
         FROM tenants t
         ORDER BY t.full_name"
    )->fetchAll();
    $roomLabels = [];
    $roomRows = $pdo->prepare(
        "SELECT r.id, r.name, r.monthly_rate, r.status AS room_status,
                b.id AS bed_id, b.label AS bed_label, b.status AS bed_status,
                active.id AS active_tenant_id,
                EXISTS (
                    SELECT 1 FROM registration_requests hold
                    WHERE hold.preferred_bedspace = b.id
                      AND hold.status IN ('awaiting_deposit', 'pending')
                      AND hold.deposit_hold_expires_at > UTC_TIMESTAMP()
                ) AS active_deposit_hold,
                EXISTS (
                    SELECT 1 FROM registration_requests requested_hold
                    WHERE requested_hold.id = :registration_request_id
                      AND requested_hold.preferred_bedspace = b.id
                      AND requested_hold.status = 'pending'
                      AND requested_hold.deposit_verified_at IS NOT NULL
                      AND requested_hold.deposit_hold_expires_at > UTC_TIMESTAMP()
                ) AS requested_deposit_hold
         FROM property_rooms r
         LEFT JOIN property_bedspaces b ON b.room_id = r.id
         LEFT JOIN tenants active
           ON active.room_id = r.id AND active.bedspace_id = b.id AND active.status = 'active'
         ORDER BY r.room_number, b.label"
    );
    $roomRows->execute([':registration_request_id' => $registrationRequestId ?? 0]);
    $roomRows = $roomRows->fetchAll();
    $availableRoomsById = [];
    foreach ($roomRows as $roomRow) {
        if ($roomRow['bed_id'] === null) {
            continue;
        }
        $key = $roomRow['id'] . ':' . $roomRow['bed_id'];
        $roomLabels[$key] = [$roomRow['name'], $roomRow['bed_label']];
        if (
            $roomRow['room_status'] === 'active'
            && $roomRow['active_tenant_id'] === null
            && $roomRow['bed_status'] === 'available'
            && (!(bool) $roomRow['active_deposit_hold'] || (bool) $roomRow['requested_deposit_hold'])
        ) {
            if (!isset($availableRoomsById[$roomRow['id']])) {
                $availableRoomsById[$roomRow['id']] = [
                    'id' => $roomRow['id'],
                    'name' => $roomRow['name'],
                    'monthlyRent' => $roomRow['monthly_rate'],
                    'beds' => [],
                ];
            }
            $availableRoomsById[$roomRow['id']]['beds'][] = ['id' => $roomRow['bed_id'], 'label' => $roomRow['bed_label']];
        }
    }
    foreach ($rows as &$row) {
        [$row['room_name'], $row['bed_label']] = $roomLabels[$row['room_id'] . ':' . $row['bedspace_id']] ?? [$row['room_id'], $row['bedspace_id']];
        $row['profilePhotoUrl'] = bamstay_admin_profile_photo_url($row['profile_photo_path'] ?? null, (int) $row['id']);
        $row['digitalIdPhotoUrl'] = bamstay_admin_digital_id_photo_url($row['digital_id_photo_path'] ?? null, (int) $row['id']);
        unset($row['profile_photo_path']);
        unset($row['digital_id_photo_path']);
    }
    unset($row);
    bamstay_json(['tenants' => $rows, 'rooms' => array_values($availableRoomsById), 'csrfToken' => bamstay_csrf_token()]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST');
    bamstay_json(['error' => 'Method not allowed.'], 405);
}
bamstay_check_csrf();
$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    bamstay_json(['error' => 'Invalid request data.'], 400);
}

$action = $input['action'] ?? '';
if ($action === 'resend-credentials') {
    $tenantId = filter_var($input['tenantId'] ?? null, FILTER_VALIDATE_INT);
    if ($tenantId === false || $tenantId < 1) {
        bamstay_json(['error' => 'Choose a valid tenant account.'], 422);
    }

    $temporaryPassword = bamstay_generate_temporary_password();
    try {
        $expiresAt = bamstay_temporary_password_expiry();
        $pdo->beginTransaction();
        $tenantQuery = $pdo->prepare(
            "SELECT id, full_name, email, user_number, room_id, bedspace_id
             FROM tenants WHERE id = :id AND status = 'active' LIMIT 1 FOR UPDATE"
        );
        $tenantQuery->execute([':id' => $tenantId]);
        $tenant = $tenantQuery->fetch();
        if ($tenant === false) {
            $pdo->rollBack();
            bamstay_json(['error' => 'That tenant account is inactive or no longer exists.'], 404);
        }
        $roomQuery = $pdo->prepare(
            'SELECT r.name AS room_name, b.label AS bed_label
             FROM property_bedspaces b JOIN property_rooms r ON r.id = b.room_id
             WHERE b.id = :bedspace_id AND b.room_id = :room_id LIMIT 1'
        );
        $roomQuery->execute([':bedspace_id' => $tenant['bedspace_id'], ':room_id' => $tenant['room_id']]);
        $room = $roomQuery->fetch();
        if ($room === false) {
            $pdo->rollBack();
            bamstay_json(['error' => 'The tenant’s assigned room could not be found. Update the room assignment before resending credentials.'], 409);
        }
        $username = 'tenant' . str_pad((string) $tenant['id'], 6, '0', STR_PAD_LEFT);
        $userNumber = 'BAM-' . str_pad((string) $tenant['id'], 6, '0', STR_PAD_LEFT);
        $update = $pdo->prepare(
            "UPDATE tenants SET username = :username, user_number = :user_number,
             password_hash = :password_hash, must_change_password = 1,
             credentials_email_status = 'not_sent', credentials_email_sent_at = NULL,
             temporary_password_expires_at = :expires_at, auth_version = auth_version + 1
             WHERE id = :id AND status = 'active'"
        );
        $update->execute([
            ':username' => $username,
            ':user_number' => $userNumber,
            ':password_hash' => password_hash($temporaryPassword, PASSWORD_DEFAULT),
            ':expires_at' => $expiresAt,
            ':id' => $tenantId,
        ]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('Tenant activation instructions were not regenerated.');
        }
        $deleteTokens = $pdo->prepare("DELETE FROM remember_tokens WHERE account_role = 'tenant' AND account_id = :id");
        $deleteTokens->execute([':id' => $tenantId]);
        $deleteQrCredentials = $pdo->prepare('DELETE FROM tenant_qr_login_credentials WHERE tenant_id = :id');
        $deleteQrCredentials->execute([':id' => $tenantId]);
        $deletePasswordResetTokens = $pdo->prepare('DELETE FROM tenant_password_reset_tokens WHERE tenant_id = :id');
        $deletePasswordResetTokens->execute([':id' => $tenantId]);
        bamstay_create_tenant_qr_login_credential($pdo, (int) $tenantId);
        $pdo->commit();
        bamstay_delete_tenant_digital_id_card((int) $tenantId);

        $emailSent = bamstay_send_tenant_credentials(
            (string) $tenant['email'],
            (string) $tenant['full_name'],
            $username,
            $userNumber,
            $temporaryPassword,
            (string) $room['room_name'] . ' · ' . (string) $room['bed_label'],
            $expiresAt
        );
        bamstay_update_tenant_credentials_email_status($pdo, (int) $tenantId, $emailSent);
        bamstay_json([
            'tenantId' => (int) $tenantId,
            'credentialsEmailSent' => $emailSent,
        ]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay tenant credential resend failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'New activation instructions could not be created. Try again.'], 500);
    }
}

if ($action === 'send-reset-code') {
    $tenantId = filter_var($input['tenantId'] ?? null, FILTER_VALIDATE_INT);
    if ($tenantId === false || $tenantId < 1) {
        bamstay_json(['error' => 'Choose a valid tenant account.'], 422);
    }
    try {
        $pdo->beginTransaction();
        $tenantQuery = $pdo->prepare(
            "SELECT id, full_name, email, must_change_password
             FROM tenants WHERE id = :id AND status = 'active' LIMIT 1 FOR UPDATE"
        );
        $tenantQuery->execute([':id' => $tenantId]);
        $tenant = $tenantQuery->fetch();
        if ($tenant === false) {
            $pdo->rollBack();
            bamstay_json(['error' => 'That tenant account is inactive or no longer exists.'], 404);
        }
        $recentTokens = $pdo->prepare(
            'SELECT COUNT(*) FROM tenant_password_reset_tokens
             WHERE tenant_id = :tenant_id AND created_at >= :recent_after'
        );
        $recentTokens->execute([
            ':tenant_id' => $tenantId,
            ':recent_after' => gmdate('Y-m-d H:i:s', time() - 3600),
        ]);
        if ((int) $recentTokens->fetchColumn() >= 3) {
            $pdo->rollBack();
            bamstay_json(['error' => 'A reset code was already sent recently. Ask the tenant to check their email or try again later.'], 429);
        }
        $resetCode = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        $insert = $pdo->prepare(
            'INSERT INTO tenant_password_reset_tokens (tenant_id, token_hash, expires_at, created_at)
             VALUES (:tenant_id, :token_hash, :expires_at, :created_at)'
        );
        $insert->execute([
            ':tenant_id' => $tenantId,
            ':token_hash' => hash('sha256', $resetCode),
            ':expires_at' => gmdate('Y-m-d H:i:s', time() + 900),
            ':created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $pdo->commit();
        $emailSent = bamstay_send_password_reset_code(
            (string) $tenant['email'],
            (string) $tenant['full_name'],
            $resetCode
        );
        if (!$emailSent) {
            $invalidate = $pdo->prepare(
                'UPDATE tenant_password_reset_tokens SET used_at = UTC_TIMESTAMP() WHERE token_hash = :token_hash'
            );
            $invalidate->execute([':token_hash' => hash('sha256', $resetCode)]);
            bamstay_json(['error' => 'The password reset code could not be sent. Check mail settings and try again.'], 502);
        }
        bamstay_json([
            'tenantId' => (int) $tenantId,
            'resetCodeSent' => true,
        ]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay tenant reset code send failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'The password reset code could not be sent. Try again.'], 500);
    }
}

if ($action === 'delete') {
    $tenantId = filter_var($input['tenantId'] ?? null, FILTER_VALIDATE_INT);
    $confirmName = is_string($input['confirmName'] ?? null) ? trim($input['confirmName']) : '';
    if ($tenantId === false || $tenantId < 1) {
        bamstay_json(['error' => 'Choose a valid tenant account.'], 422);
    }
    if ($confirmName === '') {
        bamstay_json(['error' => 'Type the tenant name to confirm deletion.', 'field' => 'confirmName'], 422);
    }

    try {
        $pdo->beginTransaction();
        $tenantQuery = $pdo->prepare(
            'SELECT id, full_name, profile_photo_path
             FROM tenants WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $tenantQuery->execute([':id' => $tenantId]);
        $tenant = $tenantQuery->fetch();
        if ($tenant === false) {
            $pdo->rollBack();
            bamstay_json(['error' => 'That tenant account no longer exists. Refresh the tenant list.'], 404);
        }

        if (strcasecmp(trim((string) $tenant['full_name']), trim($confirmName)) !== 0) {
            $pdo->rollBack();
            bamstay_json(['error' => 'The tenant name does not match. Type the full name to confirm deletion.', 'field' => 'confirmName'], 422);
        }

        $delete = static function (string $sql, array $params = []) use ($pdo): void {
            try {
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? null) !== 1146) {
                    throw $e;
                }
            }
        };

        $delete(
            'DELETE pa FROM payment_allocations pa
             JOIN payments p ON p.id = pa.payment_id
             JOIN rental_obligations o ON o.id = p.obligation_id
             WHERE o.tenant_id = :id',
            [':id' => $tenantId]
        );
        $delete(
            'DELETE pa FROM payment_allocations pa
             JOIN rental_obligations o ON o.id = pa.obligation_id
             WHERE o.tenant_id = :id',
            [':id' => $tenantId]
        );
        $delete(
            'DELETE tca FROM tenant_credit_allocations tca
             JOIN tenant_credits tc ON tc.id = tca.tenant_credit_id
             WHERE tc.tenant_id = :id',
            [':id' => $tenantId]
        );
        $delete(
            'DELETE tca FROM tenant_credit_allocations tca
             JOIN rental_obligations o ON o.id = tca.obligation_id
             WHERE o.tenant_id = :id',
            [':id' => $tenantId]
        );
        $delete(
            'DELETE pe FROM payment_events pe
             JOIN payments p ON p.id = pe.payment_id
             JOIN rental_obligations o ON o.id = p.obligation_id
             WHERE o.tenant_id = :id',
            [':id' => $tenantId]
        );
        $delete('DELETE FROM tenant_credits WHERE tenant_id = :id', [':id' => $tenantId]);
        $delete(
            'DELETE p FROM payments p
             JOIN rental_obligations o ON o.id = p.obligation_id
             WHERE o.tenant_id = :id',
            [':id' => $tenantId]
        );
        $delete('DELETE FROM payment_submissions WHERE tenant_id = :id', [':id' => $tenantId]);
        $delete('DELETE FROM maintenance_requests WHERE tenant_id = :id', [':id' => $tenantId]);
        $delete('DELETE FROM tenant_feedback WHERE tenant_id = :id', [':id' => $tenantId]);
        $delete('DELETE FROM tenant_worksheets WHERE tenant_id = :id', [':id' => $tenantId]);
        $delete('DELETE FROM tenant_password_reset_tokens WHERE tenant_id = :id', [':id' => $tenantId]);
        $delete('DELETE FROM tenant_qr_login_credentials WHERE tenant_id = :id', [':id' => $tenantId]);
        $delete("DELETE FROM remember_tokens WHERE account_role = 'tenant' AND account_id = :id", [':id' => $tenantId]);
        $delete("DELETE FROM two_factor_credentials WHERE account_role = 'tenant' AND account_id = :id", [':id' => $tenantId]);
        $delete("DELETE FROM two_factor_recovery_codes WHERE account_role = 'tenant' AND account_id = :id", [':id' => $tenantId]);
        $delete('UPDATE registration_requests SET tenant_id = NULL WHERE tenant_id = :id', [':id' => $tenantId]);
        $delete('DELETE FROM rental_obligations WHERE tenant_id = :id', [':id' => $tenantId]);

        $deleteTenant = $pdo->prepare('DELETE FROM tenants WHERE id = :id');
        $deleteTenant->execute([':id' => $tenantId]);
        if ($deleteTenant->rowCount() !== 1) {
            throw new RuntimeException('Tenant account was not deleted.');
        }
        $pdo->commit();

        $profilePath = $tenant['profile_photo_path'] ?? null;
        if (is_string($profilePath) && preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $profilePath)) {
            $file = dirname(__DIR__) . '/private/profile-photos/' . $profilePath;
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $digitalIdPhotoPath = $tenant['digital_id_photo_path'] ?? null;
        if (is_string($digitalIdPhotoPath) && preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $digitalIdPhotoPath)) {
            $file = dirname(__DIR__) . '/private/digital-id-photos/' . $digitalIdPhotoPath;
            if (is_file($file)) {
                @unlink($file);
            }
        }
        bamstay_delete_tenant_digital_id_card((int) $tenantId);

        bamstay_json(['deleted' => true, 'tenantId' => (int) $tenantId]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay tenant delete failed: ' . $exception->getMessage());
        if ($exception instanceof PDOException && ($exception->errorInfo[1] ?? null) === 1451) {
            bamstay_json(['error' => 'This tenant cannot be deleted because related records still exist. Deactivate the account instead.'], 409);
        }
        $detail = $exception->getMessage();
        bamstay_json(['error' => 'The tenant account could not be deleted: ' . $detail], 500);
    }
}

if (in_array($action, ['update', 'deactivate', 'activate'], true)) {
    $tenantId = filter_var($input['tenantId'] ?? null, FILTER_VALIDATE_INT);
    if ($tenantId === false || $tenantId < 1) {
        bamstay_json(['error' => 'Choose a valid tenant account.'], 422);
    }

    try {
        $pdo->beginTransaction();
        $tenantQuery = $pdo->prepare(
            'SELECT id, email, room_id, bedspace_id, status FROM tenants WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $tenantQuery->execute([':id' => $tenantId]);
        $tenant = $tenantQuery->fetch();
        if ($tenant === false) {
            $pdo->rollBack();
            bamstay_json(['error' => 'That tenant account no longer exists. Refresh the tenant list.'], 404);
        }

        if ($action === 'deactivate') {
            if ($tenant['status'] === 'inactive') {
                $deleteTokens = $pdo->prepare("DELETE FROM remember_tokens WHERE account_role = 'tenant' AND account_id = :id");
                $deleteTokens->execute([':id' => $tenantId]);
                $deleteQrCredentials = $pdo->prepare('DELETE FROM tenant_qr_login_credentials WHERE tenant_id = :id');
                $deleteQrCredentials->execute([':id' => $tenantId]);
                $deletePasswordResetTokens = $pdo->prepare('DELETE FROM tenant_password_reset_tokens WHERE tenant_id = :id');
                $deletePasswordResetTokens->execute([':id' => $tenantId]);
                $pdo->commit();
                bamstay_delete_tenant_digital_id_card((int) $tenantId);
                bamstay_json(['tenantId' => (int) $tenantId, 'status' => 'inactive']);
            }
            $status = 'inactive';
        } elseif ($action === 'activate') {
            $status = 'active';
        } else {
            $name = trim(is_string($input['fullName'] ?? null) ? $input['fullName'] : '');
            $email = strtolower(trim(is_string($input['email'] ?? null) ? $input['email'] : ''));
            $phone = trim(is_string($input['phone'] ?? null) ? $input['phone'] : '');
            $emergency = trim(is_string($input['emergencyContact'] ?? null) ? $input['emergencyContact'] : '');
            $status = $input['status'] ?? '';
            if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
                $pdo->rollBack();
                bamstay_json(['error' => 'Enter the tenant’s full name (2 to 150 characters).', 'field' => 'fullName'], 422);
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254) {
                $pdo->rollBack();
                bamstay_json(['error' => 'Enter a valid login email address.', 'field' => 'email'], 422);
            }
            if (!preg_match('/^(?:\+?63|0)9[0-9]{9}$/D', $phone)) {
                $pdo->rollBack();
                bamstay_json(['error' => 'Enter a valid Philippine mobile number.', 'field' => 'phone'], 422);
            }
            if (mb_strlen($emergency) > 150) {
                $pdo->rollBack();
                bamstay_json(['error' => 'Emergency contact must be 150 characters or fewer.', 'field' => 'emergencyContact'], 422);
            }
            if (!in_array($status, ['active', 'inactive'], true)) {
                $pdo->rollBack();
                bamstay_json(['error' => 'Choose active or inactive status.', 'field' => 'status'], 422);
            }

            $duplicate = $pdo->prepare(
                'SELECT email FROM tenants WHERE email = :email AND id <> :tenant_id
                 UNION SELECT email FROM admin_users WHERE email = :admin_email LIMIT 1'
            );
            $duplicate->execute([
                ':email' => $email,
                ':tenant_id' => $tenantId,
                ':admin_email' => $email,
            ]);
            if ($duplicate->fetchColumn() !== false) {
                $pdo->rollBack();
                bamstay_json(['error' => 'Another account already uses this email address.', 'field' => 'email'], 409);
            }
        }

        if ($status === 'active' && $tenant['status'] !== 'active') {
            $bedQuery = $pdo->prepare(
                "SELECT b.status AS bed_status, r.status AS room_status
                 FROM property_bedspaces b
                 JOIN property_rooms r ON r.id = b.room_id
                 WHERE b.id = :bedspace_id AND b.room_id = :room_id
                 LIMIT 1 FOR UPDATE"
            );
            $bedQuery->execute([':bedspace_id' => $tenant['bedspace_id'], ':room_id' => $tenant['room_id']]);
            $bed = $bedQuery->fetch();
            if ($bed === false || $bed['room_status'] !== 'active' || $bed['bed_status'] !== 'available') {
                $pdo->rollBack();
                bamstay_json(['error' => 'The tenant’s assigned room or bedspace is not available. Update the assignment before activating this account.'], 409);
            }
            $occupant = $pdo->prepare(
                "SELECT id FROM tenants
                 WHERE room_id = :room_id AND bedspace_id = :bedspace_id AND status = 'active' AND id <> :tenant_id
                 LIMIT 1 FOR UPDATE"
            );
            $occupant->execute([
                ':room_id' => $tenant['room_id'],
                ':bedspace_id' => $tenant['bedspace_id'],
                ':tenant_id' => $tenantId,
            ]);
            if ($occupant->fetchColumn() !== false) {
                $pdo->rollBack();
                bamstay_json(['error' => 'The assigned bedspace is occupied by another active tenant.'], 409);
            }
        }

        if ($action === 'update') {
            $update = $pdo->prepare(
                'UPDATE tenants SET full_name = :full_name, email = :email, phone = :phone,
                 emergency_contact = :emergency_contact, status = :status,
                 auth_version = auth_version + :auth_version_increment,
                 account_activated_at = CASE
                    WHEN :active_status = \'active\' THEN COALESCE(account_activated_at, UTC_TIMESTAMP())
                    ELSE account_activated_at
                 END
                 WHERE id = :id'
            );
            $invalidateSessions = ($email !== strtolower((string) $tenant['email']) || $status === 'inactive') ? 1 : 0;
            $update->execute([
                ':full_name' => $name,
                ':email' => $email,
                ':phone' => $phone,
                ':emergency_contact' => $emergency,
                ':status' => $status,
                ':auth_version_increment' => $invalidateSessions,
                ':active_status' => $status,
                ':id' => $tenantId,
            ]);
            if ($invalidateSessions === 1) {
                $deleteTokens = $pdo->prepare("DELETE FROM remember_tokens WHERE account_role = 'tenant' AND account_id = :id");
                $deleteTokens->execute([':id' => $tenantId]);
            }
        } else {
            $update = $pdo->prepare(
                'UPDATE tenants SET status = :status,
                 auth_version = auth_version + CASE WHEN :inactive_status = \'inactive\' THEN 1 ELSE 0 END,
                 account_activated_at = CASE
                    WHEN :active_status = \'active\' THEN COALESCE(account_activated_at, UTC_TIMESTAMP())
                    ELSE account_activated_at
                 END
                 WHERE id = :id'
            );
            $update->execute([
                ':status' => $status,
                ':inactive_status' => $status,
                ':active_status' => $status,
                ':id' => $tenantId,
            ]);
            if ($status === 'inactive') {
                $deleteTokens = $pdo->prepare("DELETE FROM remember_tokens WHERE account_role = 'tenant' AND account_id = :id");
                $deleteTokens->execute([':id' => $tenantId]);
            }
        }
        if ($status === 'inactive') {
            $deleteQrCredentials = $pdo->prepare('DELETE FROM tenant_qr_login_credentials WHERE tenant_id = :id');
            $deleteQrCredentials->execute([':id' => $tenantId]);
            $deletePasswordResetTokens = $pdo->prepare('DELETE FROM tenant_password_reset_tokens WHERE tenant_id = :id');
            $deletePasswordResetTokens->execute([':id' => $tenantId]);
        }
        $pdo->commit();
        if ($status === 'inactive') {
            bamstay_delete_tenant_digital_id_card((int) $tenantId);
        }
        bamstay_json(['tenantId' => (int) $tenantId, 'status' => $status]);
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay tenant update failed: ' . $exception->getMessage());
        if (($exception->errorInfo[1] ?? null) === 1062) {
            bamstay_json(['error' => 'The email address or assigned bedspace is already in use.'], 409);
        }
        bamstay_json(['error' => 'The tenant account could not be updated. Check that the email and assigned bedspace are unique.'], 500);
    }
}

$name = trim(is_string($input['fullName'] ?? null) ? $input['fullName'] : '');
$email = strtolower(trim(is_string($input['email'] ?? null) ? $input['email'] : ''));
$phone = trim(is_string($input['phone'] ?? null) ? $input['phone'] : '');
$emergency = trim(is_string($input['emergencyContact'] ?? null) ? $input['emergencyContact'] : '');
$roomId = trim(is_string($input['roomId'] ?? null) ? $input['roomId'] : '');
$bedId = trim(is_string($input['bedspaceId'] ?? null) ? $input['bedspaceId'] : '');
$moveInDate = trim(is_string($input['moveInDate'] ?? null) ? $input['moveInDate'] : '');
$rentCents = bamstay_parse_amount($input['monthlyRent'] ?? null);
$registrationRequestId = null;
if (isset($input['registrationRequestId']) && $input['registrationRequestId'] !== '') {
    $registrationRequestId = filter_var($input['registrationRequestId'], FILTER_VALIDATE_INT);
    if ($registrationRequestId === false || $registrationRequestId < 1) {
        bamstay_json(['error' => 'Choose a valid registration request.'], 422);
    }
}
// Admin-approved conversion: the admin manually reviewed the applicant, so the
// self-service deposit/selfie gates are relaxed. The identity decision is still
// confirmed explicitly via identityVerified below.
$adminApproval = ($input['adminApproval'] ?? false) === true;
if ($registrationRequestId !== null && ($input['identityVerified'] ?? false) !== true) {
    bamstay_json(['error' => 'Review the applicant’s ID and selfie, then confirm the manual face comparison before creating the tenant account.'], 422);
}

if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
    bamstay_json(['error' => 'Enter the tenant’s full name (2 to 150 characters).', 'field' => 'fullName'], 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254) {
    bamstay_json(['error' => 'Enter a valid login email address.', 'field' => 'email'], 422);
}
if (!preg_match('/^(?:\+?63|0)9[0-9]{9}$/D', $phone)) {
    bamstay_json(['error' => 'Enter a valid Philippine mobile number.', 'field' => 'phone'], 422);
}
if (mb_strlen($emergency) > 150) {
    bamstay_json(['error' => 'Emergency contact must be 150 characters or fewer.', 'field' => 'emergencyContact'], 422);
}
if ($rentCents === null || $rentCents < 1) {
    bamstay_json(['error' => 'Enter a valid monthly rent greater than zero.', 'field' => 'monthlyRent'], 422);
}
$date = DateTimeImmutable::createFromFormat('!Y-m-d', $moveInDate);
if ($date === false || $date->format('Y-m-d') !== $moveInDate || $date > new DateTimeImmutable('today')) {
    bamstay_json(['error' => 'Enter a valid move-in date that is not in the future.', 'field' => 'moveInDate'], 422);
}

$temporaryPassword = bamstay_generate_temporary_password();
$selfieFilename = null;
try {
    $expiresAt = bamstay_temporary_password_expiry();
    $pdo->beginTransaction();
    if ($registrationRequestId !== null) {
        $registration = $pdo->prepare(
            'SELECT email, request_type, status, deposit_verified_at
             FROM registration_requests WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $registration->execute([':id' => $registrationRequestId]);
        $request = $registration->fetch();
        if (
            $request === false
            || $request['request_type'] !== 'registration'
            || $request['status'] !== 'pending'
            || (!$adminApproval && $request['deposit_verified_at'] === null)
            || strtolower((string) $request['email']) !== $email
        ) {
            $pdo->rollBack();
            bamstay_json(['error' => 'That registration request must be pending and matched to the applicant email before tenant creation. Refresh the request list and try again.'], 409);
        }
        if (!$adminApproval) {
            $verificationTypes = $pdo->prepare(
                'SELECT image_type FROM registration_verification_files WHERE registration_request_id = :id FOR UPDATE'
            );
            $verificationTypes->execute([':id' => $registrationRequestId]);
            $availableVerificationTypes = array_unique(array_column($verificationTypes->fetchAll(), 'image_type'));
            if (!in_array('document', $availableVerificationTypes, true) || !in_array('selfie', $availableVerificationTypes, true)) {
                $pdo->rollBack();
                bamstay_json(['error' => 'This registration request must include both an ID document and a selfie before tenant creation. Ask the applicant to submit a new registration request.'], 409);
            }
        }
        $verificationFiles = $pdo->prepare(
            "SELECT filename FROM registration_verification_files
             WHERE registration_request_id = :id AND image_type = 'selfie' LIMIT 1 FOR UPDATE"
        );
        $verificationFiles->execute([':id' => $registrationRequestId]);
        $selfieFilename = $verificationFiles->fetchColumn();
    }
    $bed = $pdo->prepare(
        "SELECT b.id, b.label AS bed_label, r.name AS room_name FROM property_bedspaces b
         JOIN property_rooms r ON r.id = b.room_id
         WHERE b.id = :bedspace_id AND b.room_id = :room_id
           AND b.status = 'available' AND r.status = 'active'
         FOR UPDATE"
    );
    $bed->execute([':bedspace_id' => $bedId, ':room_id' => $roomId]);
    $assignedBed = $bed->fetch();
    if ($assignedBed === false) {
        $pdo->rollBack();
        bamstay_json(['error' => 'Select a currently listed available bedspace in an active room.', 'field' => 'bedspaceId'], 422);
    }
    $duplicate = $pdo->prepare('SELECT email FROM admin_users WHERE email = :email UNION SELECT email FROM tenants WHERE email = :tenant_email LIMIT 1');
    $duplicate->execute([':email' => $email, ':tenant_email' => $email]);
    if ($duplicate->fetchColumn() !== false) {
        $pdo->rollBack();
        bamstay_json(['error' => 'An account already uses this email address.', 'field' => 'email'], 409);
    }
    $assigned = $pdo->prepare("SELECT id FROM tenants WHERE room_id = :room_id AND bedspace_id = :bedspace_id AND status = 'active' FOR UPDATE");
    $assigned->execute([':room_id' => $roomId, ':bedspace_id' => $bedId]);
    if ($assigned->fetchColumn() !== false) {
        $pdo->rollBack();
        bamstay_json(['error' => 'That bedspace has already been assigned to an active tenant.', 'field' => 'bedspaceId'], 409);
    }
    if ($registrationRequestId === null) {
        $activeHold = $pdo->prepare(
            "SELECT id FROM registration_requests
             WHERE preferred_bedspace = :bedspace_id
               AND status IN ('awaiting_deposit', 'pending')
               AND deposit_hold_expires_at > UTC_TIMESTAMP()
             LIMIT 1 FOR UPDATE"
        );
        $activeHold->execute([':bedspace_id' => $bedId]);
    } else {
        $activeHold = $pdo->prepare(
            "SELECT id FROM registration_requests
             WHERE preferred_bedspace = :bedspace_id AND id <> :request_id
               AND status IN ('awaiting_deposit', 'pending')
               AND deposit_hold_expires_at > UTC_TIMESTAMP()
             LIMIT 1 FOR UPDATE"
        );
        $activeHold->execute([
            ':bedspace_id' => $bedId,
            ':request_id' => $registrationRequestId,
        ]);
    }
    if ($activeHold->fetchColumn() !== false) {
        $pdo->rollBack();
        bamstay_json(['error' => 'That bedspace is temporarily reserved for another registration application. Choose another available bedspace.'], 409);
    }
    $insert = $pdo->prepare(
        "INSERT INTO tenants (full_name, email, password_hash, must_change_password, temporary_password_expires_at,
         account_activated_at, phone, emergency_contact, room_id, bedspace_id, move_in_date, monthly_rent)
         VALUES (:full_name, :email, :password_hash, 1, :expires_at, UTC_TIMESTAMP(),
         :phone, :emergency_contact, :room_id, :bedspace_id, :move_in_date, :monthly_rent)"
    );
    $insert->execute([
        ':full_name' => $name,
        ':email' => $email,
        ':password_hash' => password_hash($temporaryPassword, PASSWORD_DEFAULT),
        ':expires_at' => $expiresAt,
        ':phone' => $phone,
        ':emergency_contact' => $emergency,
        ':room_id' => $roomId,
        ':bedspace_id' => $bedId,
        ':move_in_date' => $moveInDate,
        ':monthly_rent' => bamstay_money($rentCents),
    ]);
    $tenantId = (int) $pdo->lastInsertId();
    $username = 'tenant' . str_pad((string) $tenantId, 6, '0', STR_PAD_LEFT);
    $userNumber = 'BAM-' . str_pad((string) $tenantId, 6, '0', STR_PAD_LEFT);
    $assignUsername = $pdo->prepare('UPDATE tenants SET username = :username, user_number = :user_number WHERE id = :id');
    $assignUsername->execute([':username' => $username, ':user_number' => $userNumber, ':id' => $tenantId]);
    bamstay_create_tenant_qr_login_credential($pdo, $tenantId);
    if ($registrationRequestId !== null) {
        $review = $pdo->prepare(
            "UPDATE registration_requests
             SET status = 'converted', tenant_id = :tenant_id, reviewed_by = :admin_id, reviewed_at = UTC_TIMESTAMP()
             WHERE id = :id AND status = 'pending'"
        );
        $review->execute([
            ':tenant_id' => $tenantId,
            ':admin_id' => $admin['id'],
            ':id' => $registrationRequestId,
        ]);
        if ($review->rowCount() !== 1) {
            $pdo->rollBack();
            bamstay_json(['error' => 'The registration request could not be marked as converted. No tenant account was created.'], 409);
        }
    }
    $pdo->commit();
    $credentialsEmailSent = bamstay_send_tenant_credentials(
        $email,
        $name,
        $username,
        $userNumber,
        $temporaryPassword,
        (string) $assignedBed['room_name'] . ' · ' . (string) $assignedBed['bed_label'],
        $expiresAt
    );
    bamstay_update_tenant_credentials_email_status($pdo, $tenantId, $credentialsEmailSent);
    $response = [
        'tenant' => [
            'id' => $tenantId,
            'fullName' => $name,
            'email' => $email,
            'username' => $username,
            'userNumber' => $userNumber,
        ],
        'credentialsEmailSent' => $credentialsEmailSent,
    ];
    bamstay_json($response, 201);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('BAMStay tenant creation failed: ' . $exception->getMessage());
    bamstay_json(['error' => 'The tenant account could not be created. Check for an existing email or bed assignment.'], 500);
}
