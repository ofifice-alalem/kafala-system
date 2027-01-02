<?php

namespace App\Http\Controllers;

use App\Models\TreasuryTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TreasuryController extends Controller
{
    private const BUCKETS = [
        'sponsor_unallocated',
        'orphan_restricted',
        'association_general',
    ];

    public function index(): Response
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

        // Bounded SQL aggregation: at most 3 buckets x 2 directions x 2 transfer flags = 12 rows.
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

            $amount = $this->normalizeDecimal($row->total_amount);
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

        // Bounded SQL anomaly check for internal transfer groups.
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
                'in' => $this->normalizeDecimal($group->total_in),
                'out' => $this->normalizeDecimal($group->total_out),
                'count' => (int) $group->leg_count,
            ])
            ->values()
            ->all();

        return Inertia::render('Treasury/Index', [
            'buckets' => array_values($buckets),
            'totalCash' => [
                'in' => $totalCashIn,
                'out' => $totalCashOut,
                'balance' => bcsub($totalCashIn, $totalCashOut, 2),
            ],
            'associationGeneralBalance' => $buckets['association_general']['balance'],
            'unbalancedTransferGroups' => $unbalancedGroups,
        ]);
    }

    public function transactions(Request $request): Response
    {
        $validated = $request->validate([
            'fund_bucket' => ['nullable', 'string', Rule::in(self::BUCKETS)],
            'transaction_type' => ['nullable', 'string', 'max:60'],
            'direction' => ['nullable', 'string', Rule::in(['in', 'out'])],
            'is_internal_transfer' => ['nullable', 'boolean'],
            'billing_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'billing_month' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        $query = TreasuryTransaction::query()
            ->with([
                'paymentMethod:id,name',
                'creator:id,name',
            ])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id');

        if (isset($validated['fund_bucket'])) {
            $query->where('fund_bucket', $validated['fund_bucket']);
        }

        if (isset($validated['transaction_type'])) {
            $query->where('transaction_type', $validated['transaction_type']);
        }

        if (isset($validated['direction'])) {
            $query->where('direction', $validated['direction']);
        }

        if (array_key_exists('is_internal_transfer', $validated) && $validated['is_internal_transfer'] !== null) {
            $query->where('is_internal_transfer', (bool) $validated['is_internal_transfer']);
        }

        if (isset($validated['billing_year'])) {
            $query->where('billing_year', (int) $validated['billing_year']);
        }

        if (isset($validated['billing_month'])) {
            $query->where('billing_month', (int) $validated['billing_month']);
        }

        return Inertia::render('Treasury/Transactions', [
            'transactions' => $query->paginate(25)->withQueryString(),
            'filters' => $validated,
        ]);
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
