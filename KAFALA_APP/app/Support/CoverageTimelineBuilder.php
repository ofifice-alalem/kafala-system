<?php

namespace App\Support;

use App\Models\Sponsorship;
use App\Services\BillingMonthEligibilityService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds live monthly coverage data from active receipt_items and
 * BillingMonthEligibilityService for Sponsor and Orphan detail pages.
 *
 * Missed / uncovered months are strictly operational indicators — zero debt language.
 */
class CoverageTimelineBuilder
{
    public function __construct(
        private readonly BillingMonthEligibilityService $eligibilityService,
    ) {}

    /**
     * Build coverage timelines keyed by sponsorship_id for a collection of sponsorships.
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
     *     is_retroactive: bool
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

        $coveredBySponsorship = DB::table('receipt_items')
            ->whereIn('sponsorship_id', $sponsorshipIds)
            ->where('is_active', 1)
            ->orderBy('billing_year')
            ->orderBy('billing_month')
            ->get([
                'sponsorship_id',
                'billing_year',
                'billing_month',
                'total_amount',
                'orphan_share',
                'association_share',
                'is_retroactive',
            ])
            ->groupBy('sponsorship_id');

        $currentBusinessMonth = BusinessTimezone::now()->format('Y-m');
        $result = [];

        foreach ($sponsorships as $sponsorship) {
            $coveredRows = $coveredBySponsorship->get($sponsorship->id, collect());

            $coveredMonths = $coveredRows->map(fn ($row) => [
                'billing_year' => (int) $row->billing_year,
                'billing_month' => (int) $row->billing_month,
                'period' => sprintf('%04d-%02d', (int) $row->billing_year, (int) $row->billing_month),
                'total_amount' => bcadd((string) $row->total_amount, '0.00', 2),
                'orphan_share' => bcadd((string) $row->orphan_share, '0.00', 2),
                'association_share' => bcadd((string) $row->association_share, '0.00', 2),
                'is_retroactive' => (bool) $row->is_retroactive,
            ])->values()->all();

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
