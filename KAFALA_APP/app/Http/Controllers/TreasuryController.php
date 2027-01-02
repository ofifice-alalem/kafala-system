<?php

namespace App\Http\Controllers;

use App\Models\TreasuryTransaction;
use App\Services\TreasuryBalanceService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TreasuryController extends Controller
{
    public function __construct(
        private readonly TreasuryBalanceService $treasuryBalanceService,
    ) {}

    public function index(): Response
    {
        $summary = $this->treasuryBalanceService->summary(includeUnbalancedDetails: true);

        return Inertia::render('Treasury/Index', [
            'buckets' => array_values($summary['buckets']),
            'totalCash' => $summary['total_cash'],
            'associationGeneralBalance' => $summary['association_general_balance'],
            'unbalancedTransferGroups' => $summary['unbalanced_transfer_groups'],
        ]);
    }

    public function transactions(Request $request): Response
    {
        $validated = $request->validate([
            'fund_bucket' => ['nullable', 'string', Rule::in(TreasuryBalanceService::BUCKETS)],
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
            'transactions' => $query->paginate(30)->withQueryString(),
            'filters' => $validated,
        ]);
    }
}
