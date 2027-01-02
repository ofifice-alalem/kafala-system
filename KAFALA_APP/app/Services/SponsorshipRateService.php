<?php

namespace App\Services;

use App\Models\AgeBracket;
use App\Models\SponsorshipRate;
use App\Models\SponsorshipRateItem;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SponsorshipRateService
{
    /**
     * Create a new pending sponsorship rate version without closing any prior approved rate.
     *
     * @param  array<string, mixed>  $data
     */
    public function createPending(array $data, User $actor, ?string $ipAddress = null): SponsorshipRate
    {
        [$total, $orphan, $association, $items] = $this->resolveSharesAndItems($data);

        return DB::transaction(function () use ($data, $total, $orphan, $association, $items, $actor, $ipAddress): SponsorshipRate {
            $rate = SponsorshipRate::create([
                'age_bracket_id' => (int) $data['age_bracket_id'],
                'total_amount' => $total,
                'orphan_share' => $orphan,
                'association_share' => $association,
                'effective_from' => $data['effective_from'],
                'effective_to' => null,
                'created_by' => $actor->id,
                'last_modified_by' => $actor->id,
                'approved_by' => null,
                'approved_at' => null,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($items as $item) {
                SponsorshipRateItem::create([
                    'sponsorship_rate_id' => $rate->id,
                    'expense_category_id' => $item['expense_category_id'],
                    'amount' => $item['amount'],
                ]);
            }

            AuditLogger::log(
                action: 'rate.created',
                entityType: 'sponsorship_rate',
                entityId: $rate->id,
                oldValues: null,
                newValues: array_merge(
                    $rate->only([
                        'age_bracket_id',
                        'total_amount',
                        'orphan_share',
                        'association_share',
                        'effective_from',
                        'created_by',
                        'last_modified_by',
                    ]),
                    ['items' => $items],
                ),
                userId: $actor->id,
                ipAddress: $ipAddress,
            );

            return $rate;
        });
    }

    /**
     * Update a pending rate version while keeping created_by immutable and blocking edits to approved rates.
     *
     * @param  array<string, mixed>  $data
     */
    public function updatePending(SponsorshipRate $rate, array $data, User $actor, ?string $ipAddress = null): SponsorshipRate
    {
        [$total, $orphan, $association, $items] = $this->resolveSharesAndItems($data);

        return DB::transaction(function () use ($rate, $data, $total, $orphan, $association, $items, $actor, $ipAddress): SponsorshipRate {
            $locked = SponsorshipRate::query()
                ->whereKey($rate->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isApproved()) {
                throw ValidationException::withMessages([
                    'approved_by' => 'لا يمكن تعديل تسعيرة معتمدة؛ أنشئ إصداراً جديداً بدلاً من ذلك.',
                ]);
            }

            if ($locked->isCancelled()) {
                throw ValidationException::withMessages([
                    'cancelled_at' => 'لا يمكن تعديل مسودة تسعيرة ملغاة أو مستبدلة.',
                ]);
            }

            $auditFields = ['age_bracket_id', 'total_amount', 'orphan_share', 'association_share', 'effective_from', 'last_modified_by', 'notes'];
            $oldValues = $locked->only($auditFields);

            $locked->fill([
                'age_bracket_id' => (int) $data['age_bracket_id'],
                'total_amount' => $total,
                'orphan_share' => $orphan,
                'association_share' => $association,
                'effective_from' => $data['effective_from'],
                'last_modified_by' => $actor->id,
                'notes' => $data['notes'] ?? null,
            ])->save();

            if (array_key_exists('items', $data)) {
                SponsorshipRateItem::query()->where('sponsorship_rate_id', $locked->id)->delete();
                foreach ($items as $item) {
                    SponsorshipRateItem::create([
                        'sponsorship_rate_id' => $locked->id,
                        'expense_category_id' => $item['expense_category_id'],
                        'amount' => $item['amount'],
                    ]);
                }
            }

            AuditLogger::log(
                action: 'rate.updated',
                entityType: 'sponsorship_rate',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: array_merge($locked->only($auditFields), ['items' => $items]),
                userId: $actor->id,
                ipAddress: $ipAddress,
            );

            return $locked;
        });
    }

    /**
     * Resolve exact decimal total, orphan_share, association_share, and normalized items.
     *
     * When `items` are supplied, association_share = SUM(items.amount) and orphan_share = total - association_share.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: string, 2: string, 3: array<int, array{expense_category_id: int, amount: string}>}
     */
    private function resolveSharesAndItems(array $data): array
    {
        $total = $this->normalizeDecimal($data['total_amount']);
        $rawItems = $data['items'] ?? null;

        if (is_array($rawItems) && $rawItems !== []) {
            $normalizedItems = [];
            $association = '0.00';

            foreach ($rawItems as $item) {
                $amount = $this->normalizeDecimal($item['amount']);
                $association = bcadd($association, $amount, 2);
                $normalizedItems[] = [
                    'expense_category_id' => (int) $item['expense_category_id'],
                    'amount' => $amount,
                ];
            }

            if (bccomp($association, $total, 2) > 0) {
                throw ValidationException::withMessages([
                    'items' => 'مجموع بنود استقطاع الجمعية لا يمكن أن يتجاوز إجمالي الكفالة.',
                ]);
            }

            $orphan = bcsub($total, $association, 2);

            return [$total, $orphan, $association, $normalizedItems];
        }

        $this->assertExactDecimalSplit($data['total_amount'], $data['orphan_share'], $data['association_share']);

        return [
            $total,
            $this->normalizeDecimal($data['orphan_share']),
            $this->normalizeDecimal($data['association_share']),
            [],
        ];
    }

    /**
     * Atomically approve a pending rate version (B8 separation of duties) and close the prior approved rate.
     */
    public function approve(SponsorshipRate $rate, User $actor, ?string $ipAddress = null): SponsorshipRate
    {
        if (! $actor->hasPermission('rates.approve')) {
            throw new AuthorizationException('غير مصرح لك باعتماد التسعيرات.');
        }

        return DB::transaction(function () use ($rate, $actor, $ipAddress): SponsorshipRate {
            // Consistent lock order: parent age_brackets row first, then target sponsorship_rates row.
            AgeBracket::query()
                ->whereKey($rate->age_bracket_id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked = SponsorshipRate::query()
                ->whereKey($rate->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isApproved()) {
                throw ValidationException::withMessages([
                    'approved_by' => 'هذه التسعيرة معتمدة مسبقاً.',
                ]);
            }

            if ($locked->isCancelled()) {
                throw ValidationException::withMessages([
                    'cancelled_at' => 'لا يمكن اعتماد تسعيرة ملغاة أو مستبدلة.',
                ]);
            }

            // B8 Defense-in-depth inside transaction.
            if ($locked->created_by === $actor->id || $locked->last_modified_by === $actor->id) {
                throw new AuthorizationException('لا يمكن لمنشئ التسعيرة أو آخر معدّل لها اعتمادها.');
            }

            $newFrom = CarbonImmutable::parse($locked->effective_from->format('Y-m-d'))->startOfDay();

            $previousApproved = SponsorshipRate::query()
                ->where('age_bracket_id', $locked->age_bracket_id)
                ->whereNotNull('approved_by')
                ->whereNull('effective_to')
                ->whereKeyNot($locked->id)
                ->lockForUpdate()
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();

            if ($previousApproved !== null) {
                $prevFrom = CarbonImmutable::parse($previousApproved->effective_from->format('Y-m-d'))->startOfDay();

                if (! $newFrom->greaterThan($prevFrom)) {
                    throw ValidationException::withMessages([
                        'effective_from' => 'تاريخ بداية التسعيرة الجديدة يجب أن يكون أحدث من تاريخ بداية التسعيرة المعتمدة السابقة.',
                    ]);
                }

                $prevOldValues = $previousApproved->only(['effective_from', 'effective_to', 'approved_by']);
                $previousApproved->forceFill([
                    'effective_to' => $newFrom->subDay()->format('Y-m-d'),
                ])->save();

                AuditLogger::log(
                    action: 'rate.closed',
                    entityType: 'sponsorship_rate',
                    entityId: $previousApproved->id,
                    oldValues: $prevOldValues,
                    newValues: $previousApproved->only(['effective_from', 'effective_to', 'approved_by']),
                    userId: $actor->id,
                    ipAddress: $ipAddress,
                );
            }

            $locked->forceFill([
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ])->save();

            AuditLogger::log(
                action: 'rate.approved',
                entityType: 'sponsorship_rate',
                entityId: $locked->id,
                oldValues: ['approved_by' => null, 'approved_at' => null],
                newValues: [
                    'age_bracket_id' => $locked->age_bracket_id,
                    'total_amount' => $locked->total_amount,
                    'orphan_share' => $locked->orphan_share,
                    'association_share' => $locked->association_share,
                    'effective_from' => $locked->effective_from->format('Y-m-d'),
                    'approved_by' => $locked->approved_by,
                ],
                userId: $actor->id,
                ipAddress: $ipAddress,
            );

            // Auto-cancel all other pending drafts for the same age bracket (audit-safe, non-destructive).
            $otherDrafts = SponsorshipRate::query()
                ->where('age_bracket_id', $locked->age_bracket_id)
                ->whereNull('approved_by')
                ->whereNull('cancelled_at')
                ->whereKeyNot($locked->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($otherDrafts as $draft) {
                $draft->forceFill([
                    'cancelled_at' => now(),
                    'cancelled_by' => $actor->id,
                    'cancel_reason' => 'تم الإلغاء تلقائياً باعتماد إصدار آخر.',
                    'superseded_by_rate_id' => $locked->id,
                ])->save();

                AuditLogger::log(
                    action: 'rate.superseded',
                    entityType: 'sponsorship_rate',
                    entityId: $draft->id,
                    oldValues: ['cancelled_at' => null, 'superseded_by_rate_id' => null],
                    newValues: [
                        'cancelled_at' => $draft->cancelled_at?->toISOString(),
                        'cancelled_by' => $actor->id,
                        'superseded_by_rate_id' => $locked->id,
                        'cancel_reason' => $draft->cancel_reason,
                    ],
                    userId: $actor->id,
                    ipAddress: $ipAddress,
                );
            }

            return $locked;
        });
    }

    /**
     * Non-destructively reject/cancel a pending sponsorship rate draft.
     */
    public function cancel(SponsorshipRate $rate, ?string $reason, User $actor, ?string $ipAddress = null): SponsorshipRate
    {
        if (! $actor->hasPermission('rates.approve') && ! $actor->hasPermission('rates.manage')) {
            throw new AuthorizationException('غير مصرح لك برفض أو إلغاء التسعيرات.');
        }

        return DB::transaction(function () use ($rate, $reason, $actor, $ipAddress): SponsorshipRate {
            AgeBracket::query()
                ->whereKey($rate->age_bracket_id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked = SponsorshipRate::query()
                ->whereKey($rate->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isApproved()) {
                throw ValidationException::withMessages([
                    'approved_by' => 'لا يمكن إلغاء تسعيرة معتمدة.',
                ]);
            }

            if ($locked->isCancelled()) {
                throw ValidationException::withMessages([
                    'cancelled_at' => 'هذه المسودة ملغاة مسبقاً.',
                ]);
            }

            $cleanReason = trim((string) $reason);
            $locked->forceFill([
                'cancelled_at' => now(),
                'cancelled_by' => $actor->id,
                'cancel_reason' => $cleanReason !== '' ? $cleanReason : 'تم رفض/إلغاء المسودة.',
            ])->save();

            AuditLogger::log(
                action: 'rate.cancelled',
                entityType: 'sponsorship_rate',
                entityId: $locked->id,
                oldValues: ['cancelled_at' => null, 'cancelled_by' => null],
                newValues: [
                    'cancelled_at' => $locked->cancelled_at?->toISOString(),
                    'cancelled_by' => $actor->id,
                    'cancel_reason' => $locked->cancel_reason,
                ],
                userId: $actor->id,
                ipAddress: $ipAddress,
            );

            return $locked;
        });
    }

    private function assertExactDecimalSplit(mixed $total, mixed $orphan, mixed $association): void
    {
        $t = $this->normalizeDecimal($total);
        $o = $this->normalizeDecimal($orphan);
        $a = $this->normalizeDecimal($association);

        if (bccomp(bcadd($o, $a, 2), $t, 2) !== 0) {
            throw ValidationException::withMessages([
                'total_amount' => 'يجب أن يساوي إجمالي الكفالة مجموع حصة اليتيم وحصة الجمعية بدقة.',
            ]);
        }
    }

    private function normalizeDecimal(mixed $value): string
    {
        return bcadd(trim((string) $value), '0', 2);
    }
}
