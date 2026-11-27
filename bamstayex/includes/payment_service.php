<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';

function bamstay_uuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    $hex = bin2hex($bytes);
    return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
}

function bamstay_valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

function bamstay_month_start(string $month): ?string
{
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month)) {
        return null;
    }
    return $month . '-01';
}

function bamstay_rental_period_start(string $moveInDate, string $month): ?string
{
    if (!bamstay_valid_date($moveInDate) || bamstay_month_start($month) === null) {
        return null;
    }
    $monthStart = new DateTimeImmutable($month . '-01');
    $day = min((int) substr($moveInDate, 8, 2), (int) $monthStart->format('t'));
    return $monthStart->setDate(
        (int) $monthStart->format('Y'),
        (int) $monthStart->format('n'),
        $day
    )->format('Y-m-d');
}

function bamstay_next_rental_period_start(string $moveInDate, string $periodStart): string
{
    if (!bamstay_valid_date($moveInDate) || !bamstay_valid_date($periodStart)) {
        throw new InvalidArgumentException('A valid move-in date and rental period start are required.');
    }
    $nextMonth = (new DateTimeImmutable($periodStart))->modify('first day of next month');
    $day = min((int) substr($moveInDate, 8, 2), (int) $nextMonth->format('t'));
    return $nextMonth->setDate(
        (int) $nextMonth->format('Y'),
        (int) $nextMonth->format('n'),
        $day
    )->format('Y-m-d');
}

function bamstay_rental_period_start_for_date(string $moveInDate, string $date): string
{
    if (!bamstay_valid_date($moveInDate) || !bamstay_valid_date($date)) {
        throw new InvalidArgumentException('A valid move-in date and date are required.');
    }
    if ($date <= $moveInDate) {
        return $moveInDate;
    }

    $month = substr($date, 0, 7);
    $periodStart = bamstay_rental_period_start($moveInDate, $month);
    if ($periodStart === null) {
        throw new InvalidArgumentException('The rental period could not be calculated.');
    }
    if ($periodStart > $date) {
        $previousMonth = (new DateTimeImmutable($periodStart))->modify('first day of previous month')->format('Y-m');
        $periodStart = bamstay_rental_period_start($moveInDate, $previousMonth);
        if ($periodStart === null) {
            throw new InvalidArgumentException('The previous rental period could not be calculated.');
        }
    }
    return max($periodStart, $moveInDate);
}

function bamstay_ensure_obligations(PDO $pdo, ?int $tenantId = null, ?string $throughDate = null): void
{
    $sql = "SELECT id, move_in_date, monthly_rent FROM tenants WHERE status = 'active'";
    $parameters = [];
    if ($tenantId !== null) {
        $sql .= ' AND id = :tenant_id';
        $parameters[':tenant_id'] = $tenantId;
    }
    $sql .= ' ORDER BY id';
    $tenantsQuery = $pdo->prepare($sql);
    $tenantsQuery->execute($parameters);
    $tenants = $tenantsQuery->fetchAll();
    $through = new DateTimeImmutable($throughDate ?? 'today');
    $insert = $pdo->prepare(
        'INSERT IGNORE INTO rental_obligations (tenant_id, billing_month, amount_due, due_date)
         VALUES (:tenant_id, :billing_month, :amount_due, :due_date)'
    );

    foreach ($tenants as $tenant) {
        $moveInDate = (string) $tenant['move_in_date'];
        $periodStart = $moveInDate;
        while ($periodStart <= $through->format('Y-m-d')) {
            $periodEnd = bamstay_next_rental_period_start($moveInDate, $periodStart);
            $insert->execute([
                ':tenant_id' => (int) $tenant['id'],
                ':billing_month' => $periodStart,
                ':amount_due' => $tenant['monthly_rent'],
                ':due_date' => $periodEnd,
            ]);
            $periodStart = $periodEnd;
        }
    }
}

function bamstay_obligation_rows(PDO $pdo, ?int $tenantId = null): array
{
    $sql = "SELECT o.id, o.tenant_id, o.billing_month, o.amount_due, o.late_fee, o.due_date,
                COALESCE(applied.payment_amount, 0) AS payment_amount,
                COALESCE(applied_credits.credit_amount, 0) AS credit_amount,
                COALESCE(pending.pending_amount, 0) AS pending_amount
            FROM rental_obligations o
            LEFT JOIN (
                SELECT pa.obligation_id, SUM(pa.amount_allocated) AS payment_amount
                FROM payment_allocations pa
                JOIN payments p ON p.id = pa.payment_id AND p.status = 'confirmed'
                GROUP BY pa.obligation_id
            ) applied ON applied.obligation_id = o.id
            LEFT JOIN (
                SELECT ca.obligation_id, SUM(ca.amount_allocated) AS credit_amount
                FROM tenant_credit_allocations ca
                JOIN tenant_credits tc ON tc.id = ca.tenant_credit_id
                JOIN payments source ON source.id = tc.source_payment_id AND source.status = 'confirmed'
                GROUP BY ca.obligation_id
            ) applied_credits ON applied_credits.obligation_id = o.id
            LEFT JOIN (
                SELECT obligation_id, SUM(amount_received) AS pending_amount
                FROM payments WHERE status = 'pending' GROUP BY obligation_id
            ) pending ON pending.obligation_id = o.id";
    $parameters = [];
    if ($tenantId !== null) {
        $sql .= ' WHERE o.tenant_id = :tenant_id';
        $parameters[':tenant_id'] = $tenantId;
    }
    $sql .= ' ORDER BY o.tenant_id, o.billing_month, o.id';
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);

    $rows = [];
    foreach ($statement->fetchAll() as $row) {
        $row['amount_due_cents'] = bamstay_parse_amount((string) $row['amount_due']) ?? 0;
        $row['late_fee_cents'] = 0;
        $row['payment_amount_cents'] = bamstay_parse_amount((string) $row['payment_amount']) ?? 0;
        $row['credit_amount_cents'] = bamstay_parse_amount((string) $row['credit_amount']) ?? 0;
        $row['pending_amount_cents'] = bamstay_parse_amount((string) $row['pending_amount']) ?? 0;
        $row['remaining_cents'] = max(
            0,
            $row['amount_due_cents'] + $row['late_fee_cents']
                - $row['payment_amount_cents'] - $row['credit_amount_cents']
        );
        $rows[] = $row;
    }
    return $rows;
}

function bamstay_apply_available_credits(PDO $pdo, int $tenantId): void
{
    $tenantLock = $pdo->prepare('SELECT id FROM tenants WHERE id = :tenant_id FOR UPDATE');
    $tenantLock->execute([':tenant_id' => $tenantId]);
    if ($tenantLock->fetchColumn() === false) {
        throw new RuntimeException('The tenant account for available credit could not be found.');
    }

    $creditsQuery = $pdo->prepare(
        "SELECT c.id, c.amount
         FROM tenant_credits c
         JOIN payments source ON source.id = c.source_payment_id AND source.status = 'confirmed'
         WHERE c.tenant_id = :tenant_id
         ORDER BY c.created_at, c.id
         FOR UPDATE"
    );
    $creditsQuery->execute([':tenant_id' => $tenantId]);
    $credits = $creditsQuery->fetchAll();
    if ($credits === []) {
        return;
    }

    $obligations = bamstay_obligation_rows($pdo, $tenantId);
    $allocatedQuery = $pdo->prepare(
        'SELECT COALESCE(SUM(amount_allocated), 0)
         FROM tenant_credit_allocations WHERE tenant_credit_id = :credit_id'
    );
    $insert = $pdo->prepare(
        'INSERT INTO tenant_credit_allocations (tenant_credit_id, obligation_id, amount_allocated)
         VALUES (:credit_id, :obligation_id, :amount)'
    );
    $creditByObligation = [];
    foreach ($obligations as $row) {
        $creditByObligation[(int) $row['id']] = (int) $row['credit_amount_cents'];
    }

    foreach ($credits as $credit) {
        $allocatedQuery->execute([':credit_id' => (int) $credit['id']]);
        $original = bamstay_parse_amount((string) $credit['amount']) ?? 0;
        $available = max(0, $original - (bamstay_parse_amount((string) $allocatedQuery->fetchColumn()) ?? 0));
        foreach ($obligations as $row) {
            if ($available < 1) {
                break;
            }
            $remaining = max(
                0,
                (int) $row['amount_due_cents'] + (int) $row['late_fee_cents']
                    - (int) $row['payment_amount_cents'] - ($creditByObligation[(int) $row['id']] ?? 0)
            );
            $amount = min($available, $remaining);
            if ($amount < 1) {
                continue;
            }
            $insert->execute([
                ':credit_id' => (int) $credit['id'],
                ':obligation_id' => (int) $row['id'],
                ':amount' => bamstay_money($amount),
            ]);
            $available -= $amount;
            $creditByObligation[(int) $row['id']] = ($creditByObligation[(int) $row['id']] ?? 0) + $amount;
        }
    }
}

function bamstay_tenant_credit_balance(PDO $pdo, int $tenantId): int
{
    $credits = $pdo->prepare(
        "SELECT COALESCE(SUM(c.amount - COALESCE(applied.amount, 0)), 0)
         FROM tenant_credits c
         JOIN payments source ON source.id = c.source_payment_id AND source.status = 'confirmed'
         LEFT JOIN (
            SELECT tenant_credit_id, SUM(amount_allocated) AS amount
            FROM tenant_credit_allocations GROUP BY tenant_credit_id
         ) applied ON applied.tenant_credit_id = c.id
         WHERE c.tenant_id = :tenant_id"
    );
    $credits->execute([':tenant_id' => $tenantId]);
    return max(0, bamstay_parse_amount((string) $credits->fetchColumn()) ?? 0);
}

function bamstay_plan_payment_allocations(
    array $obligations,
    int $amountCents,
    string $selectedPeriod,
    ?string $today = null
): array
{
    if ($amountCents < 1 || !bamstay_valid_date($selectedPeriod)) {
        throw new InvalidArgumentException('A positive payment amount and valid rental period are required.');
    }

    $previousBalance = 0;
    foreach ($obligations as $row) {
        if ((string) $row['billing_month'] < $selectedPeriod) {
            $previousBalance += (int) $row['remaining_cents'];
        }
    }

    $remainingPayment = $amountCents;
    $allocations = [];
    $coverageEnd = null;
    $rentDue = 0;
    $lateFee = 0;
    $paidBefore = 0;
    $remainingBalance = 0;
    $earliestOutstandingDue = null;
    $paidBeforeScope = 0;

    foreach ($obligations as $row) {
        $period = (string) $row['billing_month'];
        $obligationDue = (int) $row['amount_due_cents'];
        $previouslyApplied = (int) $row['payment_amount_cents'] + (int) $row['credit_amount_cents'];
        $outstanding = max(0, $obligationDue - $previouslyApplied);
        $allocation = 0;
        if ($period < $selectedPeriod) {
            $allocation = min($remainingPayment, $outstanding);
            $remainingPayment -= $allocation;
            $after = $outstanding - $allocation;
            $remainingBalance += $after;
        } elseif ($period === $selectedPeriod || $remainingPayment > 0) {
            $allocation = min($remainingPayment, $outstanding);
            $remainingPayment -= $allocation;
            $paidBeforeScope += $previouslyApplied;
            $rentDue += (int) $row['amount_due_cents'];
            $after = $outstanding - $allocation;
            $remainingBalance += $after;
        } else {
            continue;
        }

        if ($allocation > 0) {
            $allocations[] = ['obligationId' => (int) $row['id'], 'amountCents' => $allocation];
            $coverageEnd = (string) $row['due_date'];
        }
        if ($after > 0 && ($earliestOutstandingDue === null || (string) $row['due_date'] < $earliestOutstandingDue)) {
            $earliestOutstandingDue = (string) $row['due_date'];
        }
    }

    $totalDue = $previousBalance + $rentDue;
    $paidBefore = $paidBeforeScope;
    $remainingBalance = max(0, $remainingBalance);
    $totalApplied = array_sum(array_column($allocations, 'amountCents'));
    $today ??= (new DateTimeImmutable('today'))->format('Y-m-d');
    $status = $remainingBalance === 0
        ? 'Fully Paid'
        : ($earliestOutstandingDue !== null && $earliestOutstandingDue < $today
            ? 'Overdue'
            : ($totalApplied + $paidBefore > 0 ? 'Partially Paid' : 'Unpaid'));

    return [
        'allocations' => $allocations,
        'unappliedCents' => $remainingPayment,
        'previousBalanceCents' => $previousBalance,
        'rentDueCents' => $rentDue,
        'lateFeeCents' => $lateFee,
        'totalDueCents' => $totalDue,
        'paidBeforeCents' => $paidBefore,
        'remainingBalanceCents' => $remainingBalance,
        'coverageEnd' => $coverageEnd,
        'earliestOutstandingDue' => $earliestOutstandingDue,
        'status' => $status,
    ];
}

function bamstay_allocate_confirmed_payment(
    PDO $pdo,
    int $tenantId,
    string $moveInDate,
    string $paymentId,
    string $selectedPeriod,
    int $amountCents,
    string $today
): array {
    bamstay_ensure_obligations($pdo, $tenantId, $selectedPeriod);
    bamstay_apply_available_credits($pdo, $tenantId);

    $rentQuery = $pdo->prepare('SELECT monthly_rent FROM tenants WHERE id = :tenant_id');
    $rentQuery->execute([':tenant_id' => $tenantId]);
    $rent = $rentQuery->fetchColumn();
    if ($rent === false) {
        throw new RuntimeException('The tenant rent could not be loaded for advance coverage.');
    }

    $plan = null;
    for ($month = 0; $month < 1200; $month++) {
        $obligations = bamstay_obligation_rows($pdo, $tenantId);
        $plan = bamstay_plan_payment_allocations($obligations, $amountCents, $selectedPeriod, $today);
        if ($plan['unappliedCents'] === 0) {
            break;
        }
        if ($month === 1199) {
            break;
        }
        $lastPeriod = $obligations === [] ? $selectedPeriod : (string) $obligations[array_key_last($obligations)]['billing_month'];
        $nextPeriod = bamstay_next_rental_period_start($moveInDate, $lastPeriod);
        $insert = $pdo->prepare(
            'INSERT IGNORE INTO rental_obligations (tenant_id, billing_month, amount_due, due_date)
             VALUES (:tenant_id, :billing_month, :amount_due, :due_date)'
        );
        $insert->execute([
            ':tenant_id' => $tenantId,
            ':billing_month' => $nextPeriod,
            ':amount_due' => (string) $rent,
            ':due_date' => bamstay_next_rental_period_start($moveInDate, $nextPeriod),
        ]);
        bamstay_apply_available_credits($pdo, $tenantId);
    }
    if ($plan === null) {
        throw new RuntimeException('The payment allocation could not be calculated.');
    }

    $allocationInsert = $pdo->prepare(
        'INSERT INTO payment_allocations (payment_id, obligation_id, amount_allocated)
         VALUES (:payment_id, :obligation_id, :amount)'
    );
    foreach ($plan['allocations'] as $allocation) {
        $allocationInsert->execute([
            ':payment_id' => $paymentId,
            ':obligation_id' => $allocation['obligationId'],
            ':amount' => bamstay_money($allocation['amountCents']),
        ]);
    }

    if ($plan['allocations'] !== []) {
        $paymentObligationUpdate = $pdo->prepare(
            'UPDATE payments SET obligation_id = :obligation_id WHERE id = :payment_id AND status = \'confirmed\''
        );
        $paymentObligationUpdate->execute([
            ':obligation_id' => $plan['allocations'][0]['obligationId'],
            ':payment_id' => $paymentId,
        ]);
    }

    if ($plan['unappliedCents'] > 0) {
        $creditInsert = $pdo->prepare(
            'INSERT INTO tenant_credits (tenant_id, source_payment_id, amount)
             VALUES (:tenant_id, :payment_id, :amount)'
        );
        $creditInsert->execute([
            ':tenant_id' => $tenantId,
            ':payment_id' => $paymentId,
            ':amount' => bamstay_money($plan['unappliedCents']),
        ]);
    }

    $coverageEnd = $plan['coverageEnd'];
    if ($coverageEnd === null) {
        $selectedQuery = $pdo->prepare(
            'SELECT due_date FROM rental_obligations WHERE tenant_id = :tenant_id AND billing_month = :period_start'
        );
        $selectedQuery->execute([':tenant_id' => $tenantId, ':period_start' => $selectedPeriod]);
        $coverageEnd = (string) $selectedQuery->fetchColumn();
    }
    $remaining = (int) $plan['remainingBalanceCents'];
    $status = (string) $plan['status'];
    $paymentUpdate = $pdo->prepare(
        'UPDATE payments SET coverage_end = :coverage_end, rent_due_snapshot = :rent_due,
            previous_balance_snapshot = :previous_balance, late_fee_snapshot = :late_fee,
            total_due_snapshot = :total_due, paid_before_snapshot = :paid_before,
            remaining_balance_snapshot = :remaining, payment_status_snapshot = :payment_status
         WHERE id = :payment_id AND status = \'confirmed\''
    );
    $paymentUpdate->execute([
        ':coverage_end' => $coverageEnd,
        ':rent_due' => bamstay_money((int) $plan['rentDueCents']),
        ':previous_balance' => bamstay_money((int) $plan['previousBalanceCents']),
        ':late_fee' => bamstay_money((int) $plan['lateFeeCents']),
        ':total_due' => bamstay_money((int) $plan['totalDueCents']),
        ':paid_before' => bamstay_money((int) $plan['paidBeforeCents']),
        ':remaining' => bamstay_money($remaining),
        ':payment_status' => $status,
        ':payment_id' => $paymentId,
    ]);

    return $plan + ['coverageEnd' => $coverageEnd, 'status' => $status];
}

function bamstay_obligation_totals(PDO $pdo, int $obligationId, string $due, string $today): array
{
    $payment = $pdo->prepare(
        "SELECT COALESCE(SUM(pa.amount_allocated), 0)
         FROM payment_allocations pa JOIN payments p ON p.id = pa.payment_id
         WHERE pa.obligation_id = :obligation_id AND p.status = 'confirmed'"
    );
    $payment->execute([':obligation_id' => $obligationId]);
    $confirmed = bamstay_parse_amount((string) $payment->fetchColumn()) ?? 0;
    $credit = $pdo->prepare(
        "SELECT COALESCE(SUM(ca.amount_allocated), 0)
         FROM tenant_credit_allocations ca
         JOIN tenant_credits c ON c.id = ca.tenant_credit_id
         JOIN payments source ON source.id = c.source_payment_id AND source.status = 'confirmed'
         WHERE ca.obligation_id = :obligation_id"
    );
    $credit->execute([':obligation_id' => $obligationId]);
    $creditApplied = bamstay_parse_amount((string) $credit->fetchColumn()) ?? 0;
    $pending = $pdo->prepare(
        "SELECT COALESCE(SUM(amount_received), 0) FROM payments
         WHERE obligation_id = :obligation_id AND status = 'pending'"
    );
    $pending->execute([':obligation_id' => $obligationId]);
    $pendingAmount = bamstay_parse_amount((string) $pending->fetchColumn()) ?? 0;
    $obligation = $pdo->prepare('SELECT amount_due, late_fee FROM rental_obligations WHERE id = :id');
    $obligation->execute([':id' => $obligationId]);
    $dueAmounts = $obligation->fetch();
    if ($dueAmounts === false) {
        throw new RuntimeException('Rental obligation was not found.');
    }
    $totalDue = bamstay_parse_amount((string) $dueAmounts['amount_due']) ?? 0;
    $remaining = max(0, $totalDue - $confirmed - $creditApplied);
    if ($remaining === 0) {
        $status = 'Fully Paid';
    } elseif ($due < $today) {
        $status = 'Overdue';
    } elseif ($confirmed + $creditApplied > 0) {
        $status = 'Partially Paid';
    } else {
        $status = 'Unpaid';
    }
    return [
        'confirmed' => $confirmed,
        'creditApplied' => $creditApplied,
        'pending' => $pendingAmount,
        'remaining' => $remaining,
        'status' => $status,
    ];
}

function bamstay_payment_summary(PDO $pdo): array
{
    $collected = $pdo->query(
        "SELECT COALESCE(SUM(amount_received), 0) FROM payments WHERE status = 'confirmed'"
    );
    $obligations = bamstay_obligation_rows($pdo);

    $outstanding = 0;
    $overdue = 0;
    $overdueTenants = [];
    $pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE status = 'pending'")->fetchColumn();
    $unpaidObligationCount = 0;
    $today = (new DateTimeImmutable('today'))->format('Y-m-d');
    foreach ($obligations as $row) {
        if ((string) $row['billing_month'] > $today) {
            continue;
        }
        $remaining = (int) $row['remaining_cents'];
        $outstanding += $remaining;
        if ($remaining > 0) {
            $unpaidObligationCount++;
        }
        if ($remaining > 0 && (string) $row['due_date'] < $today) {
            $overdue += $remaining;
            $overdueTenants[(int) $row['tenant_id']] = true;
        }
    }
    $pendingSubmissionCount = (int) $pdo->query("SELECT COUNT(*) FROM payment_submissions WHERE status = 'pending'")->fetchColumn();
    return [
        'totalCollected' => (string) $collected->fetchColumn(),
        'outstandingBalance' => bamstay_money($outstanding),
        'overdueAmount' => bamstay_money($overdue),
        'overdueTenantCount' => count($overdueTenants),
        'pendingCount' => $pendingCount + $pendingSubmissionCount,
        'unpaidObligationCount' => $unpaidObligationCount,
    ];
}

function bamstay_tenant_current_billing(PDO $pdo, array $tenant, string $today): ?array
{
    $periodStart = bamstay_rental_period_start_for_date((string) $tenant['move_in_date'], $today);
    if ($periodStart > $today) {
        return null;
    }
    $periodQuery = $pdo->prepare(
        'SELECT id, billing_month, amount_due, late_fee, due_date
         FROM rental_obligations WHERE tenant_id = :tenant_id AND billing_month = :billing_month'
    );
    $periodQuery->execute([':tenant_id' => (int) $tenant['id'], ':billing_month' => $periodStart]);
    $obligation = $periodQuery->fetch();
    if ($obligation === false) {
        throw new RuntimeException('The current rental obligation has not been initialized.');
    }

    $rows = bamstay_obligation_rows($pdo, (int) $tenant['id']);
    $previousBalance = 0;
    $periodPaidBefore = 0;
    $hasOverduePreviousBalance = false;
    foreach ($rows as $row) {
        if ((string) $row['billing_month'] < $periodStart) {
            $previousBalance += (int) $row['remaining_cents'];
            $hasOverduePreviousBalance = $hasOverduePreviousBalance
                || ((int) $row['remaining_cents'] > 0 && (string) $row['due_date'] < $today);
        } elseif ((string) $row['billing_month'] === $periodStart) {
            $periodPaidBefore = (int) $row['payment_amount_cents'] + (int) $row['credit_amount_cents'];
        }
    }
    $rentDue = bamstay_parse_amount((string) $obligation['amount_due']) ?? 0;
    $lateFee = 0;
    $totalDue = $previousBalance + $rentDue;
    $remaining = max(0, $totalDue - $periodPaidBefore);
    if ($remaining === 0) {
        $status = 'Fully Paid';
    } elseif ($hasOverduePreviousBalance || (string) $obligation['due_date'] < $today) {
        $status = 'Overdue';
    } elseif ($periodPaidBefore > 0) {
        $status = 'Partially Paid';
    } else {
        $status = 'Unpaid';
    }
    return [
        'billingPeriod' => (string) $obligation['billing_month'],
        'coverageEnd' => (string) $obligation['due_date'],
        'dueDate' => (string) $obligation['due_date'],
        'rentDue' => bamstay_money($rentDue),
        'previousBalance' => bamstay_money($previousBalance),
        'lateFee' => bamstay_money($lateFee),
        'totalDue' => bamstay_money($totalDue),
        'amountPaid' => bamstay_money($periodPaidBefore),
        'remainingBalance' => bamstay_money($remaining),
        'creditBalance' => bamstay_money(bamstay_tenant_credit_balance($pdo, (int) $tenant['id'])),
        'status' => $status,
    ];
}
