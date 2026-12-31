<?php

namespace App\Services;

use App\Models\AgeBracket;
use App\Models\SponsorshipRate;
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
        $this->assertExactDecimalSplit($data['total_amount'], $data['orphan_share'], $data['association_share']);

        return DB::transaction(function () use ($data, $actor, $ipAddress): SponsorshipRate {
            $rate = SponsorshipRate::create([
                'age_bracket_id' => (int) $data['age_bracket_id'],
                'total_amount' => $this->normalizeDecimal($data['total_amount']),
                'orphan_share' => $this->normalizeDecimal($data['orphan_share']),
                'association_share' => $this->normalizeDecimal($data['association_share']),
                'effective_from' => $data['effective_from'],
                'effective_to' => null,
                'created_by' => $actor->id,
                'last_modified_by' => $actor->id,
                'approved_by' => null,
                'approved_at' => null,
                'notes' => $data['notes'] ?? null,
            ]);

            AuditLogger::log(
                action: 'rate.created',
                entityType: 'sponsorship_rate',
                entityId: $rate->id,
                oldValues: null,
                newValues: $rate->only([
                    'age_bracket_id',
                    'total_amount',
                    'orphan_share',
                    'association_share',
                    'effective_from',
                    'created_by',
                    'last_modified_by',
                ]),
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
        $this->assertExactDecimalSplit($data['total_amount'], $data['orphan_share'], $data['association_share']);

        return DB::transaction(function () use ($rate, $data, $actor, $ipAddress): SponsorshipRate {
            $locked = SponsorshipRate::query()
                ->whereKey($rate->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isApproved()) {
                throw ValidationException::withMessages([
                    'approved_by' => 'لا يمكن تعديل تسعيرة معتمدة؛ أنشئ إصداراً جديداً بدلاً من ذلك.',
                ]);
            }

            $auditFields = ['age_bracket_id', 'total_amount', 'orphan_share', 'association_share', 'effective_from', 'last_modified_by', 'notes'];
            $oldValues = $locked->only($auditFields);

            $locked->fill([
                'age_bracket_id' => (int) $data['age_bracket_id'],
                'total_amount' => $this->normalizeDecimal($data['total_amount']),
                'orphan_share' => $this->normalizeDecimal($data['orphan_share']),
                'association_share' => $this->normalizeDecimal($data['association_share']),
                'effective_from' => $data['effective_from'],
                'last_modified_by' => $actor->id,
                'notes' => $data['notes'] ?? null,
            ])->save();

            AuditLogger::log(
                action: 'rate.updated',
                entityType: 'sponsorship_rate',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: $locked->only($auditFields),
                userId: $actor->id,
                ipAddress: $ipAddress,
            );

            return $locked;
        });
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
        return number_format((float) $value, 2, '.', '');
    }
}
