<?php

namespace App\Services;

use App\Models\Disbursement;
use App\Models\DisbursementItem;
use App\Models\Guardian;
use App\Models\Orphan;
use App\Models\PaymentMethod;
use App\Models\ReceiptItem;
use App\Models\TreasuryTransaction;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\BusinessTimezone;
use App\Support\DisbursementNumberGenerator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Central Phase 04 service for orphan entitlements, atomic FIFO disbursements, and reversals.
 *
 * Lock order (deadlock-free with Phase 03 ReversalService::reverseAllocation()):
 * - disburse(): orphans -> guardians -> active receipt_items (id ASC) -> active disbursement_items (id ASC)
 * - reverse():  orphans -> original disbursement -> child disbursement_items (id ASC)
 *
 * FIFO ordering is performed in memory AFTER locking receipt_items by id ASC.
 */
class DisbursementService
{
    public const MAX_ATTEMPTS = 5;

    public const MAX_DECIMAL_AMOUNT = '9999999999.99';

    public function __construct(
        private readonly DisbursementNumberGenerator $numberGenerator,
    ) {}

    /**
     * Authoritative entitlement contract (all exact BCMath decimal strings, scale 2).
     * Negative balances are returned as-is and never clamped to zero.
     *
     * @return array{allocated_total: string, disbursed_total: string, available_restricted_balance: string}
     */
    public function entitlements(int|Orphan $orphan): array
    {
        $orphanId = $orphan instanceof Orphan ? $orphan->id : $orphan;

        $allocatedSum = DB::table('receipt_items')
            ->where('orphan_id', $orphanId)
            ->where('is_active', 1)
            ->selectRaw('COALESCE(SUM(orphan_share), 0) AS total_allocated')
            ->value('total_allocated');

        $allocatedTotal = $this->normalizeDecimal($allocatedSum ?? '0.00');

        $disbursedSum = DB::table('disbursement_items')
            ->join('disbursements', 'disbursements.id', '=', 'disbursement_items.disbursement_id')
            ->where('disbursements.orphan_id', $orphanId)
            ->where('disbursements.status', 'posted')
            ->whereNull('disbursements.reversed_disbursement_id')
            ->where('disbursement_items.is_active', 1)
            ->selectRaw('COALESCE(SUM(disbursement_items.amount), 0) AS total_disbursed')
            ->value('total_disbursed');

        $disbursedTotal = $this->normalizeDecimal($disbursedSum ?? '0.00');

        return [
            'allocated_total' => $allocatedTotal,
            'disbursed_total' => $disbursedTotal,
            'available_restricted_balance' => bcsub($allocatedTotal, $disbursedTotal, 2),
        ];
    }

    /**
     * Per-period (billing_year, billing_month) breakdown of allocated vs disbursed restricted funds.
     *
     * @return array<int, array{
     *   billing_year: int,
     *   billing_month: int,
     *   period: string,
     *   allocated_amount: string,
     *   disbursed_amount: string,
     *   remaining_amount: string,
     *   state: 'disbursed'|'partial'|'available'
     * }>
     */
    public function monthBreakdown(int|Orphan $orphan): array
    {
        $orphanId = $orphan instanceof Orphan ? $orphan->id : $orphan;

        $allocRows = DB::table('receipt_items')
            ->where('orphan_id', $orphanId)
            ->where('is_active', 1)
            ->whereNotNull('billing_year')
            ->whereNotNull('billing_month')
            ->selectRaw('billing_year, billing_month, COALESCE(SUM(orphan_share), 0) AS allocated_total')
            ->groupBy('billing_year', 'billing_month')
            ->orderBy('billing_year')
            ->orderBy('billing_month')
            ->get();

        if ($allocRows->isEmpty()) {
            return [];
        }

        $disbRows = DB::table('disbursement_items')
            ->join('disbursements', 'disbursements.id', '=', 'disbursement_items.disbursement_id')
            ->where('disbursements.orphan_id', $orphanId)
            ->where('disbursements.status', 'posted')
            ->whereNull('disbursements.reversed_disbursement_id')
            ->where('disbursement_items.is_active', 1)
            ->whereNotNull('disbursement_items.billing_year')
            ->whereNotNull('disbursement_items.billing_month')
            ->selectRaw('disbursement_items.billing_year, disbursement_items.billing_month, COALESCE(SUM(disbursement_items.amount), 0) AS disbursed_total')
            ->groupBy('disbursement_items.billing_year', 'disbursement_items.billing_month')
            ->get();

        $disbMap = [];
        foreach ($disbRows as $row) {
            $key = sprintf('%04d-%02d', (int) $row->billing_year, (int) $row->billing_month);
            $disbMap[$key] = $this->normalizeDecimal($row->disbursed_total);
        }

        $result = [];
        foreach ($allocRows as $row) {
            $year = (int) $row->billing_year;
            $month = (int) $row->billing_month;
            $period = sprintf('%04d-%02d', $year, $month);
            $allocated = $this->normalizeDecimal($row->allocated_total);
            $disbursed = $disbMap[$period] ?? '0.00';
            $remaining = bcsub($allocated, $disbursed, 2);

            if (bccomp($remaining, '0.00', 2) <= 0) {
                $state = 'disbursed';
            } elseif (bccomp($disbursed, '0.00', 2) > 0) {
                $state = 'partial';
            } else {
                $state = 'available';
            }

            $result[] = [
                'billing_year' => $year,
                'billing_month' => $month,
                'period' => $period,
                'allocated_amount' => $allocated,
                'disbursed_amount' => $disbursed,
                'remaining_amount' => bccomp($remaining, '0.00', 2) < 0 ? '0.00' : $remaining,
                'state' => $state,
            ];
        }

        return $result;
    }

    /**
     * Atomically disburse restricted funds to an orphan's guardian using FIFO allocation
     * across active base and top_up receipt_items (BR-04, BR-12, BR-14, BR-17, AC1-AC4).
     *
     * @param  array<string, mixed>  $data
     */
    public function disburse(array $data, User $actor, ?string $ipAddress = null): Disbursement
    {
        $selectedPeriods = [];
        foreach (($data['selected_periods'] ?? []) as $p) {
            $y = (int) ($p['billing_year'] ?? 0);
            $m = (int) ($p['billing_month'] ?? 0);
            if ($y >= 2000 && $m >= 1 && $m <= 12) {
                $selectedPeriods[sprintf('%04d-%02d', $y, $m)] = true;
            }
        }
        $useSelectedPeriods = $selectedPeriods !== [];

        $amount = $useSelectedPeriods
            ? '0.00'
            : $this->validatePositiveDecimal($data['total_amount'] ?? null, 'total_amount', 'قيمة الصرف');
        $disbursementDate = trim((string) ($data['disbursement_date'] ?? ''));
        $exceptionNote = trim((string) ($data['exception_note'] ?? ''));
        $notes = trim((string) ($data['notes'] ?? ''));
        $year = (int) BusinessTimezone::now()->year;

        $lastException = null;

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(function () use ($data, $amount, $useSelectedPeriods, $selectedPeriods, $disbursementDate, $exceptionNote, $notes, $actor, $ipAddress, $year, $attempt): Disbursement {
                    // 1. Lock orphan row FIRST.
                    $orphan = Orphan::query()
                        ->whereKey((int) $data['orphan_id'])
                        ->lockForUpdate()
                        ->firstOrFail();

                    // 2. Re-fetch and lock guardian row (auto-inherit current guardian when omitted).
                    if (! empty($data['guardian_id'])) {
                        $guardian = Guardian::query()
                            ->whereKey((int) $data['guardian_id'])
                            ->lockForUpdate()
                            ->firstOrFail();
                    } else {
                        $guardian = Guardian::query()
                            ->where('orphan_id', $orphan->id)
                            ->where('is_current', true)
                            ->lockForUpdate()
                            ->first();

                        if ($guardian === null) {
                            throw ValidationException::withMessages([
                                'guardian_id' => 'لا يوجد مسؤول حالي مسجّل لهذا اليتيم. يرجى تعيين مسؤول أولاً.',
                            ]);
                        }
                    }

                    if ($guardian->orphan_id !== $orphan->id) {
                        throw ValidationException::withMessages([
                            'guardian_id' => 'المسؤول المحدد لا يتبع لهذا اليتيم.',
                        ]);
                    }

                    // BR-04: Non-current guardian requires disbursements.approve_exception + mandatory exception_note.
                    if (! $guardian->is_current) {
                        if (! $actor->can('approveException', Disbursement::class)) {
                            throw new HttpException(
                                403,
                                'لا تملك صلاحية اعتماد الصرف لمسؤول غير حالي.',
                            );
                        }

                        if (mb_strlen($exceptionNote) < 3) {
                            throw ValidationException::withMessages([
                                'exception_note' => 'يجب كتابة سبب الاستثناء (3 أحرف على الأقل) عند الصرف لمسؤول غير حالي.',
                            ]);
                        }
                    }

                    // 3. Re-validate active payment method inside the transaction.
                    $paymentMethod = PaymentMethod::query()->find((int) $data['payment_method_id']);
                    if ($paymentMethod === null || ! $paymentMethod->is_active) {
                        throw ValidationException::withMessages([
                            'payment_method_id' => 'وسيلة الدفع المحددة غير موجودة أو غير مفعّلة.',
                        ]);
                    }

                    // 4. Lock active receipt_items by id ASC (consistent with Phase 03 ReversalService::reverseAllocation()).
                    $lockedReceiptItems = ReceiptItem::query()
                        ->where('orphan_id', $orphan->id)
                        ->where('is_active', true)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    $receiptItemIds = $lockedReceiptItems->pluck('id')->all();

                    // 5. Lock existing active disbursement_items for those receipt_items by id ASC.
                    $disbursedByReceiptItem = [];
                    if ($receiptItemIds !== []) {
                        $activeDisbItems = DB::table('disbursement_items')
                            ->join('disbursements', 'disbursements.id', '=', 'disbursement_items.disbursement_id')
                            ->whereIn('disbursement_items.receipt_item_id', $receiptItemIds)
                            ->where('disbursements.status', 'posted')
                            ->whereNull('disbursements.reversed_disbursement_id')
                            ->where('disbursement_items.is_active', 1)
                            ->orderBy('disbursement_items.id')
                            ->lockForUpdate()
                            ->get(['disbursement_items.receipt_item_id', 'disbursement_items.amount']);

                        foreach ($activeDisbItems as $row) {
                            $rid = (int) $row->receipt_item_id;
                            $current = $disbursedByReceiptItem[$rid] ?? '0.00';
                            $disbursedByReceiptItem[$rid] = bcadd($current, $this->normalizeDecimal($row->amount), 2);
                        }
                    }

                    // Check authoritative restricted balance AFTER acquiring all locks.
                    $entitlements = $this->entitlements($orphan);

                    // Sort locked receipt_items in memory for FIFO processing: (billing_year, billing_month, id).
                    $fifoItems = $lockedReceiptItems
                        ->sortBy([
                            ['billing_year', 'asc'],
                            ['billing_month', 'asc'],
                            ['id', 'asc'],
                        ])
                        ->values();

                    if ($useSelectedPeriods) {
                        $fifoItems = $fifoItems->filter(function (ReceiptItem $item) use ($selectedPeriods): bool {
                            if ($item->billing_year === null || $item->billing_month === null) {
                                return false;
                            }
                            $key = sprintf('%04d-%02d', (int) $item->billing_year, (int) $item->billing_month);

                            return isset($selectedPeriods[$key]);
                        })->values();

                        $computedAmount = '0.00';
                        foreach ($fifoItems as $item) {
                            $itemShare = $this->normalizeDecimal($item->orphan_share);
                            $alreadyDisbursed = $disbursedByReceiptItem[$item->id] ?? '0.00';
                            $remainingOnLine = bcsub($itemShare, $alreadyDisbursed, 2);
                            if (bccomp($remainingOnLine, '0.00', 2) > 0) {
                                $computedAmount = bcadd($computedAmount, $remainingOnLine, 2);
                            }
                        }

                        if (bccomp($computedAmount, '0.00', 2) <= 0) {
                            throw ValidationException::withMessages([
                                'selected_periods' => 'الأشهر المحددة تم صرفها بالكامل أو لا تحتوي على رصيد متاح.',
                            ]);
                        }

                        $amount = $computedAmount;
                    }

                    if (bccomp($entitlements['available_restricted_balance'], $amount, 2) < 0) {
                        throw ValidationException::withMessages([
                            'total_amount' => "الرصيد المقيّد المتاح ({$entitlements['available_restricted_balance']}) لا يكفي لصرف ({$amount}).",
                        ]);
                    }

                    $disbursementNumber = $this->numberGenerator->next($year, $attempt);

                    $disbursement = Disbursement::create([
                        'disbursement_number' => $disbursementNumber,
                        'orphan_id' => $orphan->id,
                        'guardian_id' => $guardian->id,
                        'payment_method_id' => $paymentMethod->id,
                        'disbursement_date' => $disbursementDate,
                        'total_amount' => $amount,
                        'status' => 'posted',
                        'reversed_disbursement_id' => null,
                        'reversal_reason' => null,
                        'exception_note' => ! $guardian->is_current ? $exceptionNote : ($exceptionNote !== '' ? $exceptionNote : null),
                        'created_by' => $actor->id,
                        'notes' => $notes !== '' ? $notes : null,
                    ]);

                    $remainingToDisburse = $amount;
                    $allocatedItemsSum = '0.00';
                    $createdItems = [];

                    foreach ($fifoItems as $item) {
                        if (bccomp($remainingToDisburse, '0.00', 2) <= 0) {
                            break;
                        }

                        $itemShare = $this->normalizeDecimal($item->orphan_share);
                        $alreadyDisbursed = $disbursedByReceiptItem[$item->id] ?? '0.00';
                        $remainingOnLine = bcsub($itemShare, $alreadyDisbursed, 2);

                        if (bccomp($remainingOnLine, '0.00', 2) <= 0) {
                            continue;
                        }

                        $take = bccomp($remainingToDisburse, $remainingOnLine, 2) <= 0
                            ? $remainingToDisburse
                            : $remainingOnLine;

                        if (bccomp($take, '0.00', 2) <= 0 || bccomp($take, $remainingOnLine, 2) > 0) {
                            throw new RuntimeException("Invalid FIFO take amount {$take} for receipt_item {$item->id} (remaining={$remainingOnLine}).");
                        }

                        $disbItem = DisbursementItem::create([
                            'disbursement_id' => $disbursement->id,
                            'receipt_item_id' => $item->id,
                            'billing_year' => $item->billing_year,
                            'billing_month' => $item->billing_month,
                            'amount' => $take,
                            'is_active' => true,
                        ]);

                        $createdItems[] = [
                            'disbursement_item_id' => $disbItem->id,
                            'receipt_item_id' => $item->id,
                            'billing_year' => $item->billing_year,
                            'billing_month' => $item->billing_month,
                            'amount' => $take,
                        ];

                        $allocatedItemsSum = bcadd($allocatedItemsSum, $take, 2);
                        $remainingToDisburse = bcsub($remainingToDisburse, $take, 2);
                    }

                    // Mandatory FIFO reconciliation invariants before posting treasury or audit.
                    if (
                        bccomp($remainingToDisburse, '0.00', 2) !== 0
                        || bccomp($allocatedItemsSum, $amount, 2) !== 0
                        || $createdItems === []
                    ) {
                        throw new RuntimeException(
                            "FIFO reconciliation failed for disbursement {$disbursementNumber}: expected={$amount}, allocated={$allocatedItemsSum}, remaining={$remainingToDisburse}.",
                        );
                    }

                    TreasuryTransaction::create([
                        'direction' => 'out',
                        'fund_bucket' => 'orphan_restricted',
                        'transaction_type' => 'disbursement',
                        'is_internal_transfer' => false,
                        'transfer_group_id' => null,
                        'reversed_transfer_group_id' => null,
                        'reference_type' => 'disbursement',
                        'reference_id' => $disbursement->id,
                        'payment_method_id' => $paymentMethod->id,
                        'amount' => $amount,
                        'transaction_date' => $disbursementDate,
                        'billing_year' => null,
                        'billing_month' => null,
                        'created_by' => $actor->id,
                        'notes' => $notes !== '' ? $notes : null,
                    ]);

                    AuditLogger::log(
                        action: 'disbursement.posted',
                        entityType: 'disbursement',
                        entityId: $disbursement->id,
                        oldValues: null,
                        newValues: [
                            'disbursement_number' => $disbursement->disbursement_number,
                            'orphan_id' => $orphan->id,
                            'guardian_id' => $guardian->id,
                            'is_exception' => ! $guardian->is_current,
                            'exception_note' => $disbursement->exception_note,
                            'payment_method_id' => $paymentMethod->id,
                            'total_amount' => $amount,
                            'items' => $createdItems,
                        ],
                        userId: $actor->id,
                        ipAddress: $ipAddress,
                    );

                    return $disbursement;
                });
            } catch (QueryException $e) {
                if ($this->numberGenerator->isUniqueDisbursementNumberViolation($e)) {
                    $lastException = $e;

                    continue;
                }

                throw $e;
            }
        }

        throw new RuntimeException('Failed to generate a unique disbursement number after maximum retry attempts.', 0, $lastException);
    }

    /**
     * Full non-destructive reversal of a posted disbursement (BR-18, AC6).
     *
     * Lock order: orphans -> original disbursement -> child disbursement_items (id ASC).
     */
    public function reverse(
        Disbursement $disbursement,
        string $reason,
        User $actor,
        ?string $ipAddress = null,
    ): Disbursement {
        $trimmedReason = trim($reason);
        $now = BusinessTimezone::now();
        $transactionDate = $now->format('Y-m-d');
        $year = (int) $now->year;

        $lastException = null;

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(function () use ($disbursement, $trimmedReason, $actor, $ipAddress, $transactionDate, $year, $attempt): Disbursement {
                    // 1. Lock parent orphan row FIRST (same top lock as disburse()).
                    $orphan = Orphan::query()
                        ->whereKey($disbursement->orphan_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    // 2. Re-fetch and lock original disbursement row.
                    $original = Disbursement::query()
                        ->whereKey($disbursement->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($original->reversed_disbursement_id !== null) {
                        throw new HttpException(409, 'لا يمكن عكس سجل عكس؛ يجب تحديد الصرف الأصلي.');
                    }

                    if ($original->status !== 'posted') {
                        throw new HttpException(409, 'هذا الصرف معكوس مسبقاً.');
                    }

                    $alreadyHasReversal = Disbursement::query()
                        ->where('reversed_disbursement_id', $original->id)
                        ->exists();

                    if ($alreadyHasReversal) {
                        throw new HttpException(409, 'هذا الصرف معكوس مسبقاً.');
                    }

                    $totalAmount = $this->normalizeDecimal($original->total_amount);
                    if (bccomp($totalAmount, '0.00', 2) <= 0) {
                        throw new RuntimeException("Original disbursement {$original->id} has non-positive total_amount {$totalAmount}.");
                    }

                    // 3. Lock child disbursement_items ordered by id ASC.
                    $lockedItems = DisbursementItem::query()
                        ->where('disbursement_id', $original->id)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    $original->forceFill([
                        'status' => 'reversed',
                        'reversal_reason' => $trimmedReason,
                    ])->save();

                    foreach ($lockedItems as $item) {
                        $item->forceFill(['is_active' => false])->save();
                    }

                    $reversalNumber = $this->numberGenerator->next($year, $attempt);

                    // Preserve original payment_method_id even if deactivated later.
                    $reversal = Disbursement::create([
                        'disbursement_number' => $reversalNumber,
                        'orphan_id' => $orphan->id,
                        'guardian_id' => $original->guardian_id,
                        'payment_method_id' => $original->payment_method_id,
                        'disbursement_date' => $transactionDate,
                        'total_amount' => $totalAmount,
                        'status' => 'posted',
                        'reversed_disbursement_id' => $original->id,
                        'reversal_reason' => $trimmedReason,
                        'exception_note' => null,
                        'created_by' => $actor->id,
                        'notes' => null,
                    ]);

                    TreasuryTransaction::create([
                        'direction' => 'in',
                        'fund_bucket' => 'orphan_restricted',
                        'transaction_type' => 'disbursement_reversal',
                        'is_internal_transfer' => false,
                        'transfer_group_id' => null,
                        'reversed_transfer_group_id' => null,
                        'reference_type' => 'disbursement',
                        'reference_id' => $reversal->id,
                        'payment_method_id' => $original->payment_method_id,
                        'amount' => $totalAmount,
                        'transaction_date' => $transactionDate,
                        'billing_year' => null,
                        'billing_month' => null,
                        'created_by' => $actor->id,
                        'notes' => $trimmedReason,
                    ]);

                    AuditLogger::log(
                        action: 'disbursement.reversed',
                        entityType: 'disbursement',
                        entityId: $reversal->id,
                        oldValues: [
                            'original_disbursement_id' => $original->id,
                            'original_status' => 'posted',
                        ],
                        newValues: [
                            'reversal_disbursement_number' => $reversal->disbursement_number,
                            'reversed_disbursement_id' => $original->id,
                            'orphan_id' => $orphan->id,
                            'total_amount' => $totalAmount,
                            'reversal_reason' => $trimmedReason,
                        ],
                        userId: $actor->id,
                        ipAddress: $ipAddress,
                    );

                    return $reversal;
                });
            } catch (QueryException $e) {
                // Never retry duplicate reversal violations -> HTTP 409 immediately.
                if ($this->numberGenerator->isUniqueReversedDisbursementViolation($e)) {
                    throw new HttpException(409, 'هذا الصرف معكوس مسبقاً في عملية متزامنة.', $e);
                }

                // Retry strictly for disbursement_number collisions.
                if ($this->numberGenerator->isUniqueDisbursementNumberViolation($e)) {
                    $lastException = $e;

                    continue;
                }

                throw $e;
            }
        }

        throw new RuntimeException('Failed to generate a unique reversal disbursement number after maximum retry attempts.', 0, $lastException);
    }

    private function validatePositiveDecimal(mixed $rawValue, string $field, string $label): string
    {
        if (! is_string($rawValue) && ! is_numeric($rawValue)) {
            throw ValidationException::withMessages([
                $field => "{$label} يجب أن يكون رقماً عشرياً صالحاً.",
            ]);
        }

        $trimmed = trim((string) $rawValue);
        if (preg_match('/^\d+(\.\d{1,2})?$/', $trimmed) !== 1) {
            throw ValidationException::withMessages([
                $field => "{$label} يجب أن يكون رقماً موجباً بحد أقصى خانتين عشريتين.",
            ]);
        }

        $normalized = bcadd($trimmed, '0.00', 2);

        if (bccomp($normalized, '0.00', 2) <= 0) {
            throw ValidationException::withMessages([
                $field => "{$label} يجب أن يكون أكبر من الصفر.",
            ]);
        }

        if (bccomp($normalized, self::MAX_DECIMAL_AMOUNT, 2) > 0) {
            throw ValidationException::withMessages([
                $field => "{$label} يتجاوز الحد الأقصى المسموح به.",
            ]);
        }

        return $normalized;
    }

    private function normalizeDecimal(mixed $value): string
    {
        $str = trim((string) $value);
        if ($str === '') {
            return '0.00';
        }

        return bcadd($str, '0.00', 2);
    }
}
