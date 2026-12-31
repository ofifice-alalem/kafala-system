<?php

namespace App\Services;

use App\Models\AgeBracket;
use App\Models\Orphan;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\SponsorshipRate;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SponsorshipService
{
    /**
     * Atomically create a sponsorship with orphan-first locking, eligibility checks,
     * approved-rate effective-window validation, overlap guard (HTTP 409), B5 paused
     * termination, and B6 orphan status synchronization.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor, ?string $ipAddress = null): Sponsorship
    {
        return DB::transaction(function () use ($data, $actor, $ipAddress): Sponsorship {
            // Consistent lock order: parent orphan row FIRST.
            $orphan = Orphan::query()
                ->whereKey((int) $data['orphan_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($orphan->benefit_status === 'terminated') {
                throw ValidationException::withMessages([
                    'orphan_id' => 'لا يمكن إنشاء كفالة ليتيم منتهية استفادته.',
                ]);
            }

            $sponsor = Sponsor::query()
                ->whereKey((int) $data['sponsor_id'])
                ->firstOrFail();

            if ($sponsor->status !== 'active') {
                throw ValidationException::withMessages([
                    'sponsor_id' => 'لا يمكن ربط كفالة بكفيل غير نشط.',
                ]);
            }

            $bracket = AgeBracket::query()
                ->whereKey((int) $data['age_bracket_id'])
                ->firstOrFail();

            if (! $bracket->is_active) {
                throw ValidationException::withMessages([
                    'age_bracket_id' => 'الفئة العمرية المحددة غير نشطة.',
                ]);
            }

            if ($bracket->gender_scope !== 'all' && $bracket->gender_scope !== $orphan->gender) {
                throw ValidationException::withMessages([
                    'age_bracket_id' => 'الفئة العمرية لا تتوافق مع جنس اليتيم.',
                ]);
            }

            $orphanAge = $orphan->age;
            if ($orphanAge !== null) {
                if ($orphanAge < $bracket->min_age_years || ($bracket->max_age_years !== null && $orphanAge > $bracket->max_age_years)) {
                    throw ValidationException::withMessages([
                        'age_bracket_id' => 'عمر اليتيم خارج نطاق الفئة العمرية المحددة.',
                    ]);
                }
            }

            $rate = SponsorshipRate::query()
                ->whereKey((int) $data['sponsorship_rate_id'])
                ->firstOrFail();

            if (! $rate->isApproved()) {
                throw ValidationException::withMessages([
                    'sponsorship_rate_id' => 'لا يمكن استخدام تسعيرة غير معتمدة.',
                ]);
            }

            if ($rate->age_bracket_id !== $bracket->id) {
                throw ValidationException::withMessages([
                    'sponsorship_rate_id' => 'التسعيرة المحددة لا تتبع الفئة العمرية المختارة.',
                ]);
            }

            $startDate = CarbonImmutable::parse((string) $data['start_date'])->startOfDay();
            $endDate = isset($data['end_date']) && $data['end_date'] !== ''
                ? CarbonImmutable::parse((string) $data['end_date'])->startOfDay()
                : null;

            if ($endDate !== null && $endDate->lessThan($startDate)) {
                throw ValidationException::withMessages([
                    'end_date' => 'تاريخ نهاية الكفالة لا يمكن أن يسبق تاريخ البداية.',
                ]);
            }

            $rateFrom = CarbonImmutable::parse($rate->effective_from->format('Y-m-d'))->startOfDay();
            $rateTo = $rate->effective_to !== null
                ? CarbonImmutable::parse($rate->effective_to->format('Y-m-d'))->startOfDay()
                : null;

            if ($startDate->lessThan($rateFrom) || ($rateTo !== null && $startDate->greaterThan($rateTo))) {
                throw ValidationException::withMessages([
                    'sponsorship_rate_id' => 'تاريخ بداية الكفالة يقع خارج فترة سريان التسعيرة المعتمدة.',
                ]);
            }

            // Lock all active & paused sponsorships for this orphan after locking the orphan row.
            $existingActive = Sponsorship::query()
                ->where('orphan_id', $orphan->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->get();

            $overlappingIds = $existingActive
                ->filter(fn (Sponsorship $existing) => $this->rangesOverlap(
                    $startDate,
                    $endDate,
                    CarbonImmutable::parse($existing->start_date->format('Y-m-d'))->startOfDay(),
                    $existing->end_date ? CarbonImmutable::parse($existing->end_date->format('Y-m-d'))->startOfDay() : null,
                ))
                ->pluck('id')
                ->values()
                ->all();

            $overrideBy = null;
            $rawNotes = trim((string) ($data['notes'] ?? ''));

            if ($overlappingIds !== []) {
                $wantsOverride = (bool) ($data['override_overlap'] ?? false);

                if (! $wantsOverride) {
                    throw new HttpException(
                        409,
                        'يوجد تداخل زمني مع كفالة نشطة أخرى لنفس اليتيم.',
                    );
                }

                if (! $actor->hasPermission('sponsorships.override')) {
                    throw new AuthorizationException('غير مصرح لك بتجاوز تداخل الكفالات.');
                }

                if ($rawNotes === '') {
                    throw ValidationException::withMessages([
                        'notes' => 'سبب تجاوز التداخل إلزامي عند تفعيل التجاوز.',
                    ]);
                }

                $overrideBy = $actor->id;
            }

            // B5: Permanently end all older paused sponsorships for this orphan inside the same transaction.
            $pausedContracts = Sponsorship::query()
                ->where('orphan_id', $orphan->id)
                ->where('status', 'paused')
                ->lockForUpdate()
                ->get();

            foreach ($pausedContracts as $paused) {
                $pausedStart = CarbonImmutable::parse($paused->start_date->format('Y-m-d'))->startOfDay();
                $autoEnd = $startDate->greaterThan($pausedStart)
                    ? $startDate->subDay()
                    : $pausedStart;

                $reason = 'إنهاء تلقائي بسبب إنشاء كفالة جديدة.';
                $oldValues = $paused->only(['status', 'end_date', 'end_reason', 'notes']);

                $paused->forceFill([
                    'status' => 'ended',
                    'end_date' => $autoEnd->format('Y-m-d'),
                    'end_reason' => $reason,
                    'notes' => $this->appendNote($paused->notes, $reason),
                ])->save();

                AuditLogger::log(
                    action: 'sponsorship.ended',
                    entityType: 'sponsorship',
                    entityId: $paused->id,
                    oldValues: $oldValues,
                    newValues: $paused->only(['status', 'end_date', 'end_reason', 'notes']),
                    reason: $reason,
                    userId: $actor->id,
                    ipAddress: $ipAddress,
                );
            }

            $sponsorship = Sponsorship::create([
                'orphan_id' => $orphan->id,
                'sponsor_id' => $sponsor->id,
                'age_bracket_id' => $bracket->id,
                'sponsorship_rate_id' => $rate->id,
                'sponsorship_type' => $data['sponsorship_type'],
                'duration_label' => $data['duration_label'] ?? null,
                'legacy_serial' => $data['legacy_serial'] ?? null,
                'start_date' => $startDate->format('Y-m-d'),
                'end_date' => $endDate?->format('Y-m-d'),
                'status' => 'active',
                'end_reason' => null,
                'overlap_override_by' => $overrideBy,
                'created_by' => $actor->id,
                'notes' => $rawNotes !== '' ? $rawNotes : null,
            ]);

            AuditLogger::log(
                action: $overrideBy !== null ? 'sponsorship.created_with_override' : 'sponsorship.created',
                entityType: 'sponsorship',
                entityId: $sponsorship->id,
                oldValues: null,
                newValues: array_merge(
                    $sponsorship->only([
                        'orphan_id',
                        'sponsor_id',
                        'age_bracket_id',
                        'sponsorship_rate_id',
                        'sponsorship_type',
                        'duration_label',
                        'start_date',
                        'end_date',
                        'status',
                        'overlap_override_by',
                        'created_by',
                        'notes',
                    ]),
                    $overlappingIds !== [] ? ['overlapping_sponsorship_ids' => $overlappingIds] : [],
                ),
                reason: $overrideBy !== null ? $rawNotes : null,
                userId: $actor->id,
                ipAddress: $ipAddress,
            );

            $this->syncOrphanStatus($orphan);

            return $sponsorship;
        });
    }

    public function pause(Sponsorship $sponsorship, string $reason, User $actor, ?string $ipAddress = null): Sponsorship
    {
        return DB::transaction(function () use ($sponsorship, $reason, $actor, $ipAddress): Sponsorship {
            $orphan = Orphan::query()
                ->whereKey($sponsorship->orphan_id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked = Sponsorship::query()
                ->whereKey($sponsorship->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'active') {
                throw ValidationException::withMessages([
                    'status' => 'لا يمكن إيقاف إلا كفالة نشطة.',
                ]);
            }

            $oldValues = $locked->only(['status', 'notes']);
            $locked->forceFill([
                'status' => 'paused',
                'notes' => $this->appendNote($locked->notes, "إيقاف مؤقت: {$reason}"),
            ])->save();

            AuditLogger::log(
                action: 'sponsorship.paused',
                entityType: 'sponsorship',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: $locked->only(['status', 'notes']),
                reason: $reason,
                userId: $actor->id,
                ipAddress: $ipAddress,
            );

            $this->syncOrphanStatus($orphan);

            return $locked;
        });
    }

    public function resume(Sponsorship $sponsorship, User $actor, ?string $ipAddress = null): Sponsorship
    {
        return DB::transaction(function () use ($sponsorship, $actor, $ipAddress): Sponsorship {
            $orphan = Orphan::query()
                ->whereKey($sponsorship->orphan_id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked = Sponsorship::query()
                ->whereKey($sponsorship->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'paused') {
                throw ValidationException::withMessages([
                    'status' => 'لا يمكن استئناف إلا كفالة موقوفة مؤقتاً؛ الكفالة المنتهية لا تُستأنف أبداً.',
                ]);
            }

            // B5: Block resume if any newer sponsorship exists for this orphan.
            $hasNewer = Sponsorship::query()
                ->where('orphan_id', $orphan->id)
                ->whereKeyNot($locked->id)
                ->where(function ($q) use ($locked): void {
                    $q->where('created_at', '>', $locked->created_at)
                        ->orWhere(function ($sub) use ($locked): void {
                            $sub->where('id', '>', $locked->id);
                        });
                })
                ->lockForUpdate()
                ->exists();

            if ($hasNewer) {
                throw ValidationException::withMessages([
                    'status' => 'لا يمكن استئناف هذه الكفالة لوجود كفالة أحدث لنفس اليتيم.',
                ]);
            }

            $lockedStart = CarbonImmutable::parse($locked->start_date->format('Y-m-d'))->startOfDay();
            $lockedEnd = $locked->end_date ? CarbonImmutable::parse($locked->end_date->format('Y-m-d'))->startOfDay() : null;

            $hasOverlap = Sponsorship::query()
                ->where('orphan_id', $orphan->id)
                ->where('status', 'active')
                ->whereKeyNot($locked->id)
                ->lockForUpdate()
                ->get()
                ->contains(fn (Sponsorship $active) => $this->rangesOverlap(
                    $lockedStart,
                    $lockedEnd,
                    CarbonImmutable::parse($active->start_date->format('Y-m-d'))->startOfDay(),
                    $active->end_date ? CarbonImmutable::parse($active->end_date->format('Y-m-d'))->startOfDay() : null,
                ));

            if ($hasOverlap) {
                throw new HttpException(409, 'لا يمكن استئناف الكفالة بسبب تداخلها مع كفالة نشطة أخرى.');
            }

            $oldValues = $locked->only(['status']);
            $locked->forceFill(['status' => 'active'])->save();

            AuditLogger::log(
                action: 'sponsorship.resumed',
                entityType: 'sponsorship',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: $locked->only(['status']),
                userId: $actor->id,
                ipAddress: $ipAddress,
            );

            $this->syncOrphanStatus($orphan);

            return $locked;
        });
    }

    public function end(Sponsorship $sponsorship, string $endDate, string $endReason, User $actor, ?string $ipAddress = null): Sponsorship
    {
        return DB::transaction(function () use ($sponsorship, $endDate, $endReason, $actor, $ipAddress): Sponsorship {
            $orphan = Orphan::query()
                ->whereKey($sponsorship->orphan_id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked = Sponsorship::query()
                ->whereKey($sponsorship->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === 'ended') {
                throw ValidationException::withMessages([
                    'status' => 'هذه الكفالة منتهية مسبقاً.',
                ]);
            }

            $startDate = CarbonImmutable::parse($locked->start_date->format('Y-m-d'))->startOfDay();
            $parsedEnd = CarbonImmutable::parse($endDate)->startOfDay();

            if ($parsedEnd->lessThan($startDate)) {
                throw ValidationException::withMessages([
                    'end_date' => 'تاريخ نهاية الكفالة لا يمكن أن يسبق تاريخ البداية.',
                ]);
            }

            $oldValues = $locked->only(['status', 'end_date', 'end_reason', 'notes']);
            $locked->forceFill([
                'status' => 'ended',
                'end_date' => $parsedEnd->format('Y-m-d'),
                'end_reason' => $endReason,
                'notes' => $this->appendNote($locked->notes, "إنهاء: {$endReason}"),
            ])->save();

            AuditLogger::log(
                action: 'sponsorship.ended',
                entityType: 'sponsorship',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: $locked->only(['status', 'end_date', 'end_reason', 'notes']),
                reason: $endReason,
                userId: $actor->id,
                ipAddress: $ipAddress,
            );

            $this->syncOrphanStatus($orphan);

            return $locked;
        });
    }

    /**
     * B6: Derive orphan sponsorship_status using strict priority:
     * active ('sponsored') > paused ('paused') > ended ('ended') > 'unsponsored'.
     * Deterministic current_age_bracket_id from latest remaining active sponsorship.
     */
    private function syncOrphanStatus(Orphan $orphan): void
    {
        $contracts = Sponsorship::query()
            ->where('orphan_id', $orphan->id)
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get(['id', 'status', 'age_bracket_id', 'start_date']);

        $active = $contracts->firstWhere('status', 'active');
        if ($active !== null) {
            $orphan->forceFill([
                'sponsorship_status' => 'sponsored',
                'current_age_bracket_id' => $active->age_bracket_id,
            ])->save();

            return;
        }

        if ($contracts->contains('status', 'paused')) {
            $orphan->forceFill(['sponsorship_status' => 'paused'])->save();

            return;
        }

        if ($contracts->contains('status', 'ended')) {
            $orphan->forceFill(['sponsorship_status' => 'ended'])->save();

            return;
        }

        $orphan->forceFill(['sponsorship_status' => 'unsponsored'])->save();
    }

    private function rangesOverlap(
        CarbonImmutable $aStart,
        ?CarbonImmutable $aEnd,
        CarbonImmutable $bStart,
        ?CarbonImmutable $bEnd,
    ): bool {
        $aCoversBStart = $aEnd === null || ! $aEnd->lessThan($bStart);
        $bCoversAStart = $bEnd === null || ! $bEnd->lessThan($aStart);

        return $aCoversBStart && $bCoversAStart;
    }

    private function appendNote(?string $existing, string $entry): string
    {
        $trimmed = trim((string) $existing);

        return $trimmed === '' ? $entry : "{$trimmed}\n{$entry}";
    }
}
