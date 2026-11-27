<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/payment_service.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/notifications.php';
require_once dirname(__DIR__) . '/data/site.php';

bamstay_start_session();
$user = bamstay_require_portal_user(true);
$pdo = bamstay_database();
$today = (new DateTimeImmutable('today'))->format('Y-m-d');

function payment_event(PDO $pdo, string $paymentId, int $actorId, string $action, ?array $before, ?array $after): void
{
    $statement = $pdo->prepare(
        'INSERT INTO payment_events (payment_id, actor_id, action, before_state, after_state) VALUES (:payment_id, :actor_id, :action, :before_state, :after_state)'
    );
    $statement->execute([
        ':payment_id' => $paymentId,
        ':actor_id' => $actorId,
        ':action' => $action,
        ':before_state' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
        ':after_state' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
    ]);
}

function payment_snapshot(array $row): array
{
    return [
        'amountReceived' => (string) $row['amount_received'],
        'paymentMethod' => (string) $row['payment_method'],
        'referenceNumber' => $row['reference_number'],
        'paymentDate' => (string) $row['payment_date'],
        'status' => (string) $row['status'],
    ];
}

function payment_record(PDO $pdo, string $paymentId, ?int $tenantId, bool $lock = false): array|false
{
    $query = "SELECT p.*, o.tenant_id, o.billing_month, o.amount_due, o.late_fee, o.due_date,
                t.full_name, t.email, t.room_id, t.bedspace_id, t.move_in_date, creator.email AS creator_email
              FROM payments p
              JOIN rental_obligations o ON o.id = p.obligation_id
              JOIN tenants t ON t.id = o.tenant_id
              JOIN admin_users creator ON creator.id = p.created_by
              WHERE p.id = :payment_id";
    if ($tenantId !== null) {
        $query .= ' AND o.tenant_id = :tenant_id';
    }
    if ($lock) {
        $query .= ' FOR UPDATE';
    }
    $statement = $pdo->prepare($query);
    $parameters = [':payment_id' => $paymentId];
    if ($tenantId !== null) {
        $parameters[':tenant_id'] = $tenantId;
    }
    $statement->execute($parameters);
    return $statement->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $operation = $_GET['op'] ?? 'list';
    if ($operation === 'quote') {
        $tenantId = $user['role'] === 'admin'
            ? filter_var($_GET['tenantId'] ?? null, FILTER_VALIDATE_INT)
            : $user['tenant_id'];
        $month = is_string($_GET['month'] ?? null) ? $_GET['month'] : '';
        if (!$tenantId || bamstay_month_start($month) === null) {
            bamstay_json(['error' => 'Choose an active tenant and a valid billing month.'], 422);
        }
        $tenantQuery = $pdo->prepare("SELECT id, monthly_rent, move_in_date FROM tenants WHERE id = :id AND status = 'active'");
        $tenantQuery->execute([':id' => $tenantId]);
        $tenant = $tenantQuery->fetch();
        if ($tenant === false) {
            bamstay_json(['error' => 'That tenant account is inactive or no longer exists.'], 404);
        }
        $periodStart = bamstay_rental_period_start((string) $tenant['move_in_date'], $month);
        $moveInMonth = substr((string) $tenant['move_in_date'], 0, 7);
        if ($periodStart === null || $month < $moveInMonth) {
            bamstay_json(['error' => 'Choose a rental period on or after the tenant’s move-in date.'], 422);
        }
        try {
            $pdo->beginTransaction();
            bamstay_ensure_obligations($pdo, (int) $tenantId, $periodStart);
            bamstay_apply_available_credits($pdo, (int) $tenantId);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BAMStay payment quote initialization failed: ' . $exception->getMessage());
            bamstay_json(['error' => 'The selected rental period could not be calculated.'], 500);
        }
        $obligationQuery = $pdo->prepare(
            'SELECT id, amount_due, late_fee, due_date FROM rental_obligations
             WHERE tenant_id = :tenant_id AND billing_month = :billing_month'
        );
        $obligationQuery->execute([':tenant_id' => $tenantId, ':billing_month' => $periodStart]);
        $obligation = $obligationQuery->fetch();
        if ($obligation === false) {
            throw new RuntimeException('The selected rental period was not initialized.');
        }
        $obligationTotals = bamstay_obligation_totals(
            $pdo,
            (int) $obligation['id'],
            (string) $obligation['due_date'],
            $today
        );
        $obligationRows = bamstay_obligation_rows($pdo, (int) $tenantId);
        $previousBalance = 0;
        $hasOverduePreviousBalance = false;
        $hasPartiallyPaidPreviousBalance = false;
        $suggestedPeriod = $periodStart;
        foreach ($obligationRows as $row) {
            if ((string) $row['billing_month'] < $periodStart) {
                $previousBalance += (int) $row['remaining_cents'];
                $hasOverduePreviousBalance = $hasOverduePreviousBalance
                    || ((int) $row['remaining_cents'] > 0 && (string) $row['due_date'] < $today);
                $hasPartiallyPaidPreviousBalance = $hasPartiallyPaidPreviousBalance
                    || (
                        (int) $row['remaining_cents'] > 0
                        && (int) $row['payment_amount_cents'] + (int) $row['credit_amount_cents'] > 0
                    );
            }
            if ($suggestedPeriod === $periodStart && (int) $row['remaining_cents'] > 0) {
                $suggestedPeriod = (string) $row['billing_month'];
            }
        }
        if ($obligationTotals['status'] === 'Fully Paid') {
            $nextPeriod = bamstay_next_rental_period_start((string) $tenant['move_in_date'], $periodStart);
            if ($suggestedPeriod === $periodStart) {
                $suggestedPeriod = $nextPeriod;
            }
        }
        $rentDue = bamstay_parse_amount((string) $obligation['amount_due']) ?? 0;
        $lateFee = 0;
        $submissionQuery = $pdo->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM payment_submissions
             WHERE tenant_id = :tenant_id AND billing_month = :billing_month AND status = 'pending'"
        );
        $submissionQuery->execute([':tenant_id' => $tenantId, ':billing_month' => $periodStart]);
        $pendingSubmissions = bamstay_parse_amount((string) $submissionQuery->fetchColumn()) ?? 0;
        $totalDue = $previousBalance + $rentDue + $lateFee;
        $remainingBalance = $previousBalance + (int) $obligationTotals['remaining'];
        $quoteStatus = $remainingBalance === 0
            ? 'Fully Paid'
            : ($hasOverduePreviousBalance || $obligationTotals['status'] === 'Overdue'
                ? 'Overdue'
                : ($obligationTotals['status'] === 'Partially Paid' || $hasPartiallyPaidPreviousBalance
                    ? 'Partially Paid'
                    : 'Unpaid'));
        bamstay_json([
            'tenantId' => $tenantId,
            'billingMonth' => $periodStart,
            'suggestedBillingMonth' => substr($suggestedPeriod, 0, 7),
            'suggestedBillingDate' => $suggestedPeriod,
            'earliestBillingMonth' => $moveInMonth,
            'rentDue' => bamstay_money($rentDue),
            'lateFee' => bamstay_money($lateFee),
            'dueDate' => $obligation['due_date'],
            'previousBalance' => bamstay_money($previousBalance),
            'confirmedPayments' => bamstay_money((int) $obligationTotals['confirmed']),
            'creditApplied' => bamstay_money((int) $obligationTotals['creditApplied']),
            'pendingPayments' => bamstay_money((int) $obligationTotals['pending']),
            'pendingSubmissions' => bamstay_money($pendingSubmissions),
            'remainingBalance' => bamstay_money($remainingBalance),
            'totalDue' => bamstay_money($totalDue),
            'status' => $quoteStatus,
            'periodStatus' => $obligationTotals['status'],
            'availableToRecord' => bamstay_money($previousBalance + (int) $obligationTotals['remaining']),
        ]);
    }
    if ($operation === 'submissions') {
        $conditions = [];
        $parameters = [];
        if ($user['role'] === 'tenant') {
            $conditions[] = 's.tenant_id = :tenant_id';
            $parameters[':tenant_id'] = $user['tenant_id'];
        }
        $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        if ($status !== '' && !in_array($status, ['pending', 'accepted', 'declined'], true)) {
            bamstay_json(['error' => 'Choose a valid submission status.'], 422);
        }
        if ($status !== '') {
            $conditions[] = 's.status = :status';
            $parameters[':status'] = $status;
        }
        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $statement = $pdo->prepare(
            "SELECT s.id, s.tenant_id, s.billing_month, s.amount, s.payment_method, s.reference_number,
                    s.payment_date, s.status, s.reviewed_at, s.review_note, s.created_at,
                    s.reviewed_by, t.full_name, t.room_id, t.bedspace_id, t.profile_photo_path, reviewer.email AS reviewer_email
             FROM payment_submissions s
             JOIN tenants t ON t.id = s.tenant_id
             LEFT JOIN admin_users reviewer ON reviewer.id = s.reviewed_by
             {$where}
             ORDER BY s.created_at DESC LIMIT 300"
        );
        $statement->execute($parameters);
        $submissions = array_map(static fn (array $row): array => [
            'id' => $row['id'],
            'tenantId' => (int) $row['tenant_id'],
            'tenantName' => $row['full_name'],
            'profilePhotoUrl' => $user['role'] === 'admin'
                ? bamstay_admin_profile_photo_url($row['profile_photo_path'] ?? null, (int) $row['tenant_id'])
                : null,
            'roomId' => $row['room_id'],
            'bedspaceId' => $row['bedspace_id'],
            'billingMonth' => $row['billing_month'],
            'amount' => (string) $row['amount'],
            'paymentMethod' => $row['payment_method'],
            'referenceNumber' => $row['reference_number'],
            'paymentDate' => $row['payment_date'],
            'status' => ucfirst($row['status']),
            'createdAt' => $row['created_at'],
            'reviewedAt' => $row['reviewed_at'],
            'reviewedBy' => $row['reviewer_email'],
            'reviewNote' => $row['review_note'],
        ], $statement->fetchAll());
        bamstay_json(['submissions' => $submissions]);
    }
    if ($operation === 'report') {
        if ($user['role'] !== 'admin') {
            bamstay_json(['error' => 'Reports are available to administrators only.'], 403);
        }
        $fromMonth = is_string($_GET['from'] ?? null) ? bamstay_month_start($_GET['from']) : null;
        $toMonth = is_string($_GET['to'] ?? null) ? bamstay_month_start($_GET['to']) : null;
        if ($fromMonth === null || $toMonth === null || $fromMonth > $toMonth) {
            bamstay_json(['error' => 'Choose a valid date range with the start month no later than the end month.'], 422);
        }
        $rangeStart = new DateTimeImmutable($fromMonth);
        $rangeEnd = new DateTimeImmutable($toMonth);
        if ($rangeEnd->diff($rangeStart)->y * 12 + $rangeEnd->diff($rangeStart)->m > 35) {
            bamstay_json(['error' => 'Report date ranges may not exceed 36 months.'], 422);
        }
        try {
            $pdo->beginTransaction();
            bamstay_ensure_obligations($pdo, null, $today);
            $tenantIds = $pdo->query("SELECT id FROM tenants WHERE status = 'active' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tenantIds as $tenantId) {
                bamstay_apply_available_credits($pdo, (int) $tenantId);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BAMStay report billing initialization failed: ' . $exception->getMessage());
            bamstay_json(['error' => 'The report billing data could not be initialized.'], 500);
        }
        $rangeEndExclusive = $rangeEnd->modify('first day of next month')->format('Y-m-d');
        $monthlyByKey = [];
        $totals = ['expected' => 0, 'collected' => 0, 'pending' => 0, 'overdue' => 0];
        $counts = ['paid' => 0, 'pending' => 0, 'overdue' => 0, 'partial' => 0];
        foreach (bamstay_obligation_rows($pdo) as $row) {
            $period = (string) $row['billing_month'];
            if ($period > $today) {
                continue;
            }
            if ($period < $fromMonth || $period >= $rangeEndExclusive) {
                continue;
            }
            $monthKey = substr($period, 0, 7);
            if (!isset($monthlyByKey[$monthKey])) {
                $monthlyByKey[$monthKey] = [
                    'expected' => 0,
                    'collected' => 0,
                    'pending' => 0,
                    'overdue' => 0,
                ];
            }
            $due = (int) $row['amount_due_cents'] + (int) $row['late_fee_cents'];
            $remaining = (int) $row['remaining_cents'];
            $applied = (int) $row['payment_amount_cents'] + (int) $row['credit_amount_cents'];
            $monthlyByKey[$monthKey]['expected'] += $due;
            $monthlyByKey[$monthKey]['collected'] += (int) $row['payment_amount_cents'];
            if ($remaining > 0 && (string) $row['due_date'] < $today) {
                $monthlyByKey[$monthKey]['overdue'] += $remaining;
            } elseif ($remaining > 0) {
                $monthlyByKey[$monthKey]['pending'] += $remaining;
            }
            if ($remaining === 0) {
                $counts['paid']++;
            } elseif ((string) $row['due_date'] < $today) {
                $counts['overdue']++;
            } elseif ($applied > 0) {
                $counts['partial']++;
            } else {
                $counts['pending']++;
            }
        }
        ksort($monthlyByKey);
        $monthly = [];
        foreach ($monthlyByKey as $monthKey => $amounts) {
            $totals['expected'] += $amounts['expected'];
            $totals['collected'] += $amounts['collected'];
            $totals['pending'] += $amounts['pending'];
            $totals['overdue'] += $amounts['overdue'];
            $monthly[] = [
                'month' => $monthKey . '-01',
                'expected' => bamstay_money($amounts['expected']),
                'collected' => bamstay_money($amounts['collected']),
                'pending' => bamstay_money($amounts['pending']),
                'overdue' => bamstay_money($amounts['overdue']),
                'collectionRate' => $amounts['expected'] > 0 ? round($amounts['collected'] / $amounts['expected'] * 100, 1) : 0,
            ];
        }
        $activeTenants = (int) $pdo->query("SELECT COUNT(*) FROM tenants WHERE status = 'active'")->fetchColumn();
        $totalBeds = 0;
        foreach ($rooms as $room) {
            $totalBeds += count($room['bedspaces']);
        }
        $summary = bamstay_payment_summary($pdo);
        bamstay_json([
            'monthly' => $monthly,
            'totals' => [
                'expected' => bamstay_money($totals['expected']),
                'collected' => bamstay_money($totals['collected']),
                'pending' => bamstay_money($totals['pending']),
                'overdue' => bamstay_money($totals['overdue']),
                'collectionRate' => $totals['expected'] > 0 ? round($totals['collected'] / $totals['expected'] * 100, 1) : 0,
            ],
            'obligations' => $counts,
            'occupancy' => ['activeTenants' => $activeTenants, 'totalBeds' => $totalBeds, 'rate' => $totalBeds > 0 ? round($activeTenants / $totalBeds * 100, 1) : 0],
            'summary' => $summary,
        ]);
    }
    if ($operation === 'balances') {
        if ($user['role'] !== 'admin') {
            bamstay_json(['error' => 'Tenant balances are available to administrators only.'], 403);
        }
        try {
            $pdo->beginTransaction();
            bamstay_ensure_obligations($pdo);
            $tenantIds = $pdo->query("SELECT id FROM tenants WHERE status = 'active' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tenantIds as $tenantId) {
                bamstay_apply_available_credits($pdo, (int) $tenantId);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BAMStay tenant balance initialization failed: ' . $exception->getMessage());
            bamstay_json(['error' => 'Tenant balances could not be loaded.'], 500);
        }
        $tenants = $pdo->query(
            "SELECT id, full_name, email, room_id, bedspace_id, move_in_date, profile_photo_path, status
             FROM tenants
             WHERE status = 'active' OR id IN (SELECT DISTINCT tenant_id FROM rental_obligations)
             ORDER BY full_name, id"
        )->fetchAll();
        $obligationsByTenant = [];
        foreach (bamstay_obligation_rows($pdo) as $row) {
            $obligationsByTenant[(int) $row['tenant_id']][] = $row;
        }
        $balances = [];
        foreach ($tenants as $tenant) {
            $tenantRows = array_values(array_filter(
                $obligationsByTenant[(int) $tenant['id']] ?? [],
                static fn (array $row): bool => (string) $row['billing_month'] <= $today
            ));
            $totalRemaining = 0;
            foreach ($tenantRows as $row) {
                $totalRemaining += (int) $row['remaining_cents'];
            }
            if ((string) $tenant['status'] !== 'active' && $totalRemaining === 0) {
                continue;
            }

            $periodStart = bamstay_rental_period_start_for_date((string) $tenant['move_in_date'], $today);
            $previousBalance = 0;
            $current = null;
            $hasOverduePreviousBalance = false;
            foreach ($tenantRows as $row) {
                if ((string) $row['billing_month'] < $periodStart) {
                    $previousBalance += (int) $row['remaining_cents'];
                    $hasOverduePreviousBalance = $hasOverduePreviousBalance
                        || ((int) $row['remaining_cents'] > 0 && (string) $row['due_date'] < $today);
                } elseif ((string) $row['billing_month'] === $periodStart) {
                    $current = $row;
                }
            }
            if ($current === null) {
                foreach (array_reverse($tenantRows) as $row) {
                    if ((int) $row['remaining_cents'] > 0) {
                        $current = $row;
                        break;
                    }
                }
                if ($current === null && $tenantRows !== []) {
                    $current = $tenantRows[array_key_last($tenantRows)];
                }
                $previousBalance = 0;
                $hasOverduePreviousBalance = false;
                if ($current !== null) {
                    foreach ($tenantRows as $row) {
                        if ((string) $row['billing_month'] < (string) $current['billing_month']) {
                            $previousBalance += (int) $row['remaining_cents'];
                            $hasOverduePreviousBalance = $hasOverduePreviousBalance
                                || ((int) $row['remaining_cents'] > 0 && (string) $row['due_date'] < $today);
                        }
                    }
                }
            }
            if ($current === null) {
                if ((string) $tenant['status'] !== 'active') {
                    continue;
                }
                $balances[] = [
                    'tenantId' => (int) $tenant['id'],
                    'tenantName' => $tenant['full_name'],
                    'tenantEmail' => $tenant['email'],
                    'profilePhotoUrl' => bamstay_admin_profile_photo_url($tenant['profile_photo_path'] ?? null, (int) $tenant['id']),
                    'roomId' => $tenant['room_id'],
                    'bedspaceId' => $tenant['bedspace_id'],
                    'billingPeriod' => $periodStart,
                    'dueDate' => $periodStart,
                    'rentDue' => '0.00',
                    'previousBalance' => '0.00',
                    'lateFee' => '0.00',
                    'totalDue' => '0.00',
                    'amountPaid' => '0.00',
                    'remainingBalance' => '0.00',
                    'creditBalance' => bamstay_money(bamstay_tenant_credit_balance($pdo, (int) $tenant['id'])),
                    'status' => 'Fully Paid',
                    'tenantStatus' => (string) $tenant['status'],
                ];
                continue;
            }
            $rentDue = (int) $current['amount_due_cents'];
            $lateFee = 0;
            $paid = (int) $current['payment_amount_cents'] + (int) $current['credit_amount_cents'];
            $remaining = $previousBalance + (int) $current['remaining_cents'];
            $status = $remaining === 0
                ? 'Fully Paid'
                : ($hasOverduePreviousBalance || (string) $current['due_date'] < $today
                    ? 'Overdue'
                    : ($paid > 0 ? 'Partially Paid' : 'Unpaid'));
            $balances[] = [
                'tenantId' => (int) $tenant['id'],
                'tenantName' => $tenant['full_name'],
                'tenantEmail' => $tenant['email'],
                'profilePhotoUrl' => bamstay_admin_profile_photo_url($tenant['profile_photo_path'] ?? null, (int) $tenant['id']),
                'roomId' => $tenant['room_id'],
                'bedspaceId' => $tenant['bedspace_id'],
                'billingPeriod' => (string) $current['billing_month'],
                'dueDate' => (string) $current['due_date'],
                'rentDue' => bamstay_money($rentDue),
                'previousBalance' => bamstay_money($previousBalance),
                'lateFee' => bamstay_money($lateFee),
                'totalDue' => bamstay_money($previousBalance + $rentDue + $lateFee),
                'amountPaid' => bamstay_money($paid),
                'remainingBalance' => bamstay_money($remaining),
                'creditBalance' => bamstay_money(bamstay_tenant_credit_balance($pdo, (int) $tenant['id'])),
                'status' => $status,
                'tenantStatus' => (string) $tenant['status'],
            ];
        }
        bamstay_json(['balances' => $balances]);
    }

    if ($operation === 'receipt') {
        $id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
        if (!preg_match('/^[a-f0-9-]{36}$/iD', $id)) {
            bamstay_json(['error' => 'Invalid receipt identifier.'], 400);
        }
        $receipt = payment_record($pdo, $id, $user['role'] === 'tenant' ? $user['tenant_id'] : null);
        if ($receipt === false) {
            bamstay_json(['error' => 'Payment receipt was not found.'], 404);
        }
        $totals = bamstay_obligation_totals($pdo, (int) $receipt['obligation_id'], (string) $receipt['due_date'], $today);
        $rentDue = $receipt['rent_due_snapshot'] ?? $receipt['amount_due'];
        $lateFee = $receipt['late_fee_snapshot'] ?? $receipt['late_fee'];
        $previousBalance = $receipt['previous_balance_snapshot'] ?? '0.00';
        $totalDue = $receipt['total_due_snapshot']
            ?? bamstay_money((bamstay_parse_amount((string) $rentDue) ?? 0)
                + (bamstay_parse_amount((string) $lateFee) ?? 0));
        $paidBefore = $receipt['paid_before_snapshot'] ?? '0.00';
        $remainingBalance = $receipt['remaining_balance_snapshot'] ?? bamstay_money((int) $totals['remaining']);
        $coverageEnd = $receipt['coverage_end'] ?? $receipt['due_date'];
        bamstay_json([
            'receipt' => [
                'id' => $receipt['id'],
                'receiptNumber' => $receipt['receipt_number'],
                'tenantName' => $receipt['full_name'],
                'roomId' => $receipt['room_id'],
                'bedspaceId' => $receipt['bedspace_id'],
                'moveInDate' => $receipt['move_in_date'],
                'billingMonth' => $receipt['billing_month'],
                'coverageEnd' => $coverageEnd,
                'rentDue' => (string) $rentDue,
                'previousBalance' => (string) $previousBalance,
                'lateFee' => (string) $lateFee,
                'totalDue' => (string) $totalDue,
                'paidBefore' => (string) $paidBefore,
                'amountReceived' => (string) $receipt['amount_received'],
                'paymentMethod' => $receipt['payment_method'],
                'referenceNumber' => $receipt['reference_number'],
                'paymentDate' => $receipt['payment_date'],
                'dueDate' => $coverageEnd,
                'remainingBalance' => (string) $remainingBalance,
                'status' => match ($receipt['status']) {
                    'pending' => 'Pending',
                    'reversed' => 'Reversed',
                    'void' => 'Void',
                    default => $receipt['payment_status_snapshot'] ?? $totals['status'],
                },
                'createdAt' => $receipt['created_at'],
                'processedBy' => $receipt['creator_email'],
            ],
        ]);
    }
    if ($operation === 'history') {
        if ($user['role'] !== 'admin') {
            bamstay_json(['error' => 'Change history is available to administrators only.'], 403);
        }
        $paymentId = is_string($_GET['paymentId'] ?? null) ? trim($_GET['paymentId']) : '';
        if ($paymentId !== '' && !preg_match('/^[a-f0-9-]{36}$/iD', $paymentId)) {
            bamstay_json(['error' => 'Invalid payment identifier.'], 400);
        }
        $limit = filter_var($_GET['limit'] ?? 100, FILTER_VALIDATE_INT, ['options' => ['default' => 100, 'min_range' => 1, 'max_range' => 300]]);
        $parameters = [];
        $where = '';
        if ($paymentId !== '') {
            $where = 'WHERE e.payment_id = :payment_id';
            $parameters[':payment_id'] = $paymentId;
        }
        $statement = $pdo->prepare(
            "SELECT e.id, e.payment_id, e.action, e.before_state, e.after_state, e.created_at,
                    a.email AS actor_email,
                    p.receipt_number, p.amount_received, p.payment_method, p.reference_number, p.payment_date, p.status AS payment_status,
                    t.full_name, t.room_id, t.bedspace_id, o.billing_month
             FROM payment_events e
             JOIN admin_users a ON a.id = e.actor_id
             JOIN payments p ON p.id = e.payment_id
             JOIN rental_obligations o ON o.id = p.obligation_id
             JOIN tenants t ON t.id = o.tenant_id
             {$where}
             ORDER BY e.created_at DESC, e.id DESC
             LIMIT {$limit}"
        );
        $statement->execute($parameters);
        $events = array_map(static function (array $row): array {
            $before = null;
            $after = null;
            if (is_string($row['before_state']) && $row['before_state'] !== '') {
                $decoded = json_decode($row['before_state'], true);
                $before = is_array($decoded) ? $decoded : null;
            }
            if (is_string($row['after_state']) && $row['after_state'] !== '') {
                $decoded = json_decode($row['after_state'], true);
                $after = is_array($decoded) ? $decoded : null;
            }
            $reason = null;
            if (is_array($after) && is_string($after['reason'] ?? null) && trim($after['reason']) !== '') {
                $reason = trim($after['reason']);
            } elseif (is_array($before) && is_string($before['reason'] ?? null) && trim($before['reason']) !== '') {
                $reason = trim($before['reason']);
            }
            $action = match ($row['action']) {
                'created' => 'Created',
                'edited' => 'Edited',
                'confirmed' => 'Verified',
                'reversed' => 'Reversed',
                'voided' => 'Voided',
                default => ucfirst((string) $row['action']),
            };
            return [
                'id' => (int) $row['id'],
                'paymentId' => $row['payment_id'],
                'receiptNumber' => $row['receipt_number'],
                'tenantName' => $row['full_name'],
                'roomId' => $row['room_id'],
                'bedspaceId' => $row['bedspace_id'],
                'billingMonth' => $row['billing_month'],
                'paymentDate' => $row['payment_date'],
                'amountReceived' => (string) $row['amount_received'],
                'paymentMethod' => $row['payment_method'],
                'referenceNumber' => $row['reference_number'],
                'paymentStatus' => $row['payment_status'],
                'action' => $action,
                'actionKey' => $row['action'],
                'actorEmail' => $row['actor_email'],
                'reason' => $reason,
                'before' => $before,
                'after' => $after,
                'createdAt' => $row['created_at'],
            ];
        }, $statement->fetchAll());
        bamstay_json(['events' => $events]);
    }
    if ($operation !== 'list') {
        bamstay_json(['error' => 'Unknown payment operation.'], 400);
    }

    if ($user['role'] === 'tenant') {
        try {
            $pdo->beginTransaction();
            bamstay_ensure_obligations($pdo, (int) $user['tenant_id'], $today);
            bamstay_apply_available_credits($pdo, (int) $user['tenant_id']);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BAMStay tenant billing initialization failed: ' . $exception->getMessage());
            bamstay_json(['error' => 'Your billing information could not be initialized.'], 500);
        }
    } else {
        try {
            $pdo->beginTransaction();
            bamstay_ensure_obligations($pdo, null, $today);
            $tenantIds = $pdo->query("SELECT id FROM tenants WHERE status = 'active' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tenantIds as $tenantId) {
                bamstay_apply_available_credits($pdo, (int) $tenantId);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BAMStay payment list initialization failed: ' . $exception->getMessage());
        }
    }

    $conditions = [];
    $parameters = [];
    if ($user['role'] === 'tenant') {
        $conditions[] = 'o.tenant_id = :tenant_id';
        $parameters[':tenant_id'] = $user['tenant_id'];
    }
    $search = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
    if ($search !== '') {
        $conditions[] = "(t.full_name LIKE :query OR p.receipt_number LIKE :query_receipt OR p.reference_number LIKE :query_reference OR DATE_FORMAT(o.billing_month, '%Y-%m') LIKE :query_month)";
        $parameters[':query'] = '%' . $search . '%';
        $parameters[':query_receipt'] = '%' . $search . '%';
        $parameters[':query_reference'] = '%' . $search . '%';
        $parameters[':query_month'] = '%' . $search . '%';
    }
    $month = is_string($_GET['month'] ?? null) ? $_GET['month'] : '';
    if ($month !== '') {
        $monthStart = bamstay_month_start($month);
        if ($monthStart === null) {
            bamstay_json(['error' => 'Choose a valid billing month.'], 422);
        }
        $nextMonth = (new DateTimeImmutable($monthStart))->modify('first day of next month')->format('Y-m-d');
        $conditions[] = 'o.billing_month >= :billing_month_start AND o.billing_month < :billing_month_end';
        $parameters[':billing_month_start'] = $monthStart;
        $parameters[':billing_month_end'] = $nextMonth;
    }
    $method = is_string($_GET['method'] ?? null) ? $_GET['method'] : '';
    if ($method !== '') {
        if (!in_array($method, ['Cash', 'GCash', 'Maya', 'Bank Transfer', 'Other'], true)) {
            bamstay_json(['error' => 'Choose a valid payment method.'], 422);
        }
        $conditions[] = 'p.payment_method = :method';
        $parameters[':method'] = $method;
    }
    $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
    $query = "SELECT p.id, p.receipt_number, p.amount_received, p.payment_method, p.reference_number,
                    p.payment_date, p.status AS payment_status, p.created_at, p.coverage_end,
                    p.rent_due_snapshot, p.previous_balance_snapshot, p.late_fee_snapshot,
                    p.total_due_snapshot, p.paid_before_snapshot, p.remaining_balance_snapshot,
                    p.payment_status_snapshot,
                    o.id AS obligation_id, o.billing_month, o.amount_due, o.late_fee, o.due_date,
                    t.id AS tenant_id, t.full_name, t.room_id, t.bedspace_id, t.profile_photo_path
             FROM payments p
             JOIN rental_obligations o ON o.id = p.obligation_id
             JOIN tenants t ON t.id = o.tenant_id
             {$where}
             ORDER BY p.created_at DESC LIMIT 500";
    $statement = $pdo->prepare($query);
    $statement->execute($parameters);
    $obligationRows = bamstay_obligation_rows(
        $pdo,
        $user['role'] === 'tenant' ? (int) $user['tenant_id'] : null
    );
    $obligationsById = [];
    foreach ($obligationRows as $obligationRow) {
        $obligationsById[(int) $obligationRow['id']] = $obligationRow;
    }
    $records = [];
    foreach ($statement->fetchAll() as $row) {
        $obligation = $obligationsById[(int) $row['obligation_id']] ?? null;
        $balance = $obligation === null ? 0 : (int) $obligation['remaining_cents'];
        $obligationStatus = $obligation === null
            ? 'Unpaid'
            : ($balance === 0
                ? 'Fully Paid'
                : ((string) $row['due_date'] < $today
                    ? 'Overdue'
                    : ((int) $obligation['payment_amount_cents'] + (int) $obligation['credit_amount_cents'] > 0
                        ? 'Partially Paid'
                        : 'Unpaid')));
        $paymentStatus = (string) $row['payment_status'];
        $displayStatus = match ($paymentStatus) {
            'pending' => 'Pending',
            'reversed' => 'Reversed',
            'void' => 'Void',
            default => $row['payment_status_snapshot'] ?? $obligationStatus,
        };
        $rentDue = $row['rent_due_snapshot']
            ?? bamstay_money((bamstay_parse_amount((string) $row['amount_due']) ?? 0));
        $previousBalance = $row['previous_balance_snapshot'] ?? '0.00';
        $lateFee = $row['late_fee_snapshot'] ?? $row['late_fee'];
        $amountDue = $row['total_due_snapshot']
            ?? bamstay_money((bamstay_parse_amount((string) $rentDue) ?? 0)
                + (bamstay_parse_amount((string) $previousBalance) ?? 0)
                + (bamstay_parse_amount((string) $lateFee) ?? 0));
        $records[] = [
            'id' => $row['id'],
            'obligationId' => (int) $row['obligation_id'],
            'receiptNumber' => $row['receipt_number'],
            'tenantId' => (int) $row['tenant_id'],
            'tenantName' => $row['full_name'],
            'profilePhotoUrl' => $user['role'] === 'admin'
                ? bamstay_admin_profile_photo_url($row['profile_photo_path'] ?? null, (int) $row['tenant_id'])
                : null,
            'roomId' => $row['room_id'],
            'bedspaceId' => $row['bedspace_id'],
            'billingMonth' => $row['billing_month'],
            'coverageEnd' => $row['coverage_end'] ?? $row['due_date'],
            'rentDue' => $rentDue,
            'previousBalance' => (string) $previousBalance,
            'lateFee' => (string) $lateFee,
            'amountDue' => $amountDue,
            'amountReceived' => (string) $row['amount_received'],
            'remainingBalance' => $row['remaining_balance_snapshot'] ?? bamstay_money($balance),
            'paymentMethod' => $row['payment_method'],
            'referenceNumber' => $row['reference_number'],
            'paymentDate' => $row['payment_date'],
            'dueDate' => $row['coverage_end'] ?? $row['due_date'],
            'status' => ucfirst($paymentStatus),
            'obligationStatus' => $obligationStatus,
            'displayStatus' => $displayStatus,
            'createdAt' => $row['created_at'],
            'pendingTotal' => bamstay_money($obligation === null ? 0 : (int) $obligation['pending_amount_cents']),
            'canVerify' => $user['role'] === 'admin' && $paymentStatus === 'pending',
            'canReverse' => $user['role'] === 'admin' && $paymentStatus === 'confirmed',
            'canVoid' => $user['role'] === 'admin' && $paymentStatus === 'pending',
            'canEdit' => $user['role'] === 'admin' && $paymentStatus === 'pending',
        ];
    }

    $paidOrPendingObligationIds = [];
    foreach ($records as $record) {
        if (isset($record['obligationId'])) {
            $paidOrPendingObligationIds[(int) $record['obligationId']] = true;
        }
    }
    $tenantMap = [];
    $tenantQuerySql = "SELECT id, full_name, room_id, bedspace_id, profile_photo_path, status FROM tenants";
    $tenantParams = [];
    if ($user['role'] === 'tenant') {
        $tenantQuerySql .= " WHERE id = :tenant_id";
        $tenantParams[':tenant_id'] = $user['tenant_id'];
    }
    $tenantStmt = $pdo->prepare($tenantQuerySql);
    $tenantStmt->execute($tenantParams);
    foreach ($tenantStmt->fetchAll() as $tenantRow) {
        $tenantMap[(int) $tenantRow['id']] = $tenantRow;
    }

    foreach ($obligationRows as $obRow) {
        $obId = (int) $obRow['id'];
        $remaining = (int) $obRow['remaining_cents'];
        if ($remaining <= 0) continue;
        if (isset($paidOrPendingObligationIds[$obId])) continue;

        $tenantId = (int) $obRow['tenant_id'];
        $tenant = $tenantMap[$tenantId] ?? null;
        if ($tenant === null) continue;
        if ($user['role'] === 'tenant' && $tenantId !== (int) $user['tenant_id']) continue;

        $billingMonth = (string) $obRow['billing_month'];
        if ($billingMonth > $today) continue;
        if ($month !== '') {
            $monthStartFilter = bamstay_month_start($month);
            $nextMonthFilter = (new DateTimeImmutable($monthStartFilter))->modify('first day of next month')->format('Y-m-d');
            if ($billingMonth < $monthStartFilter || $billingMonth >= $nextMonthFilter) continue;
        }
        if ($method !== '') continue;
        if ($search !== '') {
            $haystack = strtolower(($tenant['full_name'] ?? '') . ' ' . $billingMonth . ' ' . ($tenant['room_id'] ?? '') . ' ' . ($tenant['bedspace_id'] ?? ''));
            if (strpos($haystack, strtolower($search)) === false) continue;
        }

        $status = ($remaining === 0)
            ? 'Fully Paid'
            : ((string) $obRow['due_date'] < $today
                ? 'Overdue'
                : (((int) $obRow['payment_amount_cents'] + (int) $obRow['credit_amount_cents'] > 0) ? 'Partially Paid' : 'Unpaid'));

        $records[] = [
            'id' => 'obligation-' . $obId,
            'obligationId' => $obId,
            'receiptNumber' => '—',
            'tenantId' => $tenantId,
            'tenantName' => $tenant['full_name'],
            'profilePhotoUrl' => $user['role'] === 'admin'
                ? bamstay_admin_profile_photo_url($tenant['profile_photo_path'] ?? null, $tenantId)
                : null,
            'roomId' => $tenant['room_id'],
            'bedspaceId' => $tenant['bedspace_id'],
            'billingMonth' => $billingMonth,
            'coverageEnd' => $obRow['due_date'],
            'rentDue' => (string) $obRow['amount_due'],
            'previousBalance' => '0.00',
            'lateFee' => (string) $obRow['late_fee'],
            'amountDue' => (string) $obRow['amount_due'],
            'amountReceived' => '0.00',
            'remainingBalance' => bamstay_money($remaining),
            'paymentMethod' => '—',
            'referenceNumber' => '',
            'paymentDate' => '',
            'dueDate' => $obRow['due_date'],
            'status' => $status,
            'obligationStatus' => $status,
            'displayStatus' => $status,
            'createdAt' => $billingMonth . ' 00:00:00',
            'pendingTotal' => bamstay_money((int) $obRow['pending_amount_cents']),
            'canVerify' => false,
            'canReverse' => false,
            'canVoid' => false,
            'canEdit' => false,
            'isObligation' => true,
        ];
    }

    $filterStatus = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
    // Accept the shorter labels used by the UI as aliases for displayStatus values.
    $statusAliases = ['Paid' => 'Fully Paid', 'Due' => 'Unpaid'];
    if (isset($statusAliases[$filterStatus])) {
        $filterStatus = $statusAliases[$filterStatus];
    }
    if ($filterStatus !== '' && !in_array($filterStatus, ['Fully Paid', 'Pending', 'Partially Paid', 'Overdue', 'Unpaid', 'Reversed', 'Void'], true)) {
        bamstay_json(['error' => 'Choose a valid payment status.'], 422);
    }
    if ($filterStatus !== '') {
        $records = array_values(array_filter($records, static fn (array $record): bool => $record['displayStatus'] === $filterStatus));
    }

    $summary = null;
    if ($user['role'] === 'admin') {
        $summary = bamstay_payment_summary($pdo);
    } else {
        $summaryQuery = $pdo->prepare(
            "SELECT COALESCE(SUM(amount_received), 0) FROM payments
             WHERE status = 'confirmed' AND payment_date >= :month_start AND payment_date < :next_month
             AND obligation_id IN (SELECT id FROM rental_obligations WHERE tenant_id = :tenant_id)"
        );
        $start = (new DateTimeImmutable('first day of this month'))->format('Y-m-d');
        $next = (new DateTimeImmutable('first day of next month'))->format('Y-m-d');
        $summaryQuery->execute([':month_start' => $start, ':next_month' => $next, ':tenant_id' => $user['tenant_id']]);
        $tenantRows = bamstay_obligation_rows($pdo, (int) $user['tenant_id']);
        $outstanding = 0;
        $overdue = 0;
        foreach ($tenantRows as $tenantRow) {
            if ((string) $tenantRow['billing_month'] > $today) {
                continue;
            }
            $outstanding += (int) $tenantRow['remaining_cents'];
            if ((int) $tenantRow['remaining_cents'] > 0 && (string) $tenantRow['due_date'] < $today) {
                $overdue += (int) $tenantRow['remaining_cents'];
            }
        }
        $tenantSummary = [
            'collected' => (string) $summaryQuery->fetchColumn(),
            'outstanding' => bamstay_money($outstanding),
            'overdue' => bamstay_money($overdue),
        ];
        $tenantQuery = $pdo->prepare(
            "SELECT id, move_in_date, monthly_rent FROM tenants WHERE id = :id AND status = 'active'"
        );
        $tenantQuery->execute([':id' => $user['tenant_id']]);
        $tenantRecord = $tenantQuery->fetch();
        $currentBilling = $tenantRecord === false
            ? null
            : bamstay_tenant_current_billing($pdo, $tenantRecord, $today);
        $summary = [
            'totalCollected' => (string) $tenantSummary['collected'],
            'outstandingBalance' => (string) $tenantSummary['outstanding'],
            'overdueAmount' => (string) $tenantSummary['overdue'],
            'pendingCount' => count(array_filter($records, static fn (array $record): bool => $record['status'] === 'Pending')),
        ];
    }
    bamstay_json([
        'records' => $records,
        'summary' => $summary,
        'currentBilling' => $user['role'] === 'tenant' ? $currentBilling : null,
        'role' => $user['role'],
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST');
    bamstay_json(['error' => 'Method not allowed.'], 405);
}
bamstay_check_csrf();
$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input) || !is_string($input['action'] ?? null)) {
    bamstay_json(['error' => 'Invalid request data.'], 400);
}
$action = $input['action'];

if ($user['role'] === 'tenant') {
    if ($action !== 'submit-tenant-payment') {
        bamstay_json(['error' => 'Tenants can only submit payment requests.'], 403);
    }
    $billingMonthKey = is_string($input['billingMonth'] ?? null) ? $input['billingMonth'] : '';
    $amountCents = bamstay_parse_amount($input['amount'] ?? null);
    $method = is_string($input['paymentMethod'] ?? null) ? $input['paymentMethod'] : '';
    $reference = trim(is_string($input['referenceNumber'] ?? null) ? $input['referenceNumber'] : '');
    $paymentDate = trim(is_string($input['paymentDate'] ?? null) ? $input['paymentDate'] : '');
    $submissionId = is_string($input['submissionId'] ?? null) ? $input['submissionId'] : '';
    $qrPath = dirname(__DIR__) . '/assets/images/gcash.jpg';
    if (bamstay_month_start($billingMonthKey) === null) {
        bamstay_json(['error' => 'Choose a valid billing month.', 'field' => 'billingMonth'], 422);
    }
    if ($amountCents === null || $amountCents < 1) {
        bamstay_json(['error' => 'Enter an amount greater than zero with no more than two decimal places.', 'field' => 'amount'], 422);
    }
    if ($method !== 'GCash') {
        bamstay_json(['error' => 'Tenant payment requests must use GCash.', 'field' => 'paymentMethod'], 422);
    }
    if ($method === 'GCash' && !is_file($qrPath)) {
        bamstay_json(['error' => 'GCash payment is not available until the administrator adds the payment QR code.'], 409);
    }
    if ($method === 'GCash' && $reference === '') {
        bamstay_json(['error' => 'Enter the GCash transaction reference after sending your payment.', 'field' => 'referenceNumber'], 422);
    }
    if (mb_strlen($reference) > 100) {
        bamstay_json(['error' => 'Reference number must be 100 characters or fewer.', 'field' => 'referenceNumber'], 422);
    }
    if (!bamstay_valid_date($paymentDate) || $paymentDate > $today) {
        bamstay_json(['error' => 'Enter a valid payment date no later than today.', 'field' => 'paymentDate'], 422);
    }
    if (!preg_match('/^[a-f0-9-]{36}$/iD', $submissionId)) {
        bamstay_json(['error' => 'Refresh the payment form and try again.'], 422);
    }

    try {
        $pdo->beginTransaction();
        $tenantQuery = $pdo->prepare("SELECT id, status, monthly_rent, move_in_date FROM tenants WHERE id = :id FOR UPDATE");
        $tenantQuery->execute([':id' => $user['tenant_id']]);
        $tenant = $tenantQuery->fetch();
        if ($tenant === false || $tenant['status'] !== 'active') {
            $pdo->rollBack();
            bamstay_json(['error' => 'An active tenant account is required to submit a payment.'], 403);
        }
        $existing = $pdo->prepare('SELECT status FROM payment_submissions WHERE id = :id AND tenant_id = :tenant_id');
        $existing->execute([':id' => $submissionId, ':tenant_id' => $user['tenant_id']]);
        $existingStatus = $existing->fetchColumn();
        if ($existingStatus !== false) {
            $pdo->commit();
            bamstay_json(['submissionId' => $submissionId, 'status' => ucfirst((string) $existingStatus), 'duplicateSubmission' => true]);
        }
        if ($reference !== '') {
            $existingPayment = $pdo->prepare(
                'SELECT id FROM payments WHERE payment_method = :method AND reference_number = :reference LIMIT 1'
            );
            $existingPayment->execute([':method' => $method, ':reference' => $reference]);
            if ($existingPayment->fetchColumn() !== false) {
                $pdo->rollBack();
                bamstay_json(['error' => 'That transaction reference is already recorded as a payment.', 'field' => 'referenceNumber'], 409);
            }
        }
        $moveInMonth = substr((string) $tenant['move_in_date'], 0, 7);
        $billingMonth = bamstay_rental_period_start((string) $tenant['move_in_date'], $billingMonthKey);
        if ($billingMonth === null || $billingMonthKey < $moveInMonth) {
            $pdo->rollBack();
            bamstay_json(['error' => 'Choose a rental period on or after your move-in month.', 'field' => 'billingMonth'], 422);
        }
        bamstay_ensure_obligations($pdo, (int) $user['tenant_id'], $billingMonth);
        bamstay_apply_available_credits($pdo, (int) $user['tenant_id']);
        $obligationQuery = $pdo->prepare(
            'SELECT id, due_date FROM rental_obligations WHERE tenant_id = :tenant_id AND billing_month = :billing_month FOR UPDATE'
        );
        $obligationQuery->execute([':tenant_id' => $user['tenant_id'], ':billing_month' => $billingMonth]);
        $obligation = $obligationQuery->fetch();
        if ($obligation === false) {
            throw new RuntimeException('Could not establish the selected rental obligation.');
        }
        $selectedTotals = bamstay_obligation_totals(
            $pdo,
            (int) $obligation['id'],
            (string) $obligation['due_date'],
            $today
        );
        if ($selectedTotals['status'] === 'Fully Paid') {
            $pdo->rollBack();
            bamstay_json(['error' => 'That rental period is already fully paid. Choose an unpaid period for an advance payment.', 'field' => 'billingMonth'], 409);
        }
        $insert = $pdo->prepare(
            'INSERT INTO payment_submissions (id, tenant_id, billing_month, amount, payment_method, reference_number, payment_date)
             VALUES (:id, :tenant_id, :billing_month, :amount, :payment_method, :reference_number, :payment_date)'
        );
        $insert->execute([
            ':id' => $submissionId,
            ':tenant_id' => $user['tenant_id'],
            ':billing_month' => $billingMonth,
            ':amount' => bamstay_money($amountCents),
            ':payment_method' => $method,
            ':reference_number' => $reference !== '' ? $reference : null,
            ':payment_date' => $paymentDate,
        ]);
        $pdo->commit();
        bamstay_json(['submissionId' => $submissionId, 'status' => 'Pending'], 201);
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception->getCode() === '23000') {
            bamstay_json(['error' => 'That GCash reference number has already been submitted.'], 409);
        }
        error_log('BAMStay tenant payment submission failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'The payment request could not be submitted. No request was recorded.'], 500);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay tenant payment submission failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'The payment request could not be submitted. No request was recorded.'], 500);
    }
}

if ($user['role'] !== 'admin') {
    bamstay_json(['error' => 'Only administrators can manage payment records.'], 403);
}

if ($action === 'review-submission') {
    $submissionId = is_string($input['submissionId'] ?? null) ? $input['submissionId'] : '';
    $decision = is_string($input['decision'] ?? null) ? $input['decision'] : '';
    $reviewNote = trim(is_string($input['reviewNote'] ?? null) ? $input['reviewNote'] : '');
    if (!preg_match('/^[a-f0-9-]{36}$/iD', $submissionId)
        || !in_array($decision, ['accept', 'decline'], true)
        || mb_strlen($reviewNote) > 500) {
        bamstay_json(['error' => 'Check the payment request review details.'], 422);
    }
    try {
        $pdo->beginTransaction();
        $tenantIdQuery = $pdo->prepare('SELECT tenant_id FROM payment_submissions WHERE id = :id');
        $tenantIdQuery->execute([':id' => $submissionId]);
        $tenantId = $tenantIdQuery->fetchColumn();
        if ($tenantId === false) {
            $pdo->rollBack();
            bamstay_json(['error' => 'Payment request was not found.'], 404);
        }
        $tenantLock = $pdo->prepare('SELECT id, status, monthly_rent, move_in_date FROM tenants WHERE id = :id FOR UPDATE');
        $tenantLock->execute([':id' => (int) $tenantId]);
        $tenant = $tenantLock->fetch();
        $submissionQuery = $pdo->prepare('SELECT * FROM payment_submissions WHERE id = :id FOR UPDATE');
        $submissionQuery->execute([':id' => $submissionId]);
        $submission = $submissionQuery->fetch();
        if ($submission === false || $submission['status'] !== 'pending') {
            $pdo->rollBack();
            bamstay_json(['error' => 'Only pending payment requests can be reviewed.'], 409);
        }
        if ($decision === 'decline') {
            $update = $pdo->prepare(
                "UPDATE payment_submissions SET status = 'declined', reviewed_by = :reviewer, reviewed_at = NOW(), review_note = :note
                 WHERE id = :id AND status = 'pending'"
            );
            $update->execute([
                ':reviewer' => $user['id'],
                ':note' => $reviewNote !== '' ? $reviewNote : 'Payment request was declined by the administrator.',
                ':id' => $submissionId,
            ]);
            $pdo->commit();
            bamstay_json(['success' => true, 'status' => 'Declined']);
        }
        if ($tenant === false || $tenant['status'] !== 'active') {
            $pdo->rollBack();
            bamstay_json(['error' => 'The tenant account is no longer active.'], 409);
        }
        bamstay_ensure_obligations($pdo, (int) $tenantId, (string) $submission['billing_month']);
        bamstay_apply_available_credits($pdo, (int) $tenantId);
        $obligationQuery = $pdo->prepare(
            'SELECT id FROM rental_obligations WHERE tenant_id = :tenant_id AND billing_month = :billing_month FOR UPDATE'
        );
        $obligationQuery->execute([':tenant_id' => (int) $tenantId, ':billing_month' => $submission['billing_month']]);
        $obligation = $obligationQuery->fetch();
        if ($obligation === false) {
            throw new RuntimeException('The payment request obligation could not be loaded.');
        }
        $amountCents = bamstay_parse_amount((string) $submission['amount']) ?? 0;
        if ($amountCents < 1) {
            $pdo->rollBack();
            bamstay_json(['error' => 'The payment request has an invalid amount.'], 409);
        }
        $paymentId = bamstay_uuid();
        $receiptNumber = 'BB-' . (new DateTimeImmutable())->format('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        $paymentInsert = $pdo->prepare(
            "INSERT INTO payments (id, receipt_number, obligation_id, amount_received, payment_method, reference_number,
                payment_date, status, notes, idempotency_key, created_by)
             VALUES (:id, :receipt_number, :obligation_id, :amount, :method, :reference, :payment_date,
                'pending', :notes, :idempotency_key, :created_by)"
        );
        $paymentInsert->execute([
            ':id' => $paymentId,
            ':receipt_number' => $receiptNumber,
            ':obligation_id' => (int) $obligation['id'],
            ':amount' => bamstay_money($amountCents),
            ':method' => $submission['payment_method'],
            ':reference' => $submission['reference_number'],
            ':payment_date' => $submission['payment_date'],
            ':notes' => 'Tenant-submitted payment request reviewed and verified by admin.',
            ':idempotency_key' => $submissionId,
            ':created_by' => $user['id'],
        ]);
        $createdState = [
            'amountReceived' => bamstay_money($amountCents),
            'paymentMethod' => $submission['payment_method'],
            'referenceNumber' => $submission['reference_number'],
            'paymentDate' => $submission['payment_date'],
            'status' => 'pending',
            'submissionId' => $submissionId,
        ];
        payment_event($pdo, $paymentId, $user['id'], 'created', null, $createdState);
        $confirmPayment = $pdo->prepare(
            "UPDATE payments SET status = 'confirmed', verified_by = :reviewer, verified_at = :verified_at
             WHERE id = :id AND status = 'pending'"
        );
        $confirmPayment->execute([':reviewer' => $user['id'], ':verified_at' => $now, ':id' => $paymentId]);
        bamstay_allocate_confirmed_payment(
            $pdo,
            (int) $tenantId,
            (string) $tenant['move_in_date'],
            $paymentId,
            (string) $submission['billing_month'],
            $amountCents,
            $today
        );
        $after = [
            'amountReceived' => bamstay_money($amountCents),
            'paymentMethod' => $submission['payment_method'],
            'referenceNumber' => $submission['reference_number'],
            'paymentDate' => $submission['payment_date'],
            'status' => 'confirmed',
            'submissionId' => $submissionId,
        ];
        payment_event($pdo, $paymentId, $user['id'], 'confirmed', $createdState, $after);
        $submissionUpdate = $pdo->prepare(
            "UPDATE payment_submissions SET status = 'accepted', reviewed_by = :reviewer, reviewed_at = NOW(), review_note = :note
             WHERE id = :id AND status = 'pending'"
        );
        $submissionUpdate->execute([
            ':reviewer' => $user['id'],
            ':note' => $reviewNote !== '' ? $reviewNote : null,
            ':id' => $submissionId,
        ]);
        $pdo->commit();
        bamstay_json(['success' => true, 'status' => 'Accepted', 'paymentId' => $paymentId, 'receiptNumber' => $receiptNumber]);
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception->getCode() === '23000') {
            bamstay_json(['error' => 'That reference number is already recorded on another payment.'], 409);
        }
        error_log('BAMStay tenant payment review failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'The payment request could not be reviewed.'], 500);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay tenant payment review failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'The payment request could not be reviewed.'], 500);
    }
}

if ($action === 'initialize') {
    try {
        $pdo->beginTransaction();
        bamstay_ensure_obligations($pdo);
        $tenantIds = $pdo->query("SELECT id FROM tenants WHERE status = 'active' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tenantIds as $tenantId) {
            bamstay_apply_available_credits($pdo, (int) $tenantId);
        }
        $pdo->commit();
        bamstay_json(['summary' => bamstay_payment_summary($pdo)]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay obligation initialization failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'Rental obligations could not be initialized.'], 500);
    }
}

if ($action === 'create') {
    $tenantId = filter_var($input['tenantId'] ?? null, FILTER_VALIDATE_INT);
    $billingMonthKey = is_string($input['billingMonth'] ?? null) ? $input['billingMonth'] : '';
    $amountCents = bamstay_parse_amount($input['amountReceived'] ?? null);
    $method = is_string($input['paymentMethod'] ?? null) ? $input['paymentMethod'] : '';
    $reference = trim(is_string($input['referenceNumber'] ?? null) ? $input['referenceNumber'] : '');
    $paymentDate = trim(is_string($input['paymentDate'] ?? null) ? $input['paymentDate'] : '');
    $confirmCash = ($input['confirmCashReceived'] ?? false) === true;
    $notes = trim(is_string($input['notes'] ?? null) ? $input['notes'] : '');
    $idempotencyKey = is_string($input['idempotencyKey'] ?? null) ? $input['idempotencyKey'] : '';
    if (!$tenantId || bamstay_month_start($billingMonthKey) === null) {
        bamstay_json(['error' => 'Select an active tenant and a valid billing month.'], 422);
    }
    if ($amountCents === null || $amountCents < 1) {
        bamstay_json(['error' => 'Amount received must be greater than zero and use no more than two decimal places.', 'field' => 'amountReceived'], 422);
    }
    if ($method !== 'Cash') {
        bamstay_json(['error' => 'Admin Process Payment supports cash only.', 'field' => 'paymentMethod'], 422);
    }
    if (in_array($method, ['GCash', 'Maya', 'Bank Transfer'], true) && $reference === '') {
        bamstay_json(['error' => 'A reference number is required for this payment method.', 'field' => 'referenceNumber'], 422);
    }
    if (mb_strlen($reference) > 100 || mb_strlen($notes) > 1000) {
        bamstay_json(['error' => 'Reference or notes exceed the allowed length.'], 422);
    }
    if (!bamstay_valid_date($paymentDate) || $paymentDate > $today) {
        bamstay_json(['error' => 'Payment date must be a valid date no later than today.', 'field' => 'paymentDate'], 422);
    }
    if ($confirmCash && $method !== 'Cash') {
        bamstay_json(['error' => 'Electronic payments must remain pending until an administrator verifies them.'], 422);
    }
    if (!preg_match('/^[a-f0-9-]{36}$/iD', $idempotencyKey)) {
        bamstay_json(['error' => 'Refresh the payment form and try again.'], 422);
    }

    try {
        $existing = $pdo->prepare('SELECT id, receipt_number FROM payments WHERE idempotency_key = :key');
        $existing->execute([':key' => $idempotencyKey]);
        $saved = $existing->fetch();
        if ($saved !== false) {
            bamstay_json(['id' => $saved['id'], 'receiptNumber' => $saved['receipt_number'], 'duplicateSubmission' => true]);
        }

        $pdo->beginTransaction();
        $tenant = $pdo->prepare("SELECT id, status, monthly_rent, move_in_date FROM tenants WHERE id = :id FOR UPDATE");
        $tenant->execute([':id' => $tenantId]);
        $tenantRow = $tenant->fetch();
        if ($tenantRow === false || $tenantRow['status'] !== 'active') {
            $pdo->rollBack();
            bamstay_json(['error' => 'That tenant account is inactive or no longer exists.'], 409);
        }
        $moveInMonth = substr((string) $tenantRow['move_in_date'], 0, 7);
        $billingMonth = bamstay_rental_period_start((string) $tenantRow['move_in_date'], $billingMonthKey);
        if ($billingMonth === null || $billingMonthKey < $moveInMonth) {
            $pdo->rollBack();
            bamstay_json(['error' => 'Choose a rental period on or after the tenant’s move-in month.', 'field' => 'billingMonth'], 422);
        }
        if ($reference !== '') {
            $openSubmission = $pdo->prepare(
                "SELECT id FROM payment_submissions
                 WHERE payment_method = :method AND reference_number = :reference AND status = 'pending' LIMIT 1"
            );
            $openSubmission->execute([':method' => $method, ':reference' => $reference]);
            if ($openSubmission->fetchColumn() !== false) {
                $pdo->rollBack();
                bamstay_json(['error' => 'A tenant request already uses this reference. Review that request instead of creating a duplicate payment.'], 409);
            }
        }
        bamstay_ensure_obligations($pdo, $tenantId, $billingMonth);
        bamstay_apply_available_credits($pdo, $tenantId);
        $obligationQuery = $pdo->prepare('SELECT id FROM rental_obligations WHERE tenant_id = :tenant_id AND billing_month = :billing_month FOR UPDATE');
        $obligationQuery->execute([':tenant_id' => $tenantId, ':billing_month' => $billingMonth]);
        $obligationId = $obligationQuery->fetchColumn();
        if ($obligationId === false) {
            throw new RuntimeException('Could not establish the selected rental obligation.');
        }
        $selectedTotals = bamstay_obligation_totals(
            $pdo,
            (int) $obligationId,
            bamstay_next_rental_period_start((string) $tenantRow['move_in_date'], $billingMonth),
            $today
        );
        if ($selectedTotals['status'] === 'Fully Paid') {
            $pdo->rollBack();
            bamstay_json(['error' => 'That rental period is already fully paid. Choose an unpaid period for an advance payment.', 'field' => 'billingMonth'], 409);
        }
        $status = $method === 'Cash' && $confirmCash ? 'confirmed' : 'pending';
        $referenceValue = $reference === '' ? null : $reference;
        $paymentId = bamstay_uuid();
        $receiptNumber = 'BB-' . (new DateTimeImmutable())->format('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $insert = $pdo->prepare(
            'INSERT INTO payments (id, receipt_number, obligation_id, amount_received, payment_method, reference_number, payment_date, status, notes, idempotency_key, created_by, verified_by, verified_at)
             VALUES (:id, :receipt_number, :obligation_id, :amount_received, :payment_method, :reference_number, :payment_date, :status, :notes, :idempotency_key, :created_by, :verified_by, :verified_at)'
        );
        $insert->execute([
            ':id' => $paymentId,
            ':receipt_number' => $receiptNumber,
            ':obligation_id' => (int) $obligationId,
            ':amount_received' => bamstay_money($amountCents),
            ':payment_method' => $method,
            ':reference_number' => $referenceValue,
            ':payment_date' => $paymentDate,
            ':status' => $status,
            ':notes' => $notes,
            ':idempotency_key' => $idempotencyKey,
            ':created_by' => $user['id'],
            ':verified_by' => $status === 'confirmed' ? $user['id'] : null,
            ':verified_at' => $status === 'confirmed' ? (new DateTimeImmutable())->format('Y-m-d H:i:s') : null,
        ]);
        payment_event($pdo, $paymentId, $user['id'], 'created', null, [
            'amountReceived' => bamstay_money($amountCents),
            'paymentMethod' => $method,
            'referenceNumber' => $referenceValue,
            'paymentDate' => $paymentDate,
            'status' => $status,
            'obligationId' => (int) $obligationId,
        ]);
        if ($status === 'confirmed') {
            bamstay_allocate_confirmed_payment(
                $pdo,
                $tenantId,
                (string) $tenantRow['move_in_date'],
                $paymentId,
                $billingMonth,
                $amountCents,
                $today
            );
        }
        $pdo->commit();
        bamstay_json(['id' => $paymentId, 'receiptNumber' => $receiptNumber, 'status' => ucfirst($status)], 201);
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception->getCode() === '23000') {
            bamstay_json(['error' => 'That reference number or submission has already been recorded.'], 409);
        }
        error_log('BAMStay payment creation failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'The payment could not be saved. No payment was recorded.'], 500);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay payment creation failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'The payment could not be saved. No payment was recorded.'], 500);
    }
}

if (in_array($action, ['confirm', 'reverse', 'void'], true)) {
    $paymentId = is_string($input['paymentId'] ?? null) ? $input['paymentId'] : '';
    if (!preg_match('/^[a-f0-9-]{36}$/iD', $paymentId)) {
        bamstay_json(['error' => 'Invalid payment identifier.'], 400);
    }
    $reason = trim(is_string($input['reason'] ?? null) ? $input['reason'] : '');
    if ($action === 'reverse' && mb_strlen($reason) < 5) {
        bamstay_json(['error' => 'Provide a correction reason of at least five characters.', 'field' => 'reason'], 422);
    }
    try {
        $pdo->beginTransaction();
        $tenantIdQuery = $pdo->prepare(
            'SELECT o.tenant_id FROM payments p JOIN rental_obligations o ON o.id = p.obligation_id WHERE p.id = :payment_id'
        );
        $tenantIdQuery->execute([':payment_id' => $paymentId]);
        $tenantId = $tenantIdQuery->fetchColumn();
        if ($tenantId === false) {
            $pdo->rollBack();
            bamstay_json(['error' => 'Payment record was not found.'], 404);
        }
        $tenantLock = $pdo->prepare('SELECT move_in_date FROM tenants WHERE id = :tenant_id FOR UPDATE');
        $tenantLock->execute([':tenant_id' => (int) $tenantId]);
        $moveInDate = $tenantLock->fetchColumn();
        $row = payment_record($pdo, $paymentId, null, true);
        if ($row === false || $moveInDate === false) {
            $pdo->rollBack();
            bamstay_json(['error' => 'Payment record was not found.'], 404);
        }
        $before = payment_snapshot($row);
        if ($action === 'confirm') {
            if ($row['status'] !== 'pending') {
                $pdo->rollBack();
                bamstay_json(['error' => 'Only pending payments can be verified.'], 409);
            }
            $update = $pdo->prepare("UPDATE payments SET status = 'confirmed', verified_by = :actor, verified_at = NOW() WHERE id = :id AND status = 'pending'");
            $update->execute([':actor' => $user['id'], ':id' => $paymentId]);
            bamstay_allocate_confirmed_payment(
                $pdo,
                (int) $tenantId,
                (string) $moveInDate,
                $paymentId,
                (string) $row['billing_month'],
                bamstay_parse_amount((string) $row['amount_received']) ?? 0,
                $today
            );
            $event = 'confirmed';
            $after = $before;
            $after['status'] = 'confirmed';
            $after['verifiedBy'] = $user['id'];
        } elseif ($action === 'reverse') {
            if ($row['status'] !== 'confirmed') {
                $pdo->rollBack();
                bamstay_json(['error' => 'Only confirmed payments can be reversed.'], 409);
            }
            $update = $pdo->prepare("UPDATE payments SET status = 'reversed', reversed_by = :actor, reversed_at = NOW(), reversal_reason = :reason WHERE id = :id AND status = 'confirmed'");
            $update->execute([':actor' => $user['id'], ':reason' => $reason, ':id' => $paymentId]);
            $event = 'reversed';
            $after = $before;
            $after['status'] = 'reversed';
            $after['reason'] = $reason;
        } else {
            if ($row['status'] !== 'pending') {
                $pdo->rollBack();
                bamstay_json(['error' => 'Only pending payments can be voided.'], 409);
            }
            $update = $pdo->prepare("UPDATE payments SET status = 'void', reversed_by = :actor, reversed_at = NOW(), reversal_reason = :reason WHERE id = :id AND status = 'pending'");
            $update->execute([':actor' => $user['id'], ':reason' => $reason !== '' ? $reason : 'Pending payment cancelled by administrator.', ':id' => $paymentId]);
            $event = 'voided';
            $after = $before;
            $after['status'] = 'void';
            $after['reason'] = $reason;
        }
        payment_event($pdo, $paymentId, $user['id'], $event, $before, $after);
        $pdo->commit();
        bamstay_json(['success' => true, 'status' => $after['status']]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay payment update failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'The payment status could not be updated.'], 500);
    }
}

if ($action === 'edit-pending') {
    $paymentId = is_string($input['paymentId'] ?? null) ? $input['paymentId'] : '';
    $amountCents = bamstay_parse_amount($input['amountReceived'] ?? null);
    $method = is_string($input['paymentMethod'] ?? null) ? $input['paymentMethod'] : '';
    $reference = trim(is_string($input['referenceNumber'] ?? null) ? $input['referenceNumber'] : '');
    $paymentDate = trim(is_string($input['paymentDate'] ?? null) ? $input['paymentDate'] : '');
    $notes = trim(is_string($input['notes'] ?? null) ? $input['notes'] : '');
    if (!preg_match('/^[a-f0-9-]{36}$/iD', $paymentId) || $amountCents === null || $amountCents < 1
        || !in_array($method, ['Cash', 'GCash', 'Maya', 'Bank Transfer', 'Other'], true)
        || !bamstay_valid_date($paymentDate) || $paymentDate > $today
        || (in_array($method, ['GCash', 'Maya', 'Bank Transfer'], true) && $reference === '')
        || mb_strlen($reference) > 100 || mb_strlen($notes) > 1000) {
        bamstay_json(['error' => 'Check the edited amount, payment method, reference, and date.'], 422);
    }
    try {
        $pdo->beginTransaction();
        $row = payment_record($pdo, $paymentId, null, true);
        if ($row === false || $row['status'] !== 'pending') {
            $pdo->rollBack();
            bamstay_json(['error' => 'Only existing pending payments can be edited.'], 409);
        }
        $before = payment_snapshot($row);
        $update = $pdo->prepare(
            "UPDATE payments SET amount_received = :amount, payment_method = :method, reference_number = :reference,
                payment_date = :payment_date, notes = :notes WHERE id = :id AND status = 'pending'"
        );
        $update->execute([
            ':amount' => bamstay_money($amountCents),
            ':method' => $method,
            ':reference' => $reference !== '' ? $reference : null,
            ':payment_date' => $paymentDate,
            ':notes' => $notes,
            ':id' => $paymentId,
        ]);
        $after = [
            'amountReceived' => bamstay_money($amountCents),
            'paymentMethod' => $method,
            'referenceNumber' => $reference !== '' ? $reference : null,
            'paymentDate' => $paymentDate,
            'status' => 'pending',
        ];
        payment_event($pdo, $paymentId, $user['id'], 'edited', $before, $after);
        $pdo->commit();
        bamstay_json(['success' => true]);
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception->getCode() === '23000') {
            bamstay_json(['error' => 'That reference number is already on another payment.'], 409);
        }
        error_log('BAMStay pending payment edit failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'The pending payment could not be edited.'], 500);
    }
}

if ($action === 'send-outstanding-invoices') {
    if ($user['role'] !== 'admin') {
        bamstay_json(['error' => 'Administrator access is required.'], 403);
    }
    $targets = [];
    foreach (bamstay_obligation_rows($pdo) as $row) {
        $remaining = (int) ($row['remaining_cents'] ?? 0);
        if ($remaining <= 0) {
            continue;
        }
        $tenantId = (int) $row['tenant_id'];
        if (!isset($targets[$tenantId])) {
            $targets[$tenantId] = [
                'total' => 0,
                'overdue' => false,
                'period' => (string) $row['billing_month'],
                'due' => (string) ($row['due_date'] ?? ''),
            ];
        }
        $targets[$tenantId]['total'] += $remaining;
        if ((string) ($row['due_date'] ?? '') < $today) {
            $targets[$tenantId]['overdue'] = true;
        }
    }

    $sent = 0;
    $failed = 0;
    $skipped = 0;
    $recipients = [];
    $tenants = $pdo->query(
        'SELECT id, full_name, email, room_id, bedspace_id FROM tenants WHERE status = \'active\' ORDER BY id'
    );
    foreach ($tenants as $tenant) {
        $tenantId = (int) $tenant['id'];
        if (!isset($targets[$tenantId])) {
            $skipped++;
            continue;
        }
        $recipient = trim((string) ($tenant['email'] ?? ''));
        if ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            $skipped++;
            continue;
        }
        $target = $targets[$tenantId];
        $room = trim((string) ($tenant['room_id'] ?? ''));
        $bed = trim((string) ($tenant['bedspace_id'] ?? ''));
        $roomBed = ($room !== '' || $bed !== '') ? ($room . ' / ' . $bed) : '-';
        $status = $target['overdue'] ? 'Overdue' : 'Unpaid';
        $delivered = bamstay_send_monthly_due_invoice_email(
            $recipient,
            (string) ($tenant['full_name'] ?? ''),
            $roomBed,
            $target['period'],
            $target['due'],
            bamstay_money(0),
            bamstay_money(0),
            bamstay_money($target['total']),
            bamstay_money(0),
            bamstay_money($target['total']),
            $status
        );
        if ($delivered) {
            $sent++;
            $recipients[] = $recipient;
        } else {
            $failed++;
        }
    }

    bamstay_json([
        'success' => true,
        'sent' => $sent,
        'failed' => $failed,
        'skipped' => $skipped,
        'recipients' => $recipients,
    ]);
}

if ($action === 'send-monthly-due-invoice') {
    $tenantId = filter_var($input['tenantId'] ?? null, FILTER_VALIDATE_INT);
    $billingMonthInput = is_string($input['billingMonth'] ?? null) ? trim($input['billingMonth']) : '';
    $periodStart = bamstay_month_start($billingMonthInput);

    if (!$tenantId || $periodStart === null) {
        bamstay_json(['error' => 'Choose a valid tenant and billing period for the invoice.'], 422);
    }

    $tenantQuery = $pdo->prepare(
        "SELECT id, full_name, email, room_id, bedspace_id, move_in_date, status, monthly_rent
         FROM tenants WHERE id = :id"
    );
    $tenantQuery->execute([':id' => $tenantId]);
    $tenant = $tenantQuery->fetch();
    if ($tenant === false) {
        bamstay_json(['error' => 'Tenant account was not found.'], 404);
    }
    if (($tenant['status'] ?? '') !== 'active') {
        bamstay_json(['error' => 'Invoices can only be sent to active tenants.'], 409);
    }
    $recipient = trim((string) ($tenant['email'] ?? ''));
    if ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
        bamstay_json(['error' => 'This tenant does not have a valid email address.'], 422);
    }

    $periodStart = bamstay_rental_period_start((string) $tenant['move_in_date'], $billingMonthInput);
    $moveInMonth = substr((string) $tenant['move_in_date'], 0, 7);
    if ($periodStart === null || $billingMonthInput < $moveInMonth) {
        bamstay_json(['error' => 'Choose a rental period on or after the tenant’s move-in date.'], 422);
    }

    try {
        $pdo->beginTransaction();
        bamstay_ensure_obligations($pdo, (int) $tenantId, $periodStart);
        bamstay_apply_available_credits($pdo, (int) $tenantId);

        $obligationQuery = $pdo->prepare(
            'SELECT id, amount_due, late_fee, due_date FROM rental_obligations
             WHERE tenant_id = :tenant_id AND billing_month = :billing_month'
        );
        $obligationQuery->execute([':tenant_id' => $tenantId, ':billing_month' => $periodStart]);
        $obligation = $obligationQuery->fetch();
        if ($obligation === false) {
            throw new RuntimeException('The selected rental period was not initialized.');
        }

        $obligationTotals = bamstay_obligation_totals(
            $pdo,
            (int) $obligation['id'],
            (string) $obligation['due_date'],
            $today
        );
        $obligationRows = bamstay_obligation_rows($pdo, (int) $tenantId);
        $previousBalance = 0;
        $hasOverduePreviousBalance = false;
        $hasPartiallyPaidPreviousBalance = false;
        foreach ($obligationRows as $row) {
            if ((string) $row['billing_month'] < $periodStart) {
                $previousBalance += (int) $row['remaining_cents'];
                $hasOverduePreviousBalance = $hasOverduePreviousBalance
                    || ((int) $row['remaining_cents'] > 0 && (string) $row['due_date'] < $today);
                $hasPartiallyPaidPreviousBalance = $hasPartiallyPaidPreviousBalance
                    || (
                        (int) $row['remaining_cents'] > 0
                        && (int) $row['payment_amount_cents'] + (int) $row['credit_amount_cents'] > 0
                    );
            }
        }

        $rentDue = bamstay_parse_amount((string) $obligation['amount_due']) ?? 0;
        $lateFee = 0;
        $amountPaid = (int) ($obligationTotals['confirmed'] ?? 0) + (int) ($obligationTotals['creditApplied'] ?? 0);
        $remainingBalance = $previousBalance + (int) ($obligationTotals['remaining'] ?? 0);
        $totalDue = $previousBalance + $rentDue + $lateFee;
        $quoteStatus = $remainingBalance === 0
            ? 'Fully Paid'
            : ($hasOverduePreviousBalance || ($obligationTotals['status'] ?? '') === 'Overdue'
                ? 'Overdue'
                : (($obligationTotals['status'] ?? '') === 'Partially Paid' || $hasPartiallyPaidPreviousBalance
                    ? 'Partially Paid'
                    : 'Unpaid'));

        if (!in_array($quoteStatus, ['Overdue', 'Unpaid', 'Partially Paid'], true) || $remainingBalance <= 0) {
            $pdo->commit();
            bamstay_json(['error' => 'Only tenants with a due or unpaid balance can be sent an invoice.'], 422);
        }

        $pdo->commit();

        $roomLabel = trim((string) ($tenant['room_id'] ?? ''));
        $bedLabel = trim((string) ($tenant['bedspace_id'] ?? ''));
        $roomBed = $roomLabel !== '' || $bedLabel !== '' ? ($roomLabel . ' / ' . $bedLabel) : '-';

        $sent = bamstay_send_monthly_due_invoice_email(
            $recipient,
            (string) ($tenant['full_name'] ?? ''),
            $roomBed,
            $periodStart,
            (string) ($obligation['due_date'] ?? ''),
            bamstay_money($rentDue),
            bamstay_money($previousBalance),
            bamstay_money($totalDue),
            bamstay_money($amountPaid),
            bamstay_money($remainingBalance),
            $quoteStatus
        );

        if (!$sent) {
            bamstay_json(['error' => 'The invoice could not be sent. Check mail settings and try again.'], 500);
        }

        bamstay_json([
            'success' => true,
            'message' => 'Invoice sent to ' . $recipient . '.',
            'tenantId' => (int) $tenantId,
            'billingMonth' => $periodStart,
            'status' => $quoteStatus,
            'remainingBalance' => bamstay_money($remainingBalance),
        ]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BAMStay monthly due invoice send failed: ' . $exception->getMessage());
        bamstay_json(['error' => 'The invoice could not be sent.'], 500);
    }
}

bamstay_json(['error' => 'Unknown payment action.'], 400);
