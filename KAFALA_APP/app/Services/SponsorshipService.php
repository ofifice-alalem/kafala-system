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
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SponsorshipService
{
    /**
     * Atomically create a sponsorship with orphan-first locking, single-active-sponsorship
     * enforcement (HTTP 409), D1 first-billing-month validation, D4 initial YYYY-MM-01
     * snapshot evaluation, and D3 orphan status synchronization.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor, ?string $ipAddress = null): Sponsorship
    {
        try {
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

                $startBillingYear = (int) $data['start_billing_year'];
                $startBillingMonth = (int) $data['start_billing_month'];
                $billingMonthStart = CarbonImmutable::create($startBillingYear, $startBillingMonth, 1)->startOfDay();

                // D1: Minimum first billing month is the calendar month containing benefit_start_date.
                $this->validateFirstBillingMonthAgainstBenefitStart($orphan, $startBillingYear, $startBillingMonth);

                // D1: Must be strictly after the latest active allocated month in receipt_items.
                $latestAllocated = DB::table('receipt_items')
                    ->where('orphan_id', $orphan->id)
                    ->where('is_active', 1)
                    ->orderByDesc('billing_year')
                    ->orderByDesc('billing_month')
                    ->first(['billing_year', 'billing_month']);

                if ($latestAllocated !== null) {
                    $selectedKey = $this->periodKey($startBillingYear, $startBillingMonth);
                    $lastKey = $this->periodKey((int) $latestAllocated->billing_year, (int) $latestAllocated->billing_month);

                    if ($selectedKey <= $lastKey) {
                        $lastLabel = sprintf('%04d-%02d', (int) $latestAllocated->billing_year, (int) $latestAllocated->billing_month);

                        throw ValidationException::withMessages([
                            'start_billing_month' => "أول شهر فوترة يجب أن يكون بعد آخر شهر مغطى سابقاً ({$lastLabel}).",
                        ]);
                    }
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

                // D4 (initial contract snapshot only): evaluate orphan age as of YYYY-MM-01.
                if ($orphan->birth_date !== null) {
                    $birthDate = CarbonImmutable::parse($orphan->birth_date->format('Y-m-d'))->startOfDay();

                    if ($billingMonthStart->lessThan($birthDate)) {
                        throw ValidationException::withMessages([
                            'start_billing_month' => 'أول شهر فوترة لا يمكن أن يسبق تاريخ ميلاد اليتيم.',
                        ]);
                    }

                    $orphanAgeAtBillingStart = (int) $birthDate->diffInYears($billingMonthStart);

                    if ($orphanAgeAtBillingStart < $bracket->min_age_years || ($bracket->max_age_years !== null && $orphanAgeAtBillingStart > $bracket->max_age_years)) {
                        throw ValidationException::withMessages([
                            'age_bracket_id' => 'عمر اليتيم في بداية أول شهر فوترة خارج نطاق الفئة العمرية المحددة.',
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

                // D4 (initial contract snapshot only): validate approved rate window against YYYY-MM-01.
                $rateFrom = CarbonImmutable::parse($rate->effective_from->format('Y-m-d'))->startOfDay();
                $rateTo = $rate->effective_to !== null
                    ? CarbonImmutable::parse($rate->effective_to->format('Y-m-d'))->startOfDay()
                    : null;

                if ($billingMonthStart->lessThan($rateFrom) || ($rateTo !== null && $billingMonthStart->greaterThan($rateTo))) {
                    throw ValidationException::withMessages([
                        'sponsorship_rate_id' => 'أول شهر فوترة يقع خارج فترة سريان التسعيرة المعتمدة.',
                    ]);
                }

                // BR-05: Strict single active sponsorship per orphan (no override permitted).
                $hasActiveSponsorship = Sponsorship::query()
                    ->where('orphan_id', $orphan->id)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->exists();

                if ($hasActiveSponsorship) {
                    throw new HttpException(
                        409,
                        'لا يمكن إنشاء كفالة جديدة لوجود كفالة نشطة قائمة لنفس اليتيم. يجب إنهاء الكفالة الحالية أولاً.',
                    );
                }

                $rawNotes = trim((string) ($data['notes'] ?? ''));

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
                    'start_billing_year' => $startBillingYear,
                    'start_billing_month' => $startBillingMonth,
                    'status' => 'active',
                    'end_reason' => null,
                    'created_by' => $actor->id,
                    'notes' => $rawNotes !== '' ? $rawNotes : null,
                ]);

                AuditLogger::log(
                    action: 'sponsorship.created',
                    entityType: 'sponsorship',
                    entityId: $sponsorship->id,
                    oldValues: null,
                    newValues: $sponsorship->only([
                        'orphan_id',
                        'sponsor_id',
                        'age_bracket_id',
                        'sponsorship_rate_id',
                        'sponsorship_type',
                        'duration_label',
                        'start_date',
                        'end_date',
                        'start_billing_year',
                        'start_billing_month',
                        'status',
                        'created_by',
                        'notes',
                    ]),
                    reason: null,
                    userId: $actor->id,
                    ipAddress: $ipAddress,
                );

                $this->syncOrphanStatus($orphan);

                return $sponsorship;
            });
        } catch (QueryException $e) {
            if ($this->isOneActivePerOrphanViolation($e)) {
                throw new HttpException(
                    409,
                    'لا يمكن إنشاء كفالة جديدة لوجود كفالة نشطة قائمة لنفس اليتيم. يجب إنهاء الكفالة الحالية أولاً.',
                    $e,
                );
            }

            throw $e;
        }
    }

    /**
     * R-MAJ-2: Explicitly complete NULL first-billing-month fields on a legacy sponsorship
     * (active or ended). Immutable once populated (HTTP 409). Never mutates age_bracket_id,
     * sponsorship_rate_id, or status.
     */
    public function completeFirstBillingMonth(
        Sponsorship $sponsorship,
        int $year,
        int $month,
        User $actor,
        ?string $ipAddress = null,
    ): Sponsorship {
        return DB::transaction(function () use ($sponsorship, $year, $month, $actor, $ipAddress): Sponsorship {
            // Consistent lock order: parent orphan row FIRST, then sponsorship row.
            $orphan = Orphan::query()
                ->whereKey($sponsorship->orphan_id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked = Sponsorship::query()
                ->whereKey($sponsorship->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->start_billing_year !== null || $locked->start_billing_month !== null) {
                throw new HttpException(
                    409,
                    'أول شهر فوترة مكتمل مسبقاً لهذا العقد ولا يمكن تعديله.',
                );
            }

            // D1: Minimum first billing month is the calendar month containing benefit_start_date.
            $this->validateFirstBillingMonthAgainstBenefitStart($orphan, $year, $month);

            $selectedKey = $this->periodKey($year, $month);

            // Check other sponsorships for the same orphan: selected month must be strictly after their latest active allocated month.
            $latestOtherAllocated = DB::table('receipt_items')
                ->where('orphan_id', $orphan->id)
                ->where('sponsorship_id', '!=', $locked->id)
                ->where('is_active', 1)
                ->orderByDesc('billing_year')
                ->orderByDesc('billing_month')
                ->first(['billing_year', 'billing_month']);

            if ($latestOtherAllocated !== null) {
                $otherLastKey = $this->periodKey((int) $latestOtherAllocated->billing_year, (int) $latestOtherAllocated->billing_month);

                if ($selectedKey <= $otherLastKey) {
                    $lastLabel = sprintf('%04d-%02d', (int) $latestOtherAllocated->billing_year, (int) $latestOtherAllocated->billing_month);

                    throw ValidationException::withMessages([
                        'start_billing_month' => "أول شهر فوترة يجب أن يكون بعد آخر شهر مغطى في كفالة سابقة ({$lastLabel}).",
                    ]);
                }
            }

            // Check this sponsorship's own active allocations: selected month must be <= earliest active allocated month (if any).
            $earliestOwnAllocated = DB::table('receipt_items')
                ->where('sponsorship_id', $locked->id)
                ->where('is_active', 1)
                ->orderBy('billing_year')
                ->orderBy('billing_month')
                ->first(['billing_year', 'billing_month']);

            if ($earliestOwnAllocated !== null) {
                $ownEarliestKey = $this->periodKey((int) $earliestOwnAllocated->billing_year, (int) $earliestOwnAllocated->billing_month);

                if ($selectedKey > $ownEarliestKey) {
                    $earliestLabel = sprintf('%04d-%02d', (int) $earliestOwnAllocated->billing_year, (int) $earliestOwnAllocated->billing_month);

                    throw ValidationException::withMessages([
                        'start_billing_month' => "أول شهر فوترة يتعارض مع أقدم شهر مخصص لهذا العقد ({$earliestLabel}).",
                    ]);
                }
            }

            $oldValues = $locked->only(['start_billing_year', 'start_billing_month']);

            $locked->forceFill([
                'start_billing_year' => $year,
                'start_billing_month' => $month,
            ])->save();

            AuditLogger::log(
                action: 'sponsorship.first_billing_month_completed',
                entityType: 'sponsorship',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: $locked->only(['start_billing_year', 'start_billing_month']),
                userId: $actor->id,
                ipAddress: $ipAddress,
            );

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
     * D3: Derive orphan sponsorship_status using strict priority:
     * active ('sponsored') > ended ('ended') > 'unsponsored'.
     * Deterministic current_age_bracket_id from the active sponsorship.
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

        if ($contracts->contains('status', 'ended')) {
            $orphan->forceFill(['sponsorship_status' => 'ended'])->save();

            return;
        }

        $orphan->forceFill(['sponsorship_status' => 'unsponsored'])->save();
    }

    private function validateFirstBillingMonthAgainstBenefitStart(Orphan $orphan, int $year, int $month): void
    {
        if ($orphan->benefit_start_date === null) {
            throw ValidationException::withMessages([
                'start_billing_month' => 'تاريخ بداية استفادة اليتيم غير محدد، لا يمكن التحقق من أول شهر فوترة.',
            ]);
        }

        $benefitYear = (int) $orphan->benefit_start_date->year;
        $benefitMonth = (int) $orphan->benefit_start_date->month;

        if ($this->periodKey($year, $month) < $this->periodKey($benefitYear, $benefitMonth)) {
            $benefitLabel = sprintf('%04d-%02d', $benefitYear, $benefitMonth);

            throw ValidationException::withMessages([
                'start_billing_month' => "أول شهر فوترة لا يمكن أن يسبق شهر بداية استفادة اليتيم ({$benefitLabel}).",
            ]);
        }
    }

    private function isOneActivePerOrphanViolation(QueryException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;
        $message = $exception->getMessage();

        // MariaDB / MySQL duplicate key error 1062 referencing sponsorships_one_active_per_orphan.
        if ($driverCode === 1062 && str_contains($message, 'sponsorships_one_active_per_orphan')) {
            return true;
        }

        // SQLite constraint error 19 (SQLITE_CONSTRAINT) or 2067 (SQLITE_CONSTRAINT_UNIQUE)
        // specifically referencing sponsorships.orphan_id and sponsorships.active_sponsorship_key.
        if (
            in_array($driverCode, [19, 2067], true)
            && str_contains($message, 'UNIQUE constraint failed: sponsorships.orphan_id, sponsorships.active_sponsorship_key')
        ) {
            return true;
        }

        return false;
    }

    private function periodKey(int $year, int $month): int
    {
        return ($year * 100) + $month;
    }

    private function appendNote(?string $existing, string $entry): string
    {
        $trimmed = trim((string) $existing);

        return $trimmed === '' ? $entry : "{$trimmed}\n{$entry}";
    }
}
