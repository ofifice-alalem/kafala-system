<?php

namespace App\Services;

use App\Support\BusinessTimezone;
use Illuminate\Support\Facades\DB;

/**
 * Authoritative read-only SQL aggregation service for the Executive Dashboard (Phase 07 S1).
 *
 * Strictly obeys FRAMEWORK/CORE/DATA_AND_SECURITY.md bounded reads (SQL SUM/COUNT/GROUP BY only).
 */
class DashboardSummaryService
{
    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $now = BusinessTimezone::now();
        $currentYear = (int) $now->year;
        $currentMonth = (int) $now->month;

        // 1. Treasury 3-bucket balances & physical cash (excluding internal transfers).
        $bucketTotals = [
            'sponsor_unallocated' => ['in' => '0.00', 'out' => '0.00', 'balance' => '0.00'],
            'orphan_restricted' => ['in' => '0.00', 'out' => '0.00', 'balance' => '0.00'],
            'association_general' => ['in' => '0.00', 'out' => '0.00', 'balance' => '0.00'],
        ];
        $cashIn = '0.00';
        $cashOut = '0.00';

        $treasuryRows = DB::table('treasury_transactions')
            ->selectRaw('fund_bucket, direction, is_internal_transfer, COALESCE(SUM(amount), 0) AS total_amount')
            ->groupBy('fund_bucket', 'direction', 'is_internal_transfer')
            ->get();

        foreach ($treasuryRows as $row) {
            $bucket = (string) $row->fund_bucket;
            if (! isset($bucketTotals[$bucket])) {
                continue;
            }
            $amount = $this->normalizeDecimal($row->total_amount);
            if ($row->direction === 'in') {
                $bucketTotals[$bucket]['in'] = bcadd($bucketTotals[$bucket]['in'], $amount, 2);
                if (! (bool) $row->is_internal_transfer) {
                    $cashIn = bcadd($cashIn, $amount, 2);
                }
            } else {
                $bucketTotals[$bucket]['out'] = bcadd($bucketTotals[$bucket]['out'], $amount, 2);
                if (! (bool) $row->is_internal_transfer) {
                    $cashOut = bcadd($cashOut, $amount, 2);
                }
            }
        }

        foreach ($bucketTotals as $bucket => $vals) {
            $bucketTotals[$bucket]['balance'] = bcsub($vals['in'], $vals['out'], 2);
        }

        $unbalancedTransfersCount = DB::table('treasury_transactions')
            ->where('is_internal_transfer', 1)
            ->whereNotNull('transfer_group_id')
            ->selectRaw('transfer_group_id')
            ->groupBy('transfer_group_id')
            ->havingRaw("COUNT(*) < 2 OR SUM(CASE WHEN direction = 'in' THEN amount ELSE 0 END) <> SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END)")
            ->limit(100)
            ->get()
            ->count();

        // 2. Sponsor unallocated breakdown (ledger, pending_reserved, available_to_spend).
        $sponsorLedger = DB::table('sponsor_account_transactions')
            ->selectRaw("
                COALESCE(SUM(CASE WHEN direction = 'credit' THEN amount ELSE 0 END), 0) AS total_credit,
                COALESCE(SUM(CASE WHEN direction = 'debit' THEN amount ELSE 0 END), 0) AS total_debit
            ")
            ->first();

        $sponsorLedgerBalance = bcsub(
            $this->normalizeDecimal($sponsorLedger?->total_credit ?? '0.00'),
            $this->normalizeDecimal($sponsorLedger?->total_debit ?? '0.00'),
            2,
        );

        $sponsorPendingReserved = $this->normalizeDecimal(
            DB::table('sponsor_balance_dispositions')
                ->where('status', 'pending')
                ->selectRaw('COALESCE(SUM(amount), 0) AS total_pending')
                ->value('total_pending') ?? '0.00',
        );

        $sponsorAvailableToSpend = bcsub($sponsorLedgerBalance, $sponsorPendingReserved, 2);

        // 3. Allocated orphan entitlements vs disbursed vs restricted balance.
        $allocatedTotal = $this->normalizeDecimal(
            DB::table('receipt_items')
                ->where('is_active', 1)
                ->selectRaw('COALESCE(SUM(orphan_share), 0) AS total_allocated')
                ->value('total_allocated') ?? '0.00',
        );

        $disbursedTotal = $this->normalizeDecimal(
            DB::table('disbursement_items')
                ->join('disbursements', 'disbursements.id', '=', 'disbursement_items.disbursement_id')
                ->where('disbursements.status', 'posted')
                ->whereNull('disbursements.reversed_disbursement_id')
                ->where('disbursement_items.is_active', 1)
                ->selectRaw('COALESCE(SUM(disbursement_items.amount), 0) AS total_disbursed')
                ->value('total_disbursed') ?? '0.00',
        );

        $restrictedOrphanBalance = bcsub($allocatedTotal, $disbursedTotal, 2);

        // 4. Orphan sponsorship status counts.
        $orphanStatusRows = DB::table('orphans')
            ->where('benefit_status', '!=', 'terminated')
            ->selectRaw('sponsorship_status, COUNT(*) AS cnt')
            ->groupBy('sponsorship_status')
            ->pluck('cnt', 'sponsorship_status');

        $sponsoredCount = (int) ($orphanStatusRows['sponsored'] ?? 0);
        $unsponsoredCount = (int) ($orphanStatusRows['unsponsored'] ?? 0);
        $endedSponsorshipOrphansCount = (int) ($orphanStatusRows['ended'] ?? 0);

        // 5. Count of orphans with positive undistributed restricted balance.
        $allocSub = DB::table('receipt_items')
            ->where('is_active', 1)
            ->selectRaw('orphan_id, COALESCE(SUM(orphan_share), 0) AS alloc_sum')
            ->groupBy('orphan_id');

        $disbSub = DB::table('disbursement_items')
            ->join('disbursements', 'disbursements.id', '=', 'disbursement_items.disbursement_id')
            ->where('disbursements.status', 'posted')
            ->whereNull('disbursements.reversed_disbursement_id')
            ->where('disbursement_items.is_active', 1)
            ->selectRaw('disbursements.orphan_id, COALESCE(SUM(disbursement_items.amount), 0) AS disb_sum')
            ->groupBy('disbursements.orphan_id');

        $orphansWithPendingBalanceCount = (int) DB::table('orphans')
            ->leftJoinSub($allocSub, 'a', 'a.orphan_id', '=', 'orphans.id')
            ->leftJoinSub($disbSub, 'd', 'd.orphan_id', '=', 'orphans.id')
            ->whereRaw('(COALESCE(a.alloc_sum, 0) - COALESCE(d.disb_sum, 0)) > 0')
            ->count();

        // 6. Active sponsorships uncovered (or shortfalled after a rate rise per AMENDMENT-2027-02)
        // for the current calendar month (operational follow-up, never debt).
        $monthStart = sprintf('%04d-%02d-01', $currentYear, $currentMonth);

        $paidMonthSub = DB::table('receipt_items')
            ->where('billing_year', $currentYear)
            ->where('billing_month', $currentMonth)
            ->where('is_active', 1)
            ->selectRaw('orphan_id, COALESCE(SUM(total_amount), 0) AS paid_total')
            ->groupBy('orphan_id');

        $uncoveredCurrentMonthCount = (int) DB::table('sponsorships')
            ->join('orphans', 'orphans.id', '=', 'sponsorships.orphan_id')
            ->leftJoinSub($paidMonthSub, 'pm', 'pm.orphan_id', '=', 'sponsorships.orphan_id')
            ->where('sponsorships.status', 'active')
            ->where('orphans.benefit_status', '!=', 'terminated')
            ->where(function ($q) use ($currentYear, $currentMonth): void {
                $q->whereNull('sponsorships.start_billing_year')
                    ->orWhere('sponsorships.start_billing_year', '<', $currentYear)
                    ->orWhere(function ($sub) use ($currentYear, $currentMonth): void {
                        $sub->where('sponsorships.start_billing_year', '=', $currentYear)
                            ->where('sponsorships.start_billing_month', '<=', $currentMonth);
                    });
            })
            ->whereRaw('(
                COALESCE(pm.paid_total, 0) <= 0
                OR COALESCE(pm.paid_total, 0) < COALESCE((
                    SELECT sr.total_amount
                    FROM sponsorship_rates sr
                    WHERE sr.age_bracket_id = COALESCE(orphans.current_age_bracket_id, sponsorships.age_bracket_id)
                      AND sr.approved_by IS NOT NULL
                      AND DATE(sr.effective_from) <= ?
                      AND (sr.effective_to IS NULL OR DATE(sr.effective_to) >= ?)
                    ORDER BY DATE(sr.effective_from) DESC, sr.id DESC
                    LIMIT 1
                ), 0)
            )', [$monthStart, $monthStart])
            ->count();

        // 7. Current month actual association expenses (excluding reversed & reversal rows).
        $currentMonthExpenses = $this->normalizeDecimal(
            DB::table('association_expenses')
                ->where('billing_year', $currentYear)
                ->where('billing_month', $currentMonth)
                ->where('status', 'posted')
                ->whereNull('reversed_expense_id')
                ->selectRaw('COALESCE(SUM(amount), 0) AS total_expenses')
                ->value('total_expenses') ?? '0.00',
        );

        return [
            'period' => [
                'year' => $currentYear,
                'month' => $currentMonth,
            ],
            'treasury' => [
                'sponsor_unallocated' => $bucketTotals['sponsor_unallocated']['balance'],
                'orphan_restricted' => $bucketTotals['orphan_restricted']['balance'],
                'association_general' => $bucketTotals['association_general']['balance'],
                'actual_cash_in' => $cashIn,
                'actual_cash_out' => $cashOut,
                'actual_cash_balance' => bcsub($cashIn, $cashOut, 2),
                'unbalanced_transfers_count' => $unbalancedTransfersCount,
            ],
            'sponsor_accounts' => [
                'ledger_balance' => $sponsorLedgerBalance,
                'pending_reserved' => $sponsorPendingReserved,
                'available_to_spend' => $sponsorAvailableToSpend,
            ],
            'orphan_entitlements' => [
                'allocated_total' => $allocatedTotal,
                'disbursed_total' => $disbursedTotal,
                'restricted_balance' => $restrictedOrphanBalance,
                'orphans_with_pending_balance_count' => $orphansWithPendingBalanceCount,
            ],
            'operational' => [
                'sponsored_orphans_count' => $sponsoredCount,
                'unsponsored_orphans_count' => $unsponsoredCount,
                'ended_sponsorship_orphans_count' => $endedSponsorshipOrphansCount,
                'uncovered_current_month_count' => $uncoveredCurrentMonthCount,
                'current_month_expenses' => $currentMonthExpenses,
            ],
        ];
    }

    private function normalizeDecimal(mixed $value): string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return '0.00';
        }

        if (str_contains($raw, 'E') || str_contains($raw, 'e')) {
            return number_format((float) $raw, 2, '.', '');
        }

        return bcadd($raw, '0.00', 2);
    }
}
