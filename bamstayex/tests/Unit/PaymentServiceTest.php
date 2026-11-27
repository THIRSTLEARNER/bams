<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'payment_service.php';

final class PaymentServiceTest extends TestCase
{
    public function testRentalPeriodsFollowTheMoveInAnniversaryAndClampAtMonthEnd(): void
    {
        self::assertSame('2026-09-23', bamstay_rental_period_start('2026-08-23', '2026-09'));
        self::assertSame('2026-10-23', bamstay_next_rental_period_start('2026-08-23', '2026-09-23'));
        self::assertSame('2026-02-28', bamstay_rental_period_start('2026-01-31', '2026-02'));
        self::assertSame('2026-03-31', bamstay_next_rental_period_start('2026-01-31', '2026-02-28'));
        self::assertSame('2026-08-23', bamstay_rental_period_start_for_date('2026-08-23', '2026-09-22'));
        self::assertSame('2026-09-23', bamstay_rental_period_start_for_date('2026-08-23', '2026-09-23'));
    }

    public function testPaymentCoversTwoSelectedConsecutiveRentalPeriods(): void
    {
        $plan = bamstay_plan_payment_allocations([
            $this->obligation(1, '2026-08-23', 180000, '2026-09-23', 180000),
            $this->obligation(2, '2026-09-23', 180000, '2026-10-23'),
            $this->obligation(3, '2026-10-23', 180000, '2026-11-23'),
        ], 360000, '2026-09-23', '2026-08-23');

        self::assertSame([['obligationId' => 2, 'amountCents' => 180000], ['obligationId' => 3, 'amountCents' => 180000]], $plan['allocations']);
        self::assertSame(360000, $plan['rentDueCents']);
        self::assertSame('2026-11-23', $plan['coverageEnd']);
        self::assertSame(0, $plan['remainingBalanceCents']);
        self::assertSame('Fully Paid', $plan['status']);
    }

    public function testPartialPaymentPaysArrearsBeforeTheSelectedPeriod(): void
    {
        $plan = bamstay_plan_payment_allocations([
            $this->obligation(1, '2026-07-23', 180000, '2026-08-23', 130000),
            $this->obligation(2, '2026-08-23', 180000, '2026-09-23', 0, 0, 10000),
        ], 180000, '2026-08-23', '2026-08-25');

        self::assertSame(50000, $plan['previousBalanceCents']);
        self::assertSame(230000, $plan['totalDueCents']);
        self::assertSame(50000, $plan['allocations'][0]['amountCents']);
        self::assertSame(130000, $plan['allocations'][1]['amountCents']);
        self::assertSame(0, $plan['lateFeeCents']);
        self::assertSame(50000, $plan['remainingBalanceCents']);
        self::assertSame('Partially Paid', $plan['status']);
    }

    public function testLateUnpaidBalanceIsMarkedOverdue(): void
    {
        $plan = bamstay_plan_payment_allocations([
            $this->obligation(1, '2026-07-23', 180000, '2026-08-23'),
        ], 100000, '2026-07-23', '2026-09-01');

        self::assertSame(80000, $plan['remainingBalanceCents']);
        self::assertSame('Overdue', $plan['status']);
    }

    public function testLateFeesAreNotAddedToRentBalances(): void
    {
        $plan = bamstay_plan_payment_allocations([
            $this->obligation(1, '2026-08-23', 180000, '2026-09-23', 0, 0, 25000),
        ], 180000, '2026-08-23', '2026-09-01');

        self::assertSame(180000, $plan['totalDueCents']);
        self::assertSame(0, $plan['lateFeeCents']);
        self::assertSame(0, $plan['remainingBalanceCents']);
        self::assertSame('Fully Paid', $plan['status']);
    }

    public function testFullyPaidPeriodDoesNotReceiveDuplicateAllocation(): void
    {
        $plan = bamstay_plan_payment_allocations([
            $this->obligation(1, '2026-08-23', 180000, '2026-09-23', 180000),
            $this->obligation(2, '2026-09-23', 180000, '2026-10-23'),
        ], 180000, '2026-08-23', '2026-08-23');

        self::assertSame([['obligationId' => 2, 'amountCents' => 180000]], $plan['allocations']);
        self::assertSame(360000, $plan['rentDueCents']);
        self::assertSame(180000, $plan['paidBeforeCents']);
        self::assertSame(0, $plan['unappliedCents']);
    }

    public function testPaymentOnAnAlreadyPartiallyPaidPeriodUsesTheRemainingAmount(): void
    {
        $plan = bamstay_plan_payment_allocations([
            $this->obligation(1, '2026-08-23', 180000, '2026-09-23', 100000),
        ], 80000, '2026-08-23', '2026-09-01');

        self::assertSame(180000, $plan['rentDueCents']);
        self::assertSame(100000, $plan['paidBeforeCents']);
        self::assertSame(0, $plan['remainingBalanceCents']);
        self::assertSame('Fully Paid', $plan['status']);
    }

    public function testUnappliedRemainderIsReturnedInsteadOfDiscarded(): void
    {
        $plan = bamstay_plan_payment_allocations([
            $this->obligation(1, '2026-08-23', 180000, '2026-09-23'),
        ], 200000, '2026-08-23', '2026-08-23');

        self::assertSame(20000, $plan['unappliedCents']);
        self::assertSame(0, $plan['remainingBalanceCents']);
    }

    public function testPaymentThatOnlySettlesArrearsStillShowsTheCurrentPeriodBalance(): void
    {
        $plan = bamstay_plan_payment_allocations([
            $this->obligation(1, '2026-07-23', 180000, '2026-08-23', 130000),
            $this->obligation(2, '2026-08-23', 180000, '2026-09-23'),
        ], 50000, '2026-08-23', '2026-08-25');

        self::assertSame(180000, $plan['rentDueCents']);
        self::assertSame(230000, $plan['totalDueCents']);
        self::assertSame('2026-08-23', $plan['coverageEnd']);
        self::assertSame(180000, $plan['remainingBalanceCents']);
        self::assertSame('Partially Paid', $plan['status']);
    }

    public function testPaymentThroughNovemberCoversEarliestUnpaidCycleWithoutChangingPaidCycles(): void
    {
        $obligations = [
            $this->obligation(1, '2026-01-23', 100000, '2026-02-23', 100000),
            $this->obligation(2, '2026-02-23', 100000, '2026-03-23', 100000),
            $this->obligation(3, '2026-03-23', 100000, '2026-04-23', 100000),
            $this->obligation(4, '2026-04-23', 100000, '2026-05-23', 100000),
            $this->obligation(5, '2026-05-23', 100000, '2026-06-23'),
            $this->obligation(6, '2026-06-23', 100000, '2026-07-23'),
            $this->obligation(7, '2026-07-23', 100000, '2026-08-23'),
            $this->obligation(8, '2026-08-23', 100000, '2026-09-23'),
            $this->obligation(9, '2026-09-23', 100000, '2026-10-23'),
            $this->obligation(10, '2026-10-23', 100000, '2026-11-23'),
            $this->obligation(11, '2026-11-23', 100000, '2026-12-23'),
        ];

        $plan = bamstay_plan_payment_allocations($obligations, 700000, '2026-11-23', '2026-11-23');

        self::assertSame(
            [
                ['obligationId' => 5, 'amountCents' => 100000],
                ['obligationId' => 6, 'amountCents' => 100000],
                ['obligationId' => 7, 'amountCents' => 100000],
                ['obligationId' => 8, 'amountCents' => 100000],
                ['obligationId' => 9, 'amountCents' => 100000],
                ['obligationId' => 10, 'amountCents' => 100000],
                ['obligationId' => 11, 'amountCents' => 100000],
            ],
            $plan['allocations']
        );
        self::assertSame('2026-12-23', $plan['coverageEnd']);
        self::assertSame(0, $plan['remainingBalanceCents']);
        self::assertSame('Fully Paid', $plan['status']);
    }

    public function testRemainderIncludesCurrentRentWhenPaymentOnlyPartlyClearsArrears(): void
    {
        $plan = bamstay_plan_payment_allocations([
            $this->obligation(1, '2026-07-23', 180000, '2026-08-23', 130000),
            $this->obligation(2, '2026-08-23', 180000, '2026-09-23'),
        ], 10000, '2026-08-23', '2026-08-25');

        self::assertSame(50000, $plan['previousBalanceCents']);
        self::assertSame(180000, $plan['rentDueCents']);
        self::assertSame(230000, $plan['totalDueCents']);
        self::assertSame(220000, $plan['remainingBalanceCents']);
        self::assertSame('Overdue', $plan['status']);
    }

    private function obligation(
        int $id,
        string $period,
        int $amount,
        string $dueDate,
        int $paymentAmount = 0,
        int $creditAmount = 0,
        int $lateFee = 0
    ): array {
        return [
            'id' => $id,
            'billing_month' => $period,
            'amount_due_cents' => $amount,
            'late_fee_cents' => $lateFee,
            'payment_amount_cents' => $paymentAmount,
            'credit_amount_cents' => $creditAmount,
            'remaining_cents' => max(0, $amount - $paymentAmount - $creditAmount),
            'due_date' => $dueDate,
        ];
    }
}
