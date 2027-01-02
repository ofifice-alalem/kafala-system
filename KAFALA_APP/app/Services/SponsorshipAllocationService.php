<?php

namespace App\Services;

use App\Models\ExpenseCategory;
use App\Models\Orphan;
use App\Models\ReceiptItem;
use App\Models\Sponsor;
use App\Models\SponsorAccountTransaction;
use App\Models\Sponsorship;
use App\Models\SponsorshipAllocation;
use App\Models\TreasuryTransaction;
use App\Models\User;
use App\Support\AllocationNumberGenerator;
use App\Support\AuditLogger;
use App\Support\BusinessTimezone;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SponsorshipAllocationService
{
    public const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly AllocationNumberGenerator $allocationNumberGenerator,
        private readonly BillingMonthEligibilityService $eligibilityService,
        private readonly SponsorAccountBalance $balanceService,
    ) {}

    /**
     * Atomically allocate funds from a sponsor's available_to_spend balance to one
     * or more eligible orphan/month entitlements (BR-05, BR-06, BR-07, BR-09, BR-12..BR-16,
     * BR-34, BR-35).
     *
     * Lock order (BR-34):
     * 1. sponsors row (lockForUpdate)
     * 2. relevant orphans rows ordered by ascending id (lockForUpdate)
     * 3. target sponsorships rows ordered by ascending id (lockForUpdate)
     *
     * Note (m-1): Allocation intentionally does NOT require sponsor.status === 'active',
     * allowing previously deposited funds to cover an active sponsorship contract.
     *
     * @param  array<string, mixed>  $data
     */
    public function allocate(array $data, User $actor, ?string $ipAddress = null): SponsorshipAllocation
    {
        $items = array_values($data['items'] ?? []);
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'يجب اختيار يتيم وشهر فوترة واحد على الأقل للتخصيص.',
            ]);
        }

        $now = BusinessTimezone::now();
        $transactionDate = $now->format('Y-m-d');
        $year = (int) $now->year;
        $rawNotes = trim((string) ($data['notes'] ?? ''));

        $lastException = null;

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(function () use ($data, $items, $actor, $ipAddress, $transactionDate, $year, $rawNotes, $attempt): SponsorshipAllocation {
                    // 1. Lock parent sponsor row FIRST (BR-34).
                    $sponsor = Sponsor::query()
                        ->whereKey((int) $data['sponsor_id'])
                        ->lockForUpdate()
                        ->firstOrFail();

                    // Identify unique sponsorship IDs requested and resolve their orphan IDs first.
                    $requestedSponsorshipIds = collect($items)
                        ->pluck('sponsorship_id')
                        ->map(fn ($id) => (int) $id)
                        ->unique()
                        ->sort()
                        ->values()
                        ->all();

                    $sponsorshipOrphanMap = Sponsorship::query()
                        ->whereIn('id', $requestedSponsorshipIds)
                        ->get(['id', 'orphan_id']);

                    if ($sponsorshipOrphanMap->count() !== count($requestedSponsorshipIds)) {
                        throw ValidationException::withMessages([
                            'items' => 'أحد عقود الكفالة المحددة غير موجود.',
                        ]);
                    }

                    // 2. Lock relevant orphans rows ordered by ascending id (BR-34).
                    $orphanIds = $sponsorshipOrphanMap
                        ->pluck('orphan_id')
                        ->map(fn ($id) => (int) $id)
                        ->unique()
                        ->sort()
                        ->values()
                        ->all();

                    $orphansById = Orphan::query()
                        ->whereIn('id', $orphanIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    // 3. Lock target sponsorships rows ordered by ascending id (BR-34).
                    $sponsorshipsById = Sponsorship::query()
                        ->whereIn('id', $requestedSponsorshipIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    // Reject duplicate (orphan_id, billing_year, billing_month) within the same request.
                    $seenOrphanPeriods = [];
                    $resolvedLines = [];
                    $totalAmount = '0.00';
                    $orphanShareTotal = '0.00';
                    $associationShareTotal = '0.00';

                    foreach ($items as $item) {
                        $sponsorshipId = (int) $item['sponsorship_id'];
                        $billingYear = (int) $item['billing_year'];
                        $billingMonth = (int) $item['billing_month'];

                        /** @var Sponsorship $sponsorship */
                        $sponsorship = $sponsorshipsById->get($sponsorshipId);

                        // Cross-sponsor isolation: sponsorship MUST belong to the funding sponsor.
                        if ($sponsorship->sponsor_id !== $sponsor->id) {
                            throw ValidationException::withMessages([
                                'items' => 'لا يمكن تخصيص مبالغ لعقد كفالة لا يعود لنفس الكفيل.',
                            ]);
                        }

                        /** @var Orphan $orphan */
                        $orphan = $orphansById->get($sponsorship->orphan_id);
                        $periodKey = "{$orphan->id}-{$billingYear}-{$billingMonth}";

                        if (isset($seenOrphanPeriods[$periodKey])) {
                            throw ValidationException::withMessages([
                                'items' => 'تم تكرار نفس اليتيم وشهر الفوترة أكثر من مرة داخل نفس طلب التخصيص.',
                            ]);
                        }
                        $seenOrphanPeriods[$periodKey] = true;

                        // Check existing active BASE allocation for (orphan_id, billing_year, billing_month) -> HTTP 409.
                        $alreadyAllocated = DB::table('receipt_items')
                            ->where('orphan_id', $orphan->id)
                            ->where('billing_year', $billingYear)
                            ->where('billing_month', $billingMonth)
                            ->where('is_active', 1)
                            ->where('line_kind', 'base')
                            ->exists();

                        if ($alreadyAllocated) {
                            $periodLabel = sprintf('%04d-%02d', $billingYear, $billingMonth);

                            throw new HttpException(
                                409,
                                "الشهر ({$periodLabel}) مخصص مسبقاً لليتيم ({$orphan->full_name}).",
                            );
                        }

                        // Resolve historical bracket & approved rate independently for this month (D1..D4, M-1, M-3, m-2).
                        $resolved = $this->eligibilityService->resolveForMonth($sponsorship, $orphan, $billingYear, $billingMonth);

                        $lineAssociationShare = $this->resolveEffectiveAssociationShare(
                            $resolved['total_amount'],
                            $resolved['association_share'],
                        );
                        $lineOrphanShare = bcsub($resolved['total_amount'], $lineAssociationShare, 2);
                        $resolved['association_share'] = $lineAssociationShare;
                        $resolved['orphan_share'] = $lineOrphanShare;

                        $totalAmount = bcadd($totalAmount, $resolved['total_amount'], 2);
                        $orphanShareTotal = bcadd($orphanShareTotal, $resolved['orphan_share'], 2);
                        $associationShareTotal = bcadd($associationShareTotal, $resolved['association_share'], 2);

                        $resolvedLines[] = [
                            'sponsorship' => $sponsorship,
                            'orphan' => $orphan,
                            'resolved' => $resolved,
                        ];
                    }

                    // Check sponsor available_to_spend AFTER acquiring locks (respects pending_reserved).
                    $balance = $this->balanceService->forSponsor($sponsor);
                    if (bccomp($balance['available_to_spend'], $totalAmount, 2) < 0) {
                        throw ValidationException::withMessages([
                            'items' => "الرصيد المتاح للتخصيص ({$balance['available_to_spend']}) لا يكفي لتغطية إجمالي التخصيص ({$totalAmount}).",
                        ]);
                    }

                    if (bccomp(bcadd($orphanShareTotal, $associationShareTotal, 2), $totalAmount, 2) !== 0) {
                        throw new RuntimeException('Allocation share totals do not equal total_amount.');
                    }

                    $allocationNumber = $this->allocationNumberGenerator->next($year, $attempt);

                    $allocation = SponsorshipAllocation::create([
                        'allocation_number' => $allocationNumber,
                        'sponsor_id' => $sponsor->id,
                        'total_amount' => $totalAmount,
                        'orphan_share_total' => $orphanShareTotal,
                        'association_share_total' => $associationShareTotal,
                        'status' => 'posted',
                        'reversed_allocation_id' => null,
                        'reversal_reason' => null,
                        'created_by' => $actor->id,
                        'posted_at' => now(),
                        'reversed_at' => null,
                        'notes' => $rawNotes !== '' ? $rawNotes : null,
                    ]);

                    $createdLineSummaries = [];
                    foreach ($resolvedLines as $line) {
                        /** @var Sponsorship $sponsorship */
                        $sponsorship = $line['sponsorship'];
                        /** @var Orphan $orphan */
                        $orphan = $line['orphan'];
                        $resolved = $line['resolved'];

                        $receiptItem = ReceiptItem::create([
                            'allocation_id' => $allocation->id,
                            'sponsor_id' => $sponsor->id,
                            'receipt_id' => null,
                            'sponsorship_id' => $sponsorship->id,
                            'orphan_id' => $orphan->id,
                            'sponsorship_rate_id' => $resolved['rate']->id,
                            'billing_year' => $resolved['billing_year'],
                            'billing_month' => $resolved['billing_month'],
                            'is_retroactive' => $resolved['is_retroactive'],
                            'total_amount' => $resolved['total_amount'],
                            'orphan_share' => $resolved['orphan_share'],
                            'association_share' => $resolved['association_share'],
                            'is_active' => true,
                            'line_kind' => 'base',
                            'base_item_id' => null,
                        ]);

                        $createdLineSummaries[] = [
                            'receipt_item_id' => $receiptItem->id,
                            'sponsorship_id' => $sponsorship->id,
                            'orphan_id' => $orphan->id,
                            'sponsorship_rate_id' => $resolved['rate']->id,
                            'billing_year' => $resolved['billing_year'],
                            'billing_month' => $resolved['billing_month'],
                            'total_amount' => $resolved['total_amount'],
                            'orphan_share' => $resolved['orphan_share'],
                            'association_share' => $resolved['association_share'],
                        ];
                    }

                    // Sponsor account ledger debit (single authoritative event row).
                    SponsorAccountTransaction::create([
                        'sponsor_id' => $sponsor->id,
                        'transaction_type' => 'allocation',
                        'direction' => 'debit',
                        'amount' => $totalAmount,
                        'reference_type' => 'sponsorship_allocation',
                        'reference_id' => $allocation->id,
                        'reason' => null,
                        'created_by' => $actor->id,
                    ]);

                    // Balanced internal treasury transfer legs under one UUID transfer_group_id.
                    // Omit any leg with amount 0.00 to satisfy CHECK (amount > 0).
                    $transferGroupId = (string) Str::uuid();
                    $sumIn = '0.00';
                    $sumOut = '0.00';

                    TreasuryTransaction::create([
                        'direction' => 'out',
                        'fund_bucket' => 'sponsor_unallocated',
                        'transaction_type' => 'allocation_transfer',
                        'is_internal_transfer' => true,
                        'transfer_group_id' => $transferGroupId,
                        'reversed_transfer_group_id' => null,
                        'reference_type' => 'sponsorship_allocation',
                        'reference_id' => $allocation->id,
                        'payment_method_id' => null,
                        'amount' => $totalAmount,
                        'transaction_date' => $transactionDate,
                        'billing_year' => null,
                        'billing_month' => null,
                        'created_by' => $actor->id,
                        'notes' => $rawNotes !== '' ? $rawNotes : null,
                    ]);
                    $sumOut = bcadd($sumOut, $totalAmount, 2);

                    if (bccomp($orphanShareTotal, '0.00', 2) > 0) {
                        TreasuryTransaction::create([
                            'direction' => 'in',
                            'fund_bucket' => 'orphan_restricted',
                            'transaction_type' => 'allocation_transfer',
                            'is_internal_transfer' => true,
                            'transfer_group_id' => $transferGroupId,
                            'reversed_transfer_group_id' => null,
                            'reference_type' => 'sponsorship_allocation',
                            'reference_id' => $allocation->id,
                            'payment_method_id' => null,
                            'amount' => $orphanShareTotal,
                            'transaction_date' => $transactionDate,
                            'billing_year' => null,
                            'billing_month' => null,
                            'created_by' => $actor->id,
                            'notes' => $rawNotes !== '' ? $rawNotes : null,
                        ]);
                        $sumIn = bcadd($sumIn, $orphanShareTotal, 2);
                    }

                    if (bccomp($associationShareTotal, '0.00', 2) > 0) {
                        TreasuryTransaction::create([
                            'direction' => 'in',
                            'fund_bucket' => 'association_general',
                            'transaction_type' => 'allocation_transfer',
                            'is_internal_transfer' => true,
                            'transfer_group_id' => $transferGroupId,
                            'reversed_transfer_group_id' => null,
                            'reference_type' => 'sponsorship_allocation',
                            'reference_id' => $allocation->id,
                            'payment_method_id' => null,
                            'amount' => $associationShareTotal,
                            'transaction_date' => $transactionDate,
                            'billing_year' => null,
                            'billing_month' => null,
                            'created_by' => $actor->id,
                            'notes' => $rawNotes !== '' ? $rawNotes : null,
                        ]);
                        $sumIn = bcadd($sumIn, $associationShareTotal, 2);
                    }

                    if (bccomp($sumIn, $sumOut, 2) !== 0) {
                        throw new RuntimeException("Unbalanced treasury transfer group {$transferGroupId}: in={$sumIn}, out={$sumOut}");
                    }

                    AuditLogger::log(
                        action: 'allocation.posted',
                        entityType: 'sponsorship_allocation',
                        entityId: $allocation->id,
                        oldValues: null,
                        newValues: [
                            'allocation_number' => $allocation->allocation_number,
                            'sponsor_id' => $sponsor->id,
                            'total_amount' => $totalAmount,
                            'orphan_share_total' => $orphanShareTotal,
                            'association_share_total' => $associationShareTotal,
                            'transfer_group_id' => $transferGroupId,
                            'items' => $createdLineSummaries,
                        ],
                        userId: $actor->id,
                        ipAddress: $ipAddress,
                    );

                    return $allocation;
                });
            } catch (QueryException $e) {
                if ($this->allocationNumberGenerator->isUniqueAllocationNumberViolation($e)) {
                    $lastException = $e;

                    continue;
                }

                if ($this->allocationNumberGenerator->isUniqueActiveCollectionViolation($e)) {
                    throw new HttpException(
                        409,
                        'أحد الأشهر المحددة تم تخصيصه مسبقاً في عملية متزامنة.',
                        $e,
                    );
                }

                throw $e;
            }
        }

        throw new RuntimeException('Failed to generate a unique allocation number after maximum retry attempts.', 0, $lastException);
    }

    /**
     * Post a top-up (supplement) allocation for a current/future month with a
     * price-rise shortfall (AMENDMENT-2027-02, AM2-D2).
     *
     * Lock order: sponsors -> orphans -> base receipt_item -> sponsorships.
     *
     * @param  array{base_item_id: int, amount: string, notes?: string|null}  $data
     */
    public function topUp(array $data, User $actor, ?string $ipAddress = null): SponsorshipAllocation
    {
        $amount = bcadd(trim((string) $data['amount']), '0.00', 2);
        if (bccomp($amount, '0.00', 2) <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'مبلغ التكميل يجب أن يكون أكبر من الصفر.',
            ]);
        }

        $now = BusinessTimezone::now();
        $currentPeriodKey = ($now->year * 100) + $now->month;
        $transactionDate = $now->format('Y-m-d');
        $year = (int) $now->year;
        $rawNotes = trim((string) ($data['notes'] ?? ''));

        $lastException = null;

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(function () use ($data, $amount, $actor, $ipAddress, $currentPeriodKey, $transactionDate, $year, $rawNotes, $attempt): SponsorshipAllocation {
                    $basePreview = ReceiptItem::query()->findOrFail((int) $data['base_item_id']);

                    if ($basePreview->sponsor_id === null) {
                        throw ValidationException::withMessages([
                            'base_item_id' => 'لا يمكن إضافة دفعة تكميلية إلا لسطر تخصيص تابع لكفيل.',
                        ]);
                    }

                    // 1. Lock sponsor FIRST (BR-34).
                    $sponsor = Sponsor::query()
                        ->whereKey($basePreview->sponsor_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    // 2. Lock orphan.
                    $orphan = Orphan::query()
                        ->whereKey($basePreview->orphan_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    // 3. Lock target base receipt_item.
                    $baseItem = ReceiptItem::query()
                        ->whereKey((int) $data['base_item_id'])
                        ->lockForUpdate()
                        ->firstOrFail();

                    if (! $baseItem->is_active || $baseItem->line_kind !== 'base') {
                        throw ValidationException::withMessages([
                            'base_item_id' => 'يجب اختيار سطر أساسي نشط لإضافة دفعة تكميلية.',
                        ]);
                    }

                    if ($baseItem->sponsor_id !== $sponsor->id) {
                        throw ValidationException::withMessages([
                            'base_item_id' => 'لا يمكن إضافة دفعة تكميلية لسطر لا يعود لنفس الكفيل.',
                        ]);
                    }

                    $itemPeriodKey = ($baseItem->billing_year * 100) + $baseItem->billing_month;
                    if ($itemPeriodKey < $currentPeriodKey) {
                        throw ValidationException::withMessages([
                            'base_item_id' => 'الأشهر السابقة للشهر الحالي مجمّدة ولا تقبل دفعات تكميلية.',
                        ]);
                    }

                    // 4. Lock sponsorship.
                    $sponsorship = Sponsorship::query()
                        ->whereKey($baseItem->sponsorship_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $resolved = $this->eligibilityService->resolveForMonth(
                        $sponsorship,
                        $orphan,
                        $baseItem->billing_year,
                        $baseItem->billing_month,
                    );

                    $requiredAmount = $resolved['total_amount'];

                    $paidTotals = ReceiptItem::query()
                        ->where('orphan_id', $orphan->id)
                        ->where('billing_year', $baseItem->billing_year)
                        ->where('billing_month', $baseItem->billing_month)
                        ->where('is_active', true)
                        ->selectRaw('COALESCE(SUM(total_amount), 0) AS paid_total, COALESCE(SUM(association_share), 0) AS paid_association')
                        ->first();

                    $paidAmount = bcadd((string) ($paidTotals?->paid_total ?? '0.00'), '0.00', 2);
                    $paidAssociationShare = bcadd((string) ($paidTotals?->paid_association ?? '0.00'), '0.00', 2);

                    $remaining = bcsub($requiredAmount, $paidAmount, 2);
                    if (bccomp($remaining, '0.00', 2) <= 0) {
                        throw ValidationException::withMessages([
                            'amount' => 'هذا الشهر مغطى بالكامل ولا يوجد فرق متبقٍ للتكميل.',
                        ]);
                    }

                    if (bccomp($amount, $remaining, 2) > 0) {
                        throw ValidationException::withMessages([
                            'amount' => "مبلغ التكميل ({$amount}) يتجاوز الفرق المتبقي ({$remaining}).",
                        ]);
                    }

                    $balance = $this->balanceService->forSponsor($sponsor);
                    if (bccomp($balance['available_to_spend'], $amount, 2) < 0) {
                        throw ValidationException::withMessages([
                            'amount' => "الرصيد المتاح للتخصيص ({$balance['available_to_spend']}) لا يكفي لتغطية الدفعة التكميلية ({$amount}).",
                        ]);
                    }

                    // Exact fixed-share difference: association only takes the remaining gap of its active deduction cap (never pro-rata percentage).
                    $effectiveAssociationCap = $this->resolveEffectiveAssociationShare(
                        $requiredAmount,
                        $resolved['association_share'],
                    );
                    $remainingAssociation = bcsub($effectiveAssociationCap, $paidAssociationShare, 2);
                    if (bccomp($remainingAssociation, '0.00', 2) < 0) {
                        $remainingAssociation = '0.00';
                    }
                    $associationShare = bccomp($amount, $remainingAssociation, 2) <= 0
                        ? $amount
                        : $remainingAssociation;
                    $orphanShare = bcsub($amount, $associationShare, 2);

                    $allocationNumber = $this->allocationNumberGenerator->next($year, $attempt);

                    $allocation = SponsorshipAllocation::create([
                        'allocation_number' => $allocationNumber,
                        'sponsor_id' => $sponsor->id,
                        'total_amount' => $amount,
                        'orphan_share_total' => $orphanShare,
                        'association_share_total' => $associationShare,
                        'status' => 'posted',
                        'reversed_allocation_id' => null,
                        'reversal_reason' => null,
                        'created_by' => $actor->id,
                        'posted_at' => now(),
                        'reversed_at' => null,
                        'notes' => $rawNotes !== '' ? $rawNotes : null,
                    ]);

                    $topUpItem = ReceiptItem::create([
                        'allocation_id' => $allocation->id,
                        'sponsor_id' => $sponsor->id,
                        'receipt_id' => null,
                        'sponsorship_id' => $sponsorship->id,
                        'orphan_id' => $orphan->id,
                        'sponsorship_rate_id' => $resolved['rate']->id,
                        'billing_year' => $baseItem->billing_year,
                        'billing_month' => $baseItem->billing_month,
                        'is_retroactive' => $baseItem->is_retroactive,
                        'total_amount' => $amount,
                        'orphan_share' => $orphanShare,
                        'association_share' => $associationShare,
                        'is_active' => true,
                        'line_kind' => 'top_up',
                        'base_item_id' => $baseItem->id,
                    ]);

                    SponsorAccountTransaction::create([
                        'sponsor_id' => $sponsor->id,
                        'transaction_type' => 'allocation',
                        'direction' => 'debit',
                        'amount' => $amount,
                        'reference_type' => 'sponsorship_allocation',
                        'reference_id' => $allocation->id,
                        'reason' => $rawNotes !== '' ? $rawNotes : "دفعة تكميلية {$allocationNumber}",
                        'created_by' => $actor->id,
                    ]);

                    $transferGroupId = (string) Str::uuid();
                    $sumOut = $amount;
                    $sumIn = '0.00';

                    TreasuryTransaction::create([
                        'direction' => 'out',
                        'fund_bucket' => 'sponsor_unallocated',
                        'transaction_type' => 'allocation_transfer',
                        'is_internal_transfer' => true,
                        'transfer_group_id' => $transferGroupId,
                        'reversed_transfer_group_id' => null,
                        'reference_type' => 'sponsorship_allocation',
                        'reference_id' => $allocation->id,
                        'payment_method_id' => null,
                        'amount' => $amount,
                        'transaction_date' => $transactionDate,
                        'billing_year' => null,
                        'billing_month' => null,
                        'created_by' => $actor->id,
                        'notes' => $rawNotes !== '' ? $rawNotes : "دفعة تكميلية {$allocationNumber}",
                    ]);

                    if (bccomp($orphanShare, '0.00', 2) > 0) {
                        TreasuryTransaction::create([
                            'direction' => 'in',
                            'fund_bucket' => 'orphan_restricted',
                            'transaction_type' => 'allocation_transfer',
                            'is_internal_transfer' => true,
                            'transfer_group_id' => $transferGroupId,
                            'reversed_transfer_group_id' => null,
                            'reference_type' => 'sponsorship_allocation',
                            'reference_id' => $allocation->id,
                            'payment_method_id' => null,
                            'amount' => $orphanShare,
                            'transaction_date' => $transactionDate,
                            'billing_year' => null,
                            'billing_month' => null,
                            'created_by' => $actor->id,
                            'notes' => $rawNotes !== '' ? $rawNotes : null,
                        ]);
                        $sumIn = bcadd($sumIn, $orphanShare, 2);
                    }

                    if (bccomp($associationShare, '0.00', 2) > 0) {
                        TreasuryTransaction::create([
                            'direction' => 'in',
                            'fund_bucket' => 'association_general',
                            'transaction_type' => 'allocation_transfer',
                            'is_internal_transfer' => true,
                            'transfer_group_id' => $transferGroupId,
                            'reversed_transfer_group_id' => null,
                            'reference_type' => 'sponsorship_allocation',
                            'reference_id' => $allocation->id,
                            'payment_method_id' => null,
                            'amount' => $associationShare,
                            'transaction_date' => $transactionDate,
                            'billing_year' => null,
                            'billing_month' => null,
                            'created_by' => $actor->id,
                            'notes' => $rawNotes !== '' ? $rawNotes : null,
                        ]);
                        $sumIn = bcadd($sumIn, $associationShare, 2);
                    }

                    if (bccomp($sumIn, $sumOut, 2) !== 0) {
                        throw new RuntimeException("Unbalanced top-up treasury transfer group {$transferGroupId}: in={$sumIn}, out={$sumOut}");
                    }

                    AuditLogger::log(
                        action: 'allocation.posted',
                        entityType: 'sponsorship_allocation',
                        entityId: $allocation->id,
                        oldValues: null,
                        newValues: [
                            'allocation_number' => $allocation->allocation_number,
                            'sponsor_id' => $sponsor->id,
                            'line_kind' => 'top_up',
                            'base_item_id' => $baseItem->id,
                            'receipt_item_id' => $topUpItem->id,
                            'total_amount' => $amount,
                            'orphan_share_total' => $orphanShare,
                            'association_share_total' => $associationShare,
                            'transfer_group_id' => $transferGroupId,
                        ],
                        userId: $actor->id,
                        ipAddress: $ipAddress,
                    );

                    return $allocation;
                });
            } catch (QueryException $e) {
                if ($this->allocationNumberGenerator->isUniqueAllocationNumberViolation($e)) {
                    $lastException = $e;

                    continue;
                }

                throw $e;
            }
        }

        throw new RuntimeException('Failed to generate a unique top-up allocation number after maximum retry attempts.', 0, $lastException);
    }

    /**
     * Single source of truth: active fixed deductions from expense_categories take precedence
     * over sponsorship_rates.association_share when any category deduction is enabled.
     */
    private function resolveEffectiveAssociationShare(string $totalAmount, string $rateAssociationShare): string
    {
        $categoryDeductionTotal = ExpenseCategory::activeSponsorshipDeductionTotal();
        if (bccomp($categoryDeductionTotal, '0.00', 2) > 0) {
            return bccomp($categoryDeductionTotal, $totalAmount, 2) <= 0
                ? $categoryDeductionTotal
                : $totalAmount;
        }

        return $rateAssociationShare;
    }
}
