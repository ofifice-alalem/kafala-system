<?php

namespace App\Services;

use App\Models\AgeBracket;
use App\Models\Orphan;
use App\Models\Sponsorship;
use App\Models\SponsorshipRate;
use App\Support\BusinessTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Authoritative Phase 03 S3 billing-month eligibility and per-month historical
 * age-bracket/rate resolver (D1, D2, D4, M-1, M-3, m-2).
 *
 * Missed months are operational indicators only — never sponsor debt or receivables.
 */
class BillingMonthEligibilityService
{
    /**
     * Latest (billing_year, billing_month) actually covered by an active receipt_items row.
     *
     * @return array{year: int, month: int}|null
     */
    public function lastCoveredMonth(int $orphanId, ?int $excludeSponsorshipId = null): ?array
    {
        $row = DB::table('receipt_items')
            ->where('orphan_id', $orphanId)
            ->where('is_active', 1)
            ->when($excludeSponsorshipId !== null, fn ($q) => $q->where('sponsorship_id', '!=', $excludeSponsorshipId))
            ->orderByDesc('billing_year')
            ->orderByDesc('billing_month')
            ->first(['billing_year', 'billing_month']);

        if ($row === null) {
            return null;
        }

        return [
            'year' => (int) $row->billing_year,
            'month' => (int) $row->billing_month,
        ];
    }

    /**
     * List eligible uncovered calendar months (operational indicator only, zero debt)
     * for an active sponsorship up to the current business-timezone month (D2) and
     * benefit_end_date (M-3).
     *
     * @return array{
     *   last_covered_month: string|null,
     *   current_business_month: string,
     *   uncovered_months: array<int, array{
     *     billing_year: int,
     *     billing_month: int,
     *     period: string,
     *     is_retroactive: bool,
     *     age_bracket_id: int|null,
     *     age_bracket_name: string|null,
     *     sponsorship_rate_id: int|null,
     *     total_amount: string|null,
     *     orphan_share: string|null,
     *     association_share: string|null,
     *     resolution_error: string|null
     *   }>
     * }
     */
    public function eligibleUncoveredMonths(Sponsorship $sponsorship): array
    {
        $orphan = $sponsorship->orphan ?? Orphan::query()->findOrFail($sponsorship->orphan_id);
        $now = BusinessTimezone::now();
        $currentPeriod = $this->periodKey($now->year, $now->month);
        $lastCovered = $this->lastCoveredMonth($orphan->id);

        if (
            $sponsorship->status !== 'active'
            || $sponsorship->start_billing_year === null
            || $sponsorship->start_billing_month === null
            || $orphan->benefit_start_date === null
        ) {
            return [
                'last_covered_month' => $lastCovered ? $this->formatPeriod($lastCovered['year'], $lastCovered['month']) : null,
                'current_business_month' => $this->formatPeriod($now->year, $now->month),
                'uncovered_months' => [],
            ];
        }

        $startKey = max(
            $this->periodKey((int) $sponsorship->start_billing_year, (int) $sponsorship->start_billing_month),
            $this->periodKey((int) $orphan->benefit_start_date->year, (int) $orphan->benefit_start_date->month),
        );

        $lastOther = $this->lastCoveredMonth($orphan->id, $sponsorship->id);
        if ($lastOther !== null) {
            $nextAfterOther = $this->nextMonth($lastOther['year'], $lastOther['month']);
            $startKey = max($startKey, $this->periodKey($nextAfterOther['year'], $nextAfterOther['month']));
        }

        $endKey = $currentPeriod;
        if ($orphan->benefit_status === 'terminated') {
            if ($orphan->benefit_end_date === null) {
                return [
                    'last_covered_month' => $lastCovered ? $this->formatPeriod($lastCovered['year'], $lastCovered['month']) : null,
                    'current_business_month' => $this->formatPeriod($now->year, $now->month),
                    'uncovered_months' => [],
                ];
            }

            $endKey = min($endKey, $this->periodKey((int) $orphan->benefit_end_date->year, (int) $orphan->benefit_end_date->month));
        }

        if ($startKey > $endKey) {
            return [
                'last_covered_month' => $lastCovered ? $this->formatPeriod($lastCovered['year'], $lastCovered['month']) : null,
                'current_business_month' => $this->formatPeriod($now->year, $now->month),
                'uncovered_months' => [],
            ];
        }

        $activeLookup = DB::table('receipt_items')
            ->where('orphan_id', $orphan->id)
            ->where('is_active', 1)
            ->get(['billing_year', 'billing_month'])
            ->mapWithKeys(fn ($r) => [$this->periodKey((int) $r->billing_year, (int) $r->billing_month) => true])
            ->all();

        $cursorYear = intdiv($startKey, 100);
        $cursorMonth = $startKey % 100;
        $contractStartPeriod = $this->periodKey((int) $sponsorship->start_date->year, (int) $sponsorship->start_date->month);
        $results = [];

        while ($this->periodKey($cursorYear, $cursorMonth) <= $endKey) {
            $key = $this->periodKey($cursorYear, $cursorMonth);
            if (! isset($activeLookup[$key])) {
                $entry = [
                    'billing_year' => $cursorYear,
                    'billing_month' => $cursorMonth,
                    'period' => $this->formatPeriod($cursorYear, $cursorMonth),
                    'is_retroactive' => $key < $contractStartPeriod,
                    'age_bracket_id' => null,
                    'age_bracket_name' => null,
                    'sponsorship_rate_id' => null,
                    'total_amount' => null,
                    'orphan_share' => null,
                    'association_share' => null,
                    'resolution_error' => null,
                ];

                try {
                    $resolved = $this->resolveBracketAndRateForMonth($orphan, $cursorYear, $cursorMonth);
                    $entry['age_bracket_id'] = $resolved['age_bracket']->id;
                    $entry['age_bracket_name'] = $resolved['age_bracket']->name;
                    $entry['sponsorship_rate_id'] = $resolved['rate']->id;
                    $entry['total_amount'] = $resolved['total_amount'];
                    $entry['orphan_share'] = $resolved['orphan_share'];
                    $entry['association_share'] = $resolved['association_share'];
                } catch (ValidationException $e) {
                    $entry['resolution_error'] = collect($e->errors())->flatten()->first();
                }

                $results[] = $entry;
            }

            $next = $this->nextMonth($cursorYear, $cursorMonth);
            $cursorYear = $next['year'];
            $cursorMonth = $next['month'];
        }

        return [
            'last_covered_month' => $lastCovered ? $this->formatPeriod($lastCovered['year'], $lastCovered['month']) : null,
            'current_business_month' => $this->formatPeriod($now->year, $now->month),
            'uncovered_months' => $results,
        ];
    }

    /**
     * Validate a single target billing month for allocation and resolve the historical
     * age bracket and approved rate effective on YYYY-MM-01 (D1, D2, D4, M-1, M-3, m-2).
     *
     * @return array{
     *   billing_year: int,
     *   billing_month: int,
     *   is_retroactive: bool,
     *   age_bracket: AgeBracket,
     *   rate: SponsorshipRate,
     *   total_amount: string,
     *   orphan_share: string,
     *   association_share: string
     * }
     */
    public function resolveForMonth(Sponsorship $sponsorship, Orphan $orphan, int $year, int $month): array
    {
        if ($sponsorship->status !== 'active') {
            throw ValidationException::withMessages([
                'items' => 'لا يمكن تخصيص مبالغ لكفالة غير نشطة.',
            ]);
        }

        if ($sponsorship->start_billing_year === null || $sponsorship->start_billing_month === null) {
            throw ValidationException::withMessages([
                'items' => 'يجب استكمال أول شهر فوترة لهذه الكفالة القديمة قبل التخصيص.',
            ]);
        }

        $targetKey = $this->periodKey($year, $month);
        $now = BusinessTimezone::now();
        $currentKey = $this->periodKey($now->year, $now->month);

        // D2: Future billing months are strictly prohibited server-side.
        if ($targetKey > $currentKey) {
            $targetLabel = $this->formatPeriod($year, $month);
            $currentLabel = $this->formatPeriod($now->year, $now->month);

            throw ValidationException::withMessages([
                'items' => "لا يمكن تخصيص شهر مستقبلي ({$targetLabel})؛ الشهر الحالي هو ({$currentLabel}).",
            ]);
        }

        // D1 & M-3: Must be >= sponsorship.start_billing_year/month.
        $contractFirstKey = $this->periodKey((int) $sponsorship->start_billing_year, (int) $sponsorship->start_billing_month);
        if ($targetKey < $contractFirstKey) {
            $firstLabel = $this->formatPeriod((int) $sponsorship->start_billing_year, (int) $sponsorship->start_billing_month);

            throw ValidationException::withMessages([
                'items' => "لا يمكن تخصيص شهر قبل أول شهر فوترة للعقد ({$firstLabel}).",
            ]);
        }

        // D1 & M-3: Must be >= orphans.benefit_start_date calendar month.
        if ($orphan->benefit_start_date === null) {
            throw ValidationException::withMessages([
                'items' => 'تاريخ بداية استفادة اليتيم غير محدد.',
            ]);
        }

        $benefitStartKey = $this->periodKey((int) $orphan->benefit_start_date->year, (int) $orphan->benefit_start_date->month);
        if ($targetKey < $benefitStartKey) {
            $benefitStartLabel = $this->formatPeriod((int) $orphan->benefit_start_date->year, (int) $orphan->benefit_start_date->month);

            throw ValidationException::withMessages([
                'items' => "لا يمكن تخصيص شهر قبل بداية استفادة اليتيم ({$benefitStartLabel}).",
            ]);
        }

        // M-3: Terminated orphan keeps historical eligibility through benefit_end_date month inclusive.
        if ($orphan->benefit_status === 'terminated') {
            if ($orphan->benefit_end_date === null) {
                throw ValidationException::withMessages([
                    'items' => 'لا يمكن تخصيص أشهر ليتيم منتهية استفادته بدون تاريخ انتهاء استفادة محدد.',
                ]);
            }

            $benefitEndKey = $this->periodKey((int) $orphan->benefit_end_date->year, (int) $orphan->benefit_end_date->month);
            if ($targetKey > $benefitEndKey) {
                $benefitEndLabel = $this->formatPeriod((int) $orphan->benefit_end_date->year, (int) $orphan->benefit_end_date->month);

                throw ValidationException::withMessages([
                    'items' => "لا يمكن تخصيص شهر بعد انتهاء استفادة اليتيم ({$benefitEndLabel}).",
                ]);
            }
        }

        // m-2: Defensive D1 guard — reject any month <= latest active allocated month on another sponsorship.
        $lastOther = $this->lastCoveredMonth($orphan->id, $sponsorship->id);
        if ($lastOther !== null && $targetKey <= $this->periodKey($lastOther['year'], $lastOther['month'])) {
            $lastOtherLabel = $this->formatPeriod($lastOther['year'], $lastOther['month']);

            throw ValidationException::withMessages([
                'items' => "لا يمكن تخصيص شهر لا يتبع آخر شهر مغطى في كفالة سابقة ({$lastOtherLabel}).",
            ]);
        }

        $resolved = $this->resolveBracketAndRateForMonth($orphan, $year, $month);
        $contractStartPeriod = $this->periodKey((int) $sponsorship->start_date->year, (int) $sponsorship->start_date->month);

        return [
            'billing_year' => $year,
            'billing_month' => $month,
            'is_retroactive' => $targetKey < $contractStartPeriod,
            'age_bracket' => $resolved['age_bracket'],
            'rate' => $resolved['rate'],
            'total_amount' => $resolved['total_amount'],
            'orphan_share' => $resolved['orphan_share'],
            'association_share' => $resolved['association_share'],
        ];
    }

    /**
     * D4 & M-1: Evaluate orphan age as of YYYY-MM-01, match active bracket using
     * the preserved Phase 02 inclusive rule (min_age_years <= age <= max_age_years),
     * reject zero or ambiguous multiple matches with 422, then resolve the single
     * effective approved rate for YYYY-MM-01.
     *
     * @return array{
     *   age_bracket: AgeBracket,
     *   rate: SponsorshipRate,
     *   total_amount: string,
     *   orphan_share: string,
     *   association_share: string
     * }
     */
    private function resolveBracketAndRateForMonth(Orphan $orphan, int $year, int $month): array
    {
        if ($orphan->birth_date === null) {
            throw ValidationException::withMessages([
                'items' => 'تاريخ ميلاد اليتيم غير محدد، لا يمكن تحديد الفئة العمرية.',
            ]);
        }

        $referenceDate = CarbonImmutable::create($year, $month, 1)->startOfDay();
        $birthDate = CarbonImmutable::parse($orphan->birth_date->format('Y-m-d'))->startOfDay();

        if ($referenceDate->lessThan($birthDate)) {
            $label = $this->formatPeriod($year, $month);

            throw ValidationException::withMessages([
                'items' => "شهر الفوترة ({$label}) يسبق تاريخ ميلاد اليتيم.",
            ]);
        }

        $age = (int) $birthDate->diffInYears($referenceDate);
        $periodLabel = $this->formatPeriod($year, $month);

        $matchingBrackets = AgeBracket::query()
            ->where('is_active', true)
            ->where(function ($q) use ($orphan): void {
                $q->where('gender_scope', 'all')
                    ->orWhere('gender_scope', $orphan->gender);
            })
            ->where('min_age_years', '<=', $age)
            ->where(function ($q) use ($age): void {
                $q->whereNull('max_age_years')
                    ->orWhere('max_age_years', '>=', $age);
            })
            ->orderBy('id')
            ->get();

        if ($matchingBrackets->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => "لا توجد فئة عمرية نشطة مطابقة لعمر اليتيم ({$age}) في شهر ({$periodLabel}).",
            ]);
        }

        if ($matchingBrackets->count() > 1) {
            throw ValidationException::withMessages([
                'items' => "يوجد تطابق غامض مع أكثر من فئة عمرية نشطة لعمر اليتيم ({$age}) في شهر ({$periodLabel}). يجب تصحيح تداخل الفئات العمرية.",
            ]);
        }

        /** @var AgeBracket $bracket */
        $bracket = $matchingBrackets->first();
        $refDateString = $referenceDate->format('Y-m-d');

        $matchingRates = SponsorshipRate::query()
            ->where('age_bracket_id', $bracket->id)
            ->whereNotNull('approved_by')
            ->whereDate('effective_from', '<=', $refDateString)
            ->where(function ($q) use ($refDateString): void {
                $q->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $refDateString);
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();

        if ($matchingRates->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => "لا توجد تسعيرة معتمدة سارية للفئة ({$bracket->name}) في شهر ({$periodLabel}).",
            ]);
        }

        if ($matchingRates->count() > 1) {
            throw ValidationException::withMessages([
                'items' => "يوجد أكثر من تسعيرة معتمدة متداخلة للفئة ({$bracket->name}) في شهر ({$periodLabel}).",
            ]);
        }

        /** @var SponsorshipRate $rate */
        $rate = $matchingRates->first();

        return [
            'age_bracket' => $bracket,
            'rate' => $rate,
            'total_amount' => bcadd(trim((string) $rate->total_amount), '0.00', 2),
            'orphan_share' => bcadd(trim((string) $rate->orphan_share), '0.00', 2),
            'association_share' => bcadd(trim((string) $rate->association_share), '0.00', 2),
        ];
    }

    private function periodKey(int $year, int $month): int
    {
        return ($year * 100) + $month;
    }

    private function formatPeriod(int $year, int $month): string
    {
        return sprintf('%04d-%02d', $year, $month);
    }

    /**
     * @return array{year: int, month: int}
     */
    private function nextMonth(int $year, int $month): array
    {
        if ($month === 12) {
            return ['year' => $year + 1, 'month' => 1];
        }

        return ['year' => $year, 'month' => $month + 1];
    }
}
