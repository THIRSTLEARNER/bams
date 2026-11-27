<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/payment_service.php';
bamstay_start_session();
$user = bamstay_require_portal_user(true);
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    bamstay_json(['error' => 'Tenant worksheet submission is no longer required.'], 410);
}

$tenantId = null;
if ($user['role'] === 'tenant' && $user['tenant_id'] !== null) {
    $tenantId = (int) $user['tenant_id'];
} elseif ($user['role'] === 'admin') {
    $tenantId = filter_var($_GET['tenantId'] ?? null, FILTER_VALIDATE_INT);
    if ($tenantId === false || $tenantId < 1) {
        bamstay_json(['error' => 'Choose a valid tenant record.'], 422);
    }
} else {
    bamstay_json(['error' => 'Tenant records are available to the tenant and administrators only.'], 403);
}

$pdo = bamstay_database();
$activeTenantCondition = $user['role'] === 'tenant' ? "AND t.status = 'active'" : '';
$statement = $pdo->prepare(
    "SELECT t.id, t.full_name, t.email, t.username, t.phone, t.emergency_contact, t.user_number,
            t.status AS tenant_status, t.created_at, t.account_activated_at, t.password_changed_at,
            t.move_in_date, t.monthly_rent,
            r.name AS room_name, b.label AS bed_label,
            rr.birth_date AS registration_birth_date, rr.gender AS registration_gender,
            rr.religion AS registration_religion, rr.permanent_address AS registration_address,
            rr.school AS registration_school, rr.course AS registration_course,
            rr.school_year AS registration_school_year, rr.facebook_account AS registration_facebook,
            rr.guardian_name AS registration_guardian_name,
            rr.guardian_birth_date AS registration_guardian_birth_date,
            rr.guardian_phone AS registration_guardian_phone,
            rr.guardian_occupation AS registration_guardian_occupation,
            rr.stay_type AS registration_stay_type,
            rr.document_type AS registration_document_type,
            rr.rules_agreed AS registration_rules_agreed,
            rr.move_in_date AS registration_move_in_date,
            w.birth_date, w.gender, w.religion, w.permanent_address, w.school, w.course,
            w.school_year, w.facebook_account, w.guardian_name, w.guardian_age,
            w.guardian_birth_date, w.guardian_phone, w.guardian_occupation, w.stay_type,
            w.valid_id_submitted, w.barangay_clearance_submitted, w.rules_agreed,
            w.advance_deposit, w.payment_due_day, w.status AS worksheet_status,
            w.review_note, w.submitted_at
     FROM tenants t
     JOIN property_rooms r ON r.id = t.room_id
     JOIN property_bedspaces b ON b.id = t.bedspace_id AND b.room_id = t.room_id
     LEFT JOIN registration_requests rr ON rr.tenant_id = t.id
     LEFT JOIN tenant_worksheets w ON w.tenant_id = t.id
     WHERE t.id = :tenant_id {$activeTenantCondition} LIMIT 1"
);
$statement->execute([':tenant_id' => $tenantId]);
$record = $statement->fetch();
if ($record === false) {
    bamstay_json(['error' => 'The tenant record could not be loaded.'], 404);
}

$registrationDefaults = [
    'birth_date' => $record['registration_birth_date'],
    'gender' => $record['registration_gender'],
    'religion' => $record['registration_religion'],
    'permanent_address' => $record['registration_address'],
    'school' => $record['registration_school'],
    'course' => $record['registration_course'],
    'school_year' => $record['registration_school_year'],
    'facebook_account' => $record['registration_facebook'],
    'guardian_name' => $record['registration_guardian_name'],
    'guardian_birth_date' => $record['registration_guardian_birth_date'],
    'guardian_phone' => $record['registration_guardian_phone'],
    'guardian_occupation' => $record['registration_guardian_occupation'],
    'stay_type' => $record['registration_stay_type'],
    'valid_id_submitted' => is_string($record['registration_document_type']) && trim($record['registration_document_type']) !== '' ? 1 : 0,
    'barangay_clearance_submitted' => is_string($record['registration_document_type']) && trim($record['registration_document_type']) !== '' ? 1 : 0,
    'rules_agreed' => $record['registration_rules_agreed'],
];
$worksheetFields = [
    'birth_date', 'gender', 'religion', 'permanent_address', 'school', 'course',
    'school_year', 'facebook_account', 'guardian_name', 'guardian_age',
    'guardian_birth_date', 'guardian_phone', 'guardian_occupation', 'stay_type',
    'valid_id_submitted', 'barangay_clearance_submitted', 'rules_agreed',
    'advance_deposit', 'payment_due_day', 'worksheet_status', 'review_note', 'submitted_at',
];
$worksheet = [];
foreach ($worksheetFields as $field) {
    $worksheet[$field] = $record[$field] ?? null;
}
foreach ($registrationDefaults as $field => $default) {
    if ($worksheet[$field] === null || $worksheet[$field] === '') {
        $worksheet[$field] = $default;
    }
}
if ($worksheet['guardian_age'] === null && is_string($worksheet['guardian_birth_date']) && $worksheet['guardian_birth_date'] !== '') {
    $guardianBirthDate = new DateTimeImmutable((string) $worksheet['guardian_birth_date']);
    $worksheet['guardian_age'] = $guardianBirthDate->diff(new DateTimeImmutable('today'))->y;
}
if (is_string($worksheet['birth_date']) && $worksheet['birth_date'] !== '') {
    $birthDate = new DateTimeImmutable((string) $worksheet['birth_date']);
    $worksheet['age'] = $birthDate->diff(new DateTimeImmutable('today'))->y;
} else {
    $worksheet['age'] = null;
}
$moveInDate = $record['registration_move_in_date'] ?: $record['move_in_date'];
$moveInDateValue = is_string($moveInDate)
    ? DateTimeImmutable::createFromFormat('!Y-m-d', substr($moveInDate, 0, 10))
    : false;
$worksheet['advance_deposit'] = '1800';
$worksheet['payment_due_day'] = $moveInDateValue !== false
    && $moveInDateValue->format('Y-m-d') === substr((string) $moveInDate, 0, 10)
    ? (int) $moveInDateValue->format('j')
    : null;

$billing = null;
if ($user['role'] === 'admin') {
    try {
        $pdo->beginTransaction();
        if ($record['tenant_status'] === 'active') {
            bamstay_ensure_obligations($pdo, $tenantId, (new DateTimeImmutable('today'))->format('Y-m-d'));
        }
        bamstay_apply_available_credits($pdo, $tenantId);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay admin tenant billing detail initialization failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'The tenant billing details could not be loaded.'], 500);
    }

    $rentalPeriods = [];
    foreach (bamstay_obligation_rows($pdo, $tenantId) as $obligation) {
        $remaining = (int) $obligation['remaining_cents'];
        $paid = (int) $obligation['payment_amount_cents'] + (int) $obligation['credit_amount_cents'];
        $status = $remaining < 1 ? 'Paid' : 'Unpaid';
        $rentalPeriods[] = [
            'billingPeriod' => (string) $obligation['billing_month'],
            'dueDate' => (string) $obligation['due_date'],
            'rentDue' => bamstay_money((int) $obligation['amount_due_cents']),
            'amountPaid' => bamstay_money($paid),
            'remainingBalance' => bamstay_money($remaining),
            'status' => $status,
        ];
    }
    bamstay_json(['rentalPeriods' => $rentalPeriods]);
}

bamstay_json([
    'tenant' => [
        'id' => (int) $record['id'],
        'fullName' => (string) $record['full_name'],
        'email' => (string) $record['email'],
        'phone' => (string) $record['phone'],
        'username' => (string) ($record['username'] ?? ''),
        'userNumber' => (string) $record['user_number'],
        'room' => (string) $record['room_name'] . ' · ' . (string) $record['bed_label'],
        'roomName' => (string) $record['room_name'],
        'bedspace' => (string) $record['bed_label'],
        'moveInDate' => (string) $record['move_in_date'],
        'monthlyRent' => (string) $record['monthly_rent'],
        'emergencyContact' => (string) ($record['emergency_contact'] ?? ''),
        'status' => (string) $record['tenant_status'],
        'createdAt' => (string) $record['created_at'],
        'accountActivatedAt' => $record['account_activated_at'],
        'passwordChangedAt' => $record['password_changed_at'],
    ],
    'worksheet' => $worksheet,
    'billing' => $billing,
]);
