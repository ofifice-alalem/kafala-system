<?php

namespace App\Services;

use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\Sponsor;
use App\Models\SponsorAccountTransaction;
use App\Models\SponsorshipAllocation;
use App\Models\TreasuryTransaction;
use App\Models\User;
use App\Support\AllocationNumberGenerator;
use App\Support\AuditLogger;
use App\Support\BusinessTimezone;
use App\Support\ReceiptNumberGenerator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ReversalService
{
    public const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly AllocationNumberGenerator $allocationNumberGenerator,
        private readonly ReceiptNumberGenerator $receiptNumberGenerator,
        private readonly SponsorAccountBalance $balanceService,
    ) {}

    /**
     * Full non-destructive reversal of a posted sponsorship allocation (R7, AC5, BR-18, BR-34).
     *
     * Lock order:
     * 1. sponsors row (lockForUpdate)
     * 2. original sponsorship_allocations row (lockForUpdate)
     * 3. child receipt_items rows ordered by ascending id (lockForUpdate) [m-1]
     */
    public function reverseAllocation(
        SponsorshipAllocation $allocation,
        string $reason,
        User $actor,
        ?string $ipAddress = null,
    ): SponsorshipAllocation {
        $trimmedReason = trim($reason);
        $now = BusinessTimezone::now();
        $transactionDate = $now->format('Y-m-d');
        $year = (int) $now->year;

        $lastException = null;

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(function () use ($allocation, $trimmedReason, $actor, $ipAddress, $transactionDate, $year, $attempt): SponsorshipAllocation {
                    // 1. Lock parent sponsor row FIRST (BR-34).
                    $sponsor = Sponsor::query()
                        ->whereKey($allocation->sponsor_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    // 2. Lock original allocation row.
                    $original = SponsorshipAllocation::query()
                        ->whereKey($allocation->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($original->reversed_allocation_id !== null) {
                        throw new HttpException(409, 'لا يمكن عكس سجل عكس؛ يجب تحديد التخصيص الأصلي.');
                    }

                    if ($original->status !== 'posted') {
                        throw new HttpException(409, 'هذا التخصيص معكوس مسبقاً.');
                    }

                    // 3. m-1: Lock child receipt_items rows in ascending id order BEFORE checking disbursements.
                    $lockedItems = ReceiptItem::query()
                        ->where('allocation_id', $original->id)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    $itemIds = $lockedItems->pluck('id')->all();

                    if ($itemIds !== []) {
                        $hasActiveDisbursement = DB::table('disbursement_items')
                            ->whereIn('receipt_item_id', $itemIds)
                            ->where('is_active', 1)
                            ->exists();

                        if ($hasActiveDisbursement) {
                            throw new HttpException(
                                409,
                                'لا يمكن عكس التخصيص لوجود مبالغ مصروفة فعلياً لأحد أسطر الاستحقاق في المرحلة 04.',
                            );
                        }

                        // AMENDMENT-2027-02 rule 8: Reject reversing a base line while an active top_up
                        // belonging to ANOTHER allocation still references it.
                        $hasExternalActiveTopUp = DB::table('receipt_items')
                            ->whereIn('base_item_id', $itemIds)
                            ->where('line_kind', 'top_up')
                            ->where('is_active', 1)
                            ->where('allocation_id', '!=', $original->id)
                            ->exists();

                        if ($hasExternalActiveTopUp) {
                            throw new HttpException(
                                409,
                                'لا يمكن عكس تخصيص يحوي سطراً أساسياً مرتبطاً بدفعة تكميلية نشطة في تخصيص آخر؛ اعكس الدفعة التكميلية أولاً.',
                            );
                        }
                    }

                    // Locate original internal treasury transfer group ID.
                    $originalTransferGroupId = TreasuryTransaction::query()
                        ->where('transaction_type', 'allocation_transfer')
                        ->where('reference_type', 'sponsorship_allocation')
                        ->where('reference_id', $original->id)
                        ->where('is_internal_transfer', true)
                        ->value('transfer_group_id');

                    if (! is_string($originalTransferGroupId) || $originalTransferGroupId === '') {
                        throw new RuntimeException("Missing original transfer_group_id for allocation {$original->id}.");
                    }

                    $reversalNumber = $this->allocationNumberGenerator->next($year, $attempt);
                    $totalAmount = bcadd(trim((string) $original->total_amount), '0.00', 2);
                    $orphanShareTotal = bcadd(trim((string) $original->orphan_share_total), '0.00', 2);
                    $associationShareTotal = bcadd(trim((string) $original->association_share_total), '0.00', 2);

                    // Mark original allocation as reversed.
                    $original->forceFill([
                        'status' => 'reversed',
                        'reversal_reason' => $trimmedReason,
                        'reversed_at' => now(),
                    ])->save();

                    // Deactivate all child receipt_items so those orphan-months become re-allocatable.
                    foreach ($lockedItems as $item) {
                        $item->forceFill(['is_active' => false])->save();
                    }

                    // Create separate compensating reversal allocation row (reversed_allocation_id = original.id).
                    $reversal = SponsorshipAllocation::create([
                        'allocation_number' => $reversalNumber,
                        'sponsor_id' => $sponsor->id,
                        'total_amount' => $totalAmount,
                        'orphan_share_total' => $orphanShareTotal,
                        'association_share_total' => $associationShareTotal,
                        'status' => 'posted',
                        'reversed_allocation_id' => $original->id,
                        'reversal_reason' => $trimmedReason,
                        'created_by' => $actor->id,
                        'posted_at' => now(),
                        'reversed_at' => null,
                        'notes' => null,
                    ]);

                    // Credit sponsor ledger (reference_id = reversal row ID).
                    SponsorAccountTransaction::create([
                        'sponsor_id' => $sponsor->id,
                        'transaction_type' => 'allocation_reversal',
                        'direction' => 'credit',
                        'amount' => $totalAmount,
                        'reference_type' => 'sponsorship_allocation',
                        'reference_id' => $reversal->id,
                        'reason' => $trimmedReason,
                        'created_by' => $actor->id,
                    ]);

                    // Mirror balanced internal treasury transfer legs under a NEW transfer_group_id
                    // linked to the original group via reversed_transfer_group_id.
                    $reversalTransferGroupId = (string) Str::uuid();
                    $sumIn = '0.00';
                    $sumOut = '0.00';

                    TreasuryTransaction::create([
                        'direction' => 'in',
                        'fund_bucket' => 'sponsor_unallocated',
                        'transaction_type' => 'allocation_reversal',
                        'is_internal_transfer' => true,
                        'transfer_group_id' => $reversalTransferGroupId,
                        'reversed_transfer_group_id' => $originalTransferGroupId,
                        'reference_type' => 'sponsorship_allocation',
                        'reference_id' => $reversal->id,
                        'payment_method_id' => null,
                        'amount' => $totalAmount,
                        'transaction_date' => $transactionDate,
                        'billing_year' => null,
                        'billing_month' => null,
                        'created_by' => $actor->id,
                        'notes' => $trimmedReason,
                    ]);
                    $sumIn = bcadd($sumIn, $totalAmount, 2);

                    if (bccomp($orphanShareTotal, '0.00', 2) > 0) {
                        TreasuryTransaction::create([
                            'direction' => 'out',
                            'fund_bucket' => 'orphan_restricted',
                            'transaction_type' => 'allocation_reversal',
                            'is_internal_transfer' => true,
                            'transfer_group_id' => $reversalTransferGroupId,
                            'reversed_transfer_group_id' => $originalTransferGroupId,
                            'reference_type' => 'sponsorship_allocation',
                            'reference_id' => $reversal->id,
                            'payment_method_id' => null,
                            'amount' => $orphanShareTotal,
                            'transaction_date' => $transactionDate,
                            'billing_year' => null,
                            'billing_month' => null,
                            'created_by' => $actor->id,
                            'notes' => $trimmedReason,
                        ]);
                        $sumOut = bcadd($sumOut, $orphanShareTotal, 2);
                    }

                    if (bccomp($associationShareTotal, '0.00', 2) > 0) {
                        TreasuryTransaction::create([
                            'direction' => 'out',
                            'fund_bucket' => 'association_general',
                            'transaction_type' => 'allocation_reversal',
                            'is_internal_transfer' => true,
                            'transfer_group_id' => $reversalTransferGroupId,
                            'reversed_transfer_group_id' => $originalTransferGroupId,
                            'reference_type' => 'sponsorship_allocation',
                            'reference_id' => $reversal->id,
                            'payment_method_id' => null,
                            'amount' => $associationShareTotal,
                            'transaction_date' => $transactionDate,
                            'billing_year' => null,
                            'billing_month' => null,
                            'created_by' => $actor->id,
                            'notes' => $trimmedReason,
                        ]);
                        $sumOut = bcadd($sumOut, $associationShareTotal, 2);
                    }

                    if (bccomp($sumIn, $sumOut, 2) !== 0) {
                        throw new RuntimeException("Unbalanced reversal treasury transfer group {$reversalTransferGroupId}: in={$sumIn}, out={$sumOut}");
                    }

                    AuditLogger::log(
                        action: 'allocation.reversed',
                        entityType: 'sponsorship_allocation',
                        entityId: $original->id,
                        oldValues: ['status' => 'posted'],
                        newValues: [
                            'status' => 'reversed',
                            'reversal_allocation_id' => $reversal->id,
                            'reversal_allocation_number' => $reversal->allocation_number,
                            'total_amount' => $totalAmount,
                            'transfer_group_id' => $reversalTransferGroupId,
                            'reversed_transfer_group_id' => $originalTransferGroupId,
                            'deactivated_receipt_item_ids' => $itemIds,
                        ],
                        reason: $trimmedReason,
                        userId: $actor->id,
                        ipAddress: $ipAddress,
                    );

                    return $reversal;
                });
            } catch (QueryException $e) {
                if ($this->allocationNumberGenerator->isUniqueAllocationNumberViolation($e)) {
                    $lastException = $e;

                    continue;
                }

                if ($this->allocationNumberGenerator->isUniqueReversedAllocationViolation($e)) {
                    throw new HttpException(409, 'تم عكس هذا التخصيص مسبقاً في عملية متزامنة.', $e);
                }

                throw $e;
            }
        }

        throw new RuntimeException('Failed to generate a unique reversal allocation number after maximum retry attempts.', 0, $lastException);
    }

    /**
     * Full non-destructive reversal of a posted sponsor deposit receipt (R7, AC5, Unallocate-First).
     *
     * Lock order:
     * 1. sponsors row (lockForUpdate)
     * 2. original receipts row (lockForUpdate)
     */
    public function reverseDeposit(
        Receipt $receipt,
        string $reason,
        User $actor,
        ?string $ipAddress = null,
    ): Receipt {
        $trimmedReason = trim($reason);
        $now = BusinessTimezone::now();
        $transactionDate = $now->format('Y-m-d');
        $year = (int) $now->year;

        $lastException = null;

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(function () use ($receipt, $trimmedReason, $actor, $ipAddress, $transactionDate, $year, $attempt): Receipt {
                    // 1. Lock parent sponsor row FIRST (BR-34).
                    $sponsor = Sponsor::query()
                        ->whereKey($receipt->sponsor_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    // 2. Lock original receipt row.
                    $original = Receipt::query()
                        ->whereKey($receipt->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($original->reversed_receipt_id !== null) {
                        throw new HttpException(409, 'لا يمكن عكس إيصال عكس؛ يجب تحديد الإيصال الأصلي.');
                    }

                    if ($original->status !== 'posted') {
                        throw new HttpException(409, 'هذا الإيصال معكوس مسبقاً.');
                    }

                    $totalAmount = bcadd(trim((string) $original->total_amount), '0.00', 2);

                    // Unallocate-First + pending_reserved protection: available_to_spend >= original.total_amount.
                    $balance = $this->balanceService->forSponsor($sponsor);
                    if (bccomp($balance['available_to_spend'], $totalAmount, 2) < 0) {
                        throw new HttpException(
                            409,
                            "لا يمكن عكس الإيداع لأن الرصيد المتاح ({$balance['available_to_spend']}) أقل من قيمة الإيصال ({$totalAmount}). يجب فك التخصيص أو إلغاء الحجز المعلّق أولاً.",
                        );
                    }

                    $reversalNumber = $this->receiptNumberGenerator->next($year, $attempt);

                    // Mark original receipt as reversed.
                    $original->forceFill([
                        'status' => 'reversed',
                        'reversal_reason' => $trimmedReason,
                    ])->save();

                    // Create separate compensating reversal receipt row (reversed_receipt_id = original.id).
                    $reversal = Receipt::create([
                        'receipt_number' => $reversalNumber,
                        'sponsor_id' => $sponsor->id,
                        'payment_method_id' => $original->payment_method_id,
                        'payment_date' => $transactionDate,
                        'total_amount' => $totalAmount,
                        'orphan_share_total' => null,
                        'association_share_total' => null,
                        'status' => 'posted',
                        'reversed_receipt_id' => $original->id,
                        'reversal_reason' => $trimmedReason,
                        'created_by' => $actor->id,
                        'notes' => null,
                    ]);

                    // Debit sponsor ledger (reference_id = reversal receipt row ID).
                    SponsorAccountTransaction::create([
                        'sponsor_id' => $sponsor->id,
                        'transaction_type' => 'deposit_reversal',
                        'direction' => 'debit',
                        'amount' => $totalAmount,
                        'reference_type' => 'receipt',
                        'reference_id' => $reversal->id,
                        'reason' => $trimmedReason,
                        'created_by' => $actor->id,
                    ]);

                    // Physical cash outflow from sponsor_unallocated (is_internal_transfer = false, transfer_group_id = null).
                    TreasuryTransaction::create([
                        'direction' => 'out',
                        'fund_bucket' => 'sponsor_unallocated',
                        'transaction_type' => 'deposit_reversal',
                        'is_internal_transfer' => false,
                        'transfer_group_id' => null,
                        'reversed_transfer_group_id' => null,
                        'reference_type' => 'receipt',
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
                        action: 'receipt.reversed',
                        entityType: 'receipt',
                        entityId: $original->id,
                        oldValues: ['status' => 'posted'],
                        newValues: [
                            'status' => 'reversed',
                            'reversal_receipt_id' => $reversal->id,
                            'reversal_receipt_number' => $reversal->receipt_number,
                            'total_amount' => $totalAmount,
                        ],
                        reason: $trimmedReason,
                        userId: $actor->id,
                        ipAddress: $ipAddress,
                    );

                    return $reversal;
                });
            } catch (QueryException $e) {
                if ($this->receiptNumberGenerator->isUniqueReceiptNumberViolation($e)) {
                    $lastException = $e;

                    continue;
                }

                if ($this->receiptNumberGenerator->isUniqueReversedReceiptViolation($e)) {
                    throw new HttpException(409, 'تم عكس هذا الإيصال مسبقاً في عملية متزامنة.', $e);
                }

                throw $e;
            }
        }

        throw new RuntimeException('Failed to generate a unique reversal receipt number after maximum retry attempts.', 0, $lastException);
    }
}
