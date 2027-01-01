<?php

namespace App\Support;

use App\Models\Sponsorship;
use App\Services\BillingMonthEligibilityService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds live monthly coverage data by reusing BillingMonthEligibilityService::annualCoverageForYear()
 * so base + top_up receipt_items are aggregated accurately (BCMath, zero floats) and expose
 * covered, shortfall, surplus, and future-paid states consistently across Sponsor & Orphan pages.
 *
 * Missed / uncovered months and shortfalls are strictly operational indicators — zero debt language.
 */
class CoverageTimelineBuilder
{
    public function __construct(
        private readonly BillingMonthEligibilityService $eligibilityService,
    ) {}

    /**
     * Build coverage timelines for a collection of sponsorships.
     *
     * @param  Collection<int, Sponsorship>  $sponsorships
     * @return array<int, array{
     *   sponsorship_id: int,
     *   last_covered_month: string|null,
     *   current_business_month: string,
     *   covered_months: array<int, array{
     *     billing_year: int,
     *     billing_month: int,
     *     period: string,
     *     total_amount: string,
     *     orphan_share: string,
     *     association_share: string,
     *     is_retroactive: bool,
     *     state: 'covered'|'shortfall',
     *     is_future: bool,
     *     required_amount: string|null,
     *     remaining: string,
     *     surplus: string
     *   }>,
     *   uncovered_months: array<int, array{
     *     billing_year: int,
     *     billing_month: int,
     *     period: string,
     *     is_retroactive: bool,
     *     total_amount: string|null,
     *     resolution_error: string|null
     *   }>
     * }>
     */
    public function forSponsorships(Collection $sponsorships): array
    {
        if ($sponsorships->isEmpty()) {
            return [];
        }

        $sponsorshipIds = $sponsorships->pluck('id')->all();

        // Aggregate active base + top_up rows per (sponsorship_id, billing_year, billing_month) in BCMath.
        $rawRows = DB::table('receipt_items')
            ->whereIn('sponsorship_id', $sponsorshipIds)
            ->where('is_active', 1)
            ->orderBy('billing_year')
            ->orderBy('billing_month')
            ->orderBy('id')
            ->get([
                'sponsorship_id',
                'billing_year',
                'billing_month',
                'line_kind',
                'total_amount',
                'orphan_share',
                'association_share',
                'is_retroactive',
            ])
            ->groupBy('sponsorship_id');

        $now = BusinessTimezone::now();
        $currentBusinessMonth = $now->format('Y-m');
        $result = [];

        foreach ($sponsorships as $sponsorship) {
            $spRows = $rawRows->get($sponsorship->id, collect());

            // Group rows by period key so base + top_up combine into one monthly entry.
            $aggregatedByPeriod = [];
            $years = [$now->year];

            foreach ($spRows as $row) {
                $year = (int) $row->billing_year;
                $month = (int) $row->billing_month;
                $period = sprintf('%04d-%02d', $year, $month);
                $years[] = $year;

                if (! isset($aggregatedByPeriod[$period])) {
                    $aggregatedByPeriod[$period] = [
                        'billing_year' => $year,
                        'billing_month' => $month,
                        'period' => $period,
                        'total_amount' => '0.00',
                        'orphan_share' => '0.00',
                        'association_share' => '0.00',
                        'is_retroactive' => false,
                    ];
                }

                $aggregatedByPeriod[$period]['total_amount'] = bcadd(
                    $aggregatedByPeriod[$period]['total_amount'],
                    bcadd((string) $row->total_amount, '0.00', 2),
                    2,
                );
                $aggregatedByPeriod[$period]['orphan_share'] = bcadd(
                    $aggregatedByPeriod[$period]['orphan_share'],
                    bcadd((string) $row->orphan_share, '0.00', 2),
                    2,
                );
                $aggregatedByPeriod[$period]['association_share'] = bcadd(
                    $aggregatedByPeriod[$period]['association_share'],
                    bcadd((string) $row->association_share, '0.00', 2),
                    2,
                );

                if ($row->line_kind === 'base') {
                    $aggregatedByPeriod[$period]['is_retroactive'] = (bool) $row->is_retroactive;
                }
            }

            // Reuse BillingMonthEligibilityService::annualCoverageForYear() for authoritative state,
            // shortfall, surplus, and is_future resolution per year.
            $coverageByPeriod = [];
            foreach (array_unique($years) as $year) {
                foreach ($this->eligibilityService->annualCoverageForYear($sponsorship, (int) $year) as $entry) {
                    $coverageByPeriod[$entry['period']] = $entry;
                }
            }

            ksort($aggregatedByPeriod);
            $coveredMonths = [];

            foreach ($aggregatedByPeriod as $period => $agg) {
                $eval = $coverageByPeriod[$period] ?? null;
                $isFuture = $eval['is_future'] ?? ($period > $currentBusinessMonth);
                $state = ($eval !== null && $eval['state'] === 'shortfall') ? 'shortfall' : 'covered';
                $remaining = $eval['remaining'] ?? '0.00';
                $surplus = $eval['surplus'] ?? '0.00';
                $requiredAmount = $eval['required_amount'] ?? $agg['total_amount'];

                $coveredMonths[] = [
                    'billing_year' => $agg['billing_year'],
                    'billing_month' => $agg['billing_month'],
                    'period' => $period,
                    'total_amount' => $agg['total_amount'],
                    'orphan_share' => $agg['orphan_share'],
                    'association_share' => $agg['association_share'],
                    'is_retroactive' => $agg['is_retroactive'],
                    'state' => $state,
                    'is_future' => (bool) $isFuture,
                    'required_amount' => $requiredAmount,
                    'remaining' => $remaining,
                    'surplus' => $surplus,
                ];
            }

            $uncoveredMonths = [];
            $lastCoveredMonth = null;
            $effectiveCurrentMonth = $currentBusinessMonth;

            if ($sponsorship->status === 'active') {
                $eligibility = $this->eligibilityService->eligibleUncoveredMonths($sponsorship);
                $lastCoveredMonth = $eligibility['last_covered_month'];
                $effectiveCurrentMonth = $eligibility['current_business_month'];
                $uncoveredMonths = array_map(fn (array $m) => [
                    'billing_year' => $m['billing_year'],
                    'billing_month' => $m['billing_month'],
                    'period' => $m['period'],
                    'is_retroactive' => $m['is_retroactive'],
                    'total_amount' => $m['total_amount'],
                    'resolution_error' => $m['resolution_error'],
                ], $eligibility['uncovered_months']);
            } elseif ($coveredMonths !== []) {
                $lastCoveredMonth = $coveredMonths[count($coveredMonths) - 1]['period'];
            }

            $result[] = [
                'sponsorship_id' => $sponsorship->id,
                'last_covered_month' => $lastCoveredMonth,
                'current_business_month' => $effectiveCurrentMonth,
                'covered_months' => $coveredMonths,
                'uncovered_months' => $uncoveredMonths,
            ];
        }

        return $result;
    }
}
