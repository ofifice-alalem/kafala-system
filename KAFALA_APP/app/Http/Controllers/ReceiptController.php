<?php

namespace App\Http\Controllers;

use App\Http\Requests\Receipts\ReverseReceiptRequest;
use App\Http\Requests\Receipts\StoreDepositRequest;
use App\Models\PaymentMethod;
use App\Models\Receipt;
use App\Models\Sponsor;
use App\Models\SponsorAccountTransaction;
use App\Services\ReversalService;
use App\Services\SponsorAccountBalance;
use App\Services\SponsorDepositService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ReceiptController extends Controller
{
    public function index(Request $request): JsonResponse|Response
    {
        Gate::authorize('viewAny', Receipt::class);

        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));
        $sponsorId = $request->query('sponsor_id');

        $paginator = Receipt::query()
            ->with([
                'sponsor:id,sponsor_code,full_name',
                'paymentMethod:id,name',
                'creator:id,name',
            ])
            ->when(in_array($status, ['posted', 'reversed'], true), fn ($q) => $q->where('status', $status))
            ->when(is_numeric($sponsorId), fn ($q) => $q->where('sponsor_id', (int) $sponsorId))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('receipt_number', 'like', "%{$search}%")
                        ->orWhereHas('sponsor', function ($sponsorQuery) use ($search): void {
                            $sponsorQuery->where('full_name', 'like', "%{$search}%")
                                ->orWhere('sponsor_code', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $paginator->through(fn (Receipt $r) => [
            'id' => $r->id,
            'receipt_number' => $r->receipt_number,
            'sponsor_id' => $r->sponsor_id,
            'sponsor' => $r->sponsor ? [
                'id' => $r->sponsor->id,
                'sponsor_code' => $r->sponsor->sponsor_code,
                'full_name' => $r->sponsor->full_name,
            ] : null,
            'payment_method_id' => $r->payment_method_id,
            'payment_method_name' => $r->paymentMethod?->name,
            'payment_date' => $r->payment_date?->format('Y-m-d'),
            'total_amount' => $r->total_amount,
            'status' => $r->status,
            'reversed_receipt_id' => $r->reversed_receipt_id,
            'created_by_name' => $r->creator?->name,
            'notes' => $r->notes,
            'created_at' => $r->created_at?->toIso8601String(),
        ]);

        $filters = [
            'search' => $search,
            'status' => $status,
            'sponsor_id' => is_numeric($sponsorId) ? (int) $sponsorId : null,
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'receipts' => $paginator,
                'filters' => $filters,
            ]);
        }

        $canCreate = $request->user()?->can('create', Receipt::class) ?? false;

        return Inertia::render('Receipts/Index', [
            'receipts' => $paginator,
            'filters' => $filters,
            'sponsors' => $canCreate
                ? Sponsor::query()->orderBy('full_name')->limit(200)->get(['id', 'sponsor_code', 'full_name', 'status'])
                : [],
            'paymentMethods' => $canCreate
                ? PaymentMethod::query()->where('is_active', true)->orderBy('name')->limit(100)->get(['id', 'name'])
                : [],
        ]);
    }

    public function store(StoreDepositRequest $request, SponsorDepositService $service): JsonResponse|RedirectResponse
    {
        $receipt = $service->deposit(
            data: $request->validated(),
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        $receipt->load([
            'sponsor:id,sponsor_code,full_name',
            'paymentMethod:id,name',
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'receipt' => [
                    'id' => $receipt->id,
                    'receipt_number' => $receipt->receipt_number,
                    'sponsor_id' => $receipt->sponsor_id,
                    'payment_method_id' => $receipt->payment_method_id,
                    'payment_date' => $receipt->payment_date?->format('Y-m-d'),
                    'total_amount' => $receipt->total_amount,
                    'orphan_share_total' => $receipt->orphan_share_total,
                    'association_share_total' => $receipt->association_share_total,
                    'status' => $receipt->status,
                    'notes' => $receipt->notes,
                ],
            ], 201);
        }

        return back()->with('success', "تم تسجيل الإيداع بنجاح برقم إيصال {$receipt->receipt_number}.");
    }

    public function show(Request $request, Receipt $receipt): JsonResponse|Response
    {
        Gate::authorize('view', $receipt);

        $receipt->load([
            'sponsor:id,sponsor_code,full_name',
            'paymentMethod:id,name',
            'creator:id,name',
            'reversedReceipt:id,receipt_number,payment_date,total_amount',
        ]);

        $payload = [
            'id' => $receipt->id,
            'receipt_number' => $receipt->receipt_number,
            'sponsor_id' => $receipt->sponsor_id,
            'sponsor' => $receipt->sponsor ? [
                'id' => $receipt->sponsor->id,
                'sponsor_code' => $receipt->sponsor->sponsor_code,
                'full_name' => $receipt->sponsor->full_name,
            ] : null,
            'payment_method_id' => $receipt->payment_method_id,
            'payment_method_name' => $receipt->paymentMethod?->name,
            'payment_date' => $receipt->payment_date?->format('Y-m-d'),
            'total_amount' => $receipt->total_amount,
            'orphan_share_total' => $receipt->orphan_share_total,
            'association_share_total' => $receipt->association_share_total,
            'status' => $receipt->status,
            'reversed_receipt_id' => $receipt->reversed_receipt_id,
            'reversed_receipt_number' => $receipt->reversedReceipt?->receipt_number,
            'reversal_reason' => $receipt->reversal_reason,
            'created_by_name' => $receipt->creator?->name,
            'notes' => $receipt->notes,
            'created_at' => $receipt->created_at?->toIso8601String(),
        ];

        if ($request->expectsJson()) {
            return response()->json(['receipt' => $payload]);
        }

        $reversalReceipt = Receipt::query()
            ->where('reversed_receipt_id', $receipt->id)
            ->first(['id', 'receipt_number', 'payment_date', 'total_amount', 'reversal_reason']);

        return Inertia::render('Receipts/Show', [
            'receipt' => $payload,
            'reversalReceipt' => $reversalReceipt ? [
                'id' => $reversalReceipt->id,
                'receipt_number' => $reversalReceipt->receipt_number,
                'payment_date' => $reversalReceipt->payment_date?->format('Y-m-d'),
                'total_amount' => $reversalReceipt->total_amount,
                'reversal_reason' => $reversalReceipt->reversal_reason,
            ] : null,
            'canPrint' => $request->user()?->can('print', $receipt) ?? false,
            'canReverse' => $request->user()?->can('reverse', $receipt) ?? false,
        ]);
    }

    public function print(Request $request, Receipt $receipt): Response
    {
        Gate::authorize('print', $receipt);

        $receipt->load([
            'sponsor:id,sponsor_code,full_name,phone',
            'paymentMethod:id,name',
            'creator:id,name',
            'reversedReceipt:id,receipt_number,payment_date,total_amount',
        ]);

        return Inertia::render('Receipts/Print', [
            'receipt' => [
                'id' => $receipt->id,
                'receipt_number' => $receipt->receipt_number,
                'sponsor_id' => $receipt->sponsor_id,
                'sponsor' => $receipt->sponsor ? [
                    'id' => $receipt->sponsor->id,
                    'sponsor_code' => $receipt->sponsor->sponsor_code,
                    'full_name' => $receipt->sponsor->full_name,
                    'phone' => $receipt->sponsor->phone,
                ] : null,
                'payment_method_name' => $receipt->paymentMethod?->name,
                'payment_date' => $receipt->payment_date?->format('Y-m-d'),
                'total_amount' => $receipt->total_amount,
                'status' => $receipt->status,
                'reversed_receipt_id' => $receipt->reversed_receipt_id,
                'reversed_receipt_number' => $receipt->reversedReceipt?->receipt_number,
                'reversal_reason' => $receipt->reversal_reason,
                'created_by_name' => $receipt->creator?->name,
                'notes' => $receipt->notes,
                'created_at' => $receipt->created_at?->toIso8601String(),
            ],
        ]);
    }

    public function reverse(
        ReverseReceiptRequest $request,
        Receipt $receipt,
        ReversalService $reversalService,
    ): JsonResponse|RedirectResponse {
        $reversal = $reversalService->reverseDeposit(
            receipt: $receipt,
            reason: (string) $request->validated()['reversal_reason'],
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'reversal' => [
                    'id' => $reversal->id,
                    'receipt_number' => $reversal->receipt_number,
                    'reversed_receipt_id' => $reversal->reversed_receipt_id,
                    'sponsor_id' => $reversal->sponsor_id,
                    'payment_method_id' => $reversal->payment_method_id,
                    'total_amount' => $reversal->total_amount,
                    'status' => $reversal->status,
                    'reversal_reason' => $reversal->reversal_reason,
                ],
            ], 201);
        }

        return back()->with('success', "تم عكس الإيصال بنجاح برقم {$reversal->receipt_number}.");
    }

    public function sponsorAccount(
        Request $request,
        Sponsor $sponsor,
        SponsorAccountBalance $balanceService,
    ): JsonResponse {
        Gate::authorize('viewAny', SponsorAccountTransaction::class);

        $balance = $balanceService->forSponsor($sponsor);

        $transactions = SponsorAccountTransaction::query()
            ->where('sponsor_id', $sponsor->id)
            ->with('creator:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $transactions->through(fn (SponsorAccountTransaction $tx) => [
            'id' => $tx->id,
            'transaction_type' => $tx->transaction_type,
            'direction' => $tx->direction,
            'amount' => $tx->amount,
            'reference_type' => $tx->reference_type,
            'reference_id' => $tx->reference_id,
            'reason' => $tx->reason,
            'created_by_name' => $tx->creator?->name,
            'created_at' => $tx->created_at?->toIso8601String(),
        ]);

        return response()->json([
            'sponsor' => [
                'id' => $sponsor->id,
                'sponsor_code' => $sponsor->sponsor_code,
                'full_name' => $sponsor->full_name,
                'status' => $sponsor->status,
            ],
            'balance' => $balance,
            'transactions' => $transactions,
        ]);
    }
}
