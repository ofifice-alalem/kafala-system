<?php

namespace App\Services;

use App\Models\AgeBracket;
use App\Models\Alert;
use App\Models\Sponsorship;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class AlertGenerationService
{
    /**
     * Generate S4 alerts (age_transition and sponsorship_end only) idempotently.
     * Uses DB UNIQUE constraint (alerts_active_unique_key) as the final concurrency safeguard.
     *
     * @return array{created: int, skipped: int}
     */
    public function generate(?CarbonImmutable $asOfDate = null, ?int $actorId = null, ?string $ipAddress = null): array
    {
        $today = ($asOfDate ?? CarbonImmutable::now())->startOfDay();
        $created = 0;
        $skipped = 0;

        $activeBrackets = AgeBracket::query()
            ->where('is_active', true)
            ->orderBy('min_age_years')
            ->orderBy('id')
            ->limit(100)
            ->get(['id', 'name', 'min_age_years', 'max_age_years', 'gender_scope', 'is_active']);

        Sponsorship::query()
            ->with([
                'orphan:id,orphan_code,full_name,gender,birth_date,benefit_status',
                'ageBracket:id,name,min_age_years,max_age_years,gender_scope,ends_sponsorship_at_max,alert_months_before,is_active',
                'rate:id,age_bracket_id,total_amount',
            ])
            ->where('status', 'active')
            ->whereHas('orphan', function ($q): void {
                $q->where('benefit_status', '!=', 'terminated')
                    ->whereNotNull('birth_date');
            })
            ->whereHas('ageBracket', function ($q): void {
                $q->where('is_active', true)
                    ->whereNotNull('max_age_years');
            })
            ->chunkById(100, function (Collection $sponsorships) use (
                $today,
                $activeBrackets,
                $actorId,
                $ipAddress,
                &$created,
                &$skipped,
            ): void {
                foreach ($sponsorships as $sponsorship) {
                    $orphan = $sponsorship->orphan;
                    $bracket = $sponsorship->ageBracket;

                    if ($orphan === null || $bracket === null || $orphan->birth_date === null || $bracket->max_age_years === null) {
                        continue;
                    }

                    // M3-C: Use no-overflow Carbon date arithmetic for leap-year safety.
                    $birthDate = CarbonImmutable::parse($orphan->birth_date->format('Y-m-d'))->startOfDay();
                    $dueDate = $birthDate->addYearsNoOverflow((int) $bracket->max_age_years);

                    // M3-D: Exclude sponsorships whose end_date is earlier than due_date.
                    if ($sponsorship->end_date !== null) {
                        $contractEnd = CarbonImmutable::parse($sponsorship->end_date->format('Y-m-d'))->startOfDay();
                        if ($contractEnd->lessThan($dueDate)) {
                            continue;
                        }
                    }

                    // M3-B: Read age_brackets.alert_months_before directly (NOT NULL); preserve 0 as valid.
                    $leadMonths = (int) $bracket->alert_months_before;
                    $triggerDate = $dueDate->subMonthsNoOverflow($leadMonths);

                    if ($today->lessThan($triggerDate)) {
                        continue;
                    }

                    $alertType = $bracket->ends_sponsorship_at_max ? 'sponsorship_end' : 'age_transition';
                    $dueDateString = $dueDate->format('Y-m-d');

                    // M3-A: Do not generate a duplicate while an open OR acknowledged alert exists for the same identity.
                    // Regeneration IS permitted after 'resolved' if the triggering condition still holds.
                    $existsActiveOrAcknowledged = Alert::query()
                        ->where('alert_type', $alertType)
                        ->where('orphan_id', $orphan->id)
                        ->where('sponsorship_id', $sponsorship->id)
                        ->whereDate('due_date', $dueDateString)
                        ->whereIn('status', ['open', 'acknowledged'])
                        ->exists();

                    if ($existsActiveOrAcknowledged) {
                        $skipped++;

                        continue;
                    }

                    $currentRate = $sponsorship->rate?->total_amount ?? '—';
                    $nextBracket = $this->findNextBracket($bracket, $orphan->gender, $activeBrackets);

                    if ($alertType === 'sponsorship_end') {
                        $title = "اقتراب بلوغ الحد الأقصى للكفالة: {$orphan->full_name}";
                        $message = "سيبلغ اليتيم ({$orphan->orphan_code}) الحد الأقصى للفئة العمرية ({$bracket->name}) بتاريخ {$dueDateString}. التسعيرة الحالية: {$currentRate}.";
                    } else {
                        $nextInfo = $nextBracket
                            ? "الفئة التالية: {$nextBracket->name}."
                            : 'لا توجد فئة عمرية تالية مفعّلة.';
                        $title = "اقتراب انتقال فئة عمرية: {$orphan->full_name}";
                        $message = "سينتقل اليتيم ({$orphan->orphan_code}) من الفئة ({$bracket->name}) بتاريخ {$dueDateString}. التسعيرة الحالية: {$currentRate}. {$nextInfo}";
                    }

                    try {
                        DB::transaction(function () use ($alertType, $orphan, $sponsorship, $title, $message, $dueDateString): void {
                            Alert::create([
                                'alert_type' => $alertType,
                                'orphan_id' => $orphan->id,
                                'sponsorship_id' => $sponsorship->id,
                                'expense_category_id' => null,
                                'title' => $title,
                                'message' => $message,
                                'due_date' => $dueDateString,
                                'status' => 'open',
                            ]);
                        });

                        $created++;
                    } catch (QueryException $e) {
                        // M2: Suppress ONLY confirmed duplicate violations of alerts_active_unique_key.
                        if ($this->isActiveAlertUniqueViolation($e)) {
                            $skipped++;

                            continue;
                        }

                        // Rethrow FK, NOT NULL, CHECK, and all other integrity violations.
                        throw $e;
                    }
                }

                if ($actorId !== null || $created > 0) {
                    AuditLogger::log(
                        action: 'alerts.generated',
                        entityType: 'alert',
                        entityId: null,
                        oldValues: null,
                        newValues: [
                            'as_of_date' => $today->format('Y-m-d'),
                            'created' => $created,
                            'skipped' => $skipped,
                        ],
                        userId: $actorId,
                        ipAddress: $ipAddress,
                    );
                }
            });

        return [
            'created' => $created,
            'skipped' => $skipped,
        ];
    }

    /**
     * M2: Precise driver-specific detection for alerts_active_unique_key violations ONLY.
     */
    public function isActiveAlertUniqueViolation(QueryException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;
        $message = $exception->getMessage();

        // MariaDB / MySQL duplicate key error 1062 referencing alerts_active_unique_key.
        if ($driverCode === 1062 && str_contains($message, 'alerts_active_unique_key')) {
            return true;
        }

        // SQLite constraint error 19 (SQLITE_CONSTRAINT) or 2067 (SQLITE_CONSTRAINT_UNIQUE)
        // specifically referencing alerts.active_alert_key.
        if (in_array($driverCode, [19, 2067], true) && str_contains($message, 'UNIQUE constraint failed: alerts.active_alert_key')) {
            return true;
        }

        return false;
    }

    /**
     * @param  Collection<int, AgeBracket>  $activeBrackets
     */
    private function findNextBracket(AgeBracket $current, string $gender, Collection $activeBrackets): ?AgeBracket
    {
        if ($current->max_age_years === null) {
            return null;
        }

        return $activeBrackets->first(
            fn (AgeBracket $candidate) => $candidate->id !== $current->id
                && $candidate->min_age_years >= $current->max_age_years
                && ($candidate->gender_scope === 'all' || $candidate->gender_scope === $gender)
        );
    }
}
