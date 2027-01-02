<?php

namespace App\Services;

use App\Support\DecimalHelper;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for 3-bucket treasury SQL aggregation and internal transfer integrity checks.
 *
 * Bounded SQL aggregation: at most 3 buckets x 2 directions x 2 transfer flags = 12 rows.
 */
class TreasuryBalanceService
{
    public const BUCKETS = [
        'sponsor_unallocated',
        'orphan_restricted',
        'association_general',
    ];

    /**
     * @return array{
     *   buckets: array<string, array{bucket: string, in: string, out: string, balance: string, cash_in: string, cash_out: string}>,
     *   total_cash: array{in: string, out: string, balance: string},
     *   association_general_balance: string,
     *   unbalanced_transfer_groups: array<int, array{transfer_group_id: string, in: string, out: string, count: int}>
     * }
     */
    public function summary(bool $includeUnbalancedDetails = true): array
    {
        $buckets = [];
        foreach (self::BUCKETS as $bucket) {
            $buckets[$bucket] = [
                'bucket' => $bucket,
                'in' => '0.00',
                'out' => '0.00',
                'balance' => '0.00',
                'cash_in' => '0.00',
                'cash_out' => '0.00',
            ];
        }

        $rows = DB::table('treasury_transactions')
            ->selectRaw('fund_bucket, direction, is_internal_transfer, COALESCE(SUM(amount), 0) AS total_amount')
            ->groupBy('fund_bucket', 'direction', 'is_internal_transfer')
            ->get();

        $totalCashIn = '0.00';
        $totalCashOut = '0.00';

        foreach ($rows as $row) {
            $bucket = (string) $row->fund_bucket;
            if (! isset($buckets[$bucket])) {
                continue;
            }

            $amount = DecimalHelper::normalize($row->total_amount);
            $isInternal = (bool) $row->is_internal_transfer;

            if ($row->direction === 'in') {
                $buckets[$bucket]['in'] = bcadd($buckets[$bucket]['in'], $amount, 2);
                if (! $isInternal) {
                    $buckets[$bucket]['cash_in'] = bcadd($buckets[$bucket]['cash_in'], $amount, 2);
                    $totalCashIn = bcadd($totalCashIn, $amount, 2);
                }
            } else {
                $buckets[$bucket]['out'] = bcadd($buckets[$bucket]['out'], $amount, 2);
                if (! $isInternal) {
                    $buckets[$bucket]['cash_out'] = bcadd($buckets[$bucket]['cash_out'], $amount, 2);
                    $totalCashOut = bcadd($totalCashOut, $amount, 2);
                }
            }
        }

        foreach (self::BUCKETS as $bucket) {
            $buckets[$bucket]['balance'] = bcsub($buckets[$bucket]['in'], $buckets[$bucket]['out'], 2);
        }

        $unbalancedGroups = [];
        if ($includeUnbalancedDetails) {
            $unbalancedGroups = DB::table('treasury_transactions')
                ->where('is_internal_transfer', 1)
                ->whereNotNull('transfer_group_id')
                ->selectRaw("
                    transfer_group_id,
                    COUNT(*) AS leg_count,
                    COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE 0 END), 0) AS total_in,
                    COALESCE(SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END), 0) AS total_out
                ")
                ->groupBy('transfer_group_id')
                ->havingRaw("COUNT(*) < 2 OR SUM(CASE WHEN direction = 'in' THEN amount ELSE 0 END) <> SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END)")
                ->limit(100)
                ->get()
                ->map(fn ($group) => [
                    'transfer_group_id' => (string) $group->transfer_group_id,
                    'in' => DecimalHelper::normalize($group->total_in),
                    'out' => DecimalHelper::normalize($group->total_out),
                    'count' => (int) $group->leg_count,
                ])
                ->values()
                ->all();
        }

        return [
            'buckets' => $buckets,
            'total_cash' => [
                'in' => $totalCashIn,
                'out' => $totalCashOut,
                'balance' => bcsub($totalCashIn, $totalCashOut, 2),
            ],
            'association_general_balance' => $buckets['association_general']['balance'],
            'unbalanced_transfer_groups' => $unbalancedGroups,
        ];
    }
}
