<?php

namespace App\Http\Controllers;

use App\Http\Requests\Disbursements\ReverseDisbursementRequest;
use App\Http\Requests\Disbursements\StoreDisbursementRequest;
use App\Models\Disbursement;
use App\Models\Orphan;
use App\Services\DisbursementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DisbursementController extends Controller
{
    public function orphanEntitlements(
        Request $request,
        Orphan $orphan,
        DisbursementService $disbursementService,
    ): JsonResponse {
        Gate::authorize('viewAny', Disbursement::class);

        return response()->json([
            'orphan' => [
                'id' => $orphan->id,
                'orphan_code' => $orphan->orphan_code,
                'full_name' => $orphan->full_name,
            ],
            'entitlements' => $disbursementService->entitlements($orphan),
        ]);
    }

    public function index(Request $request): JsonResponse|Response
    {
        Gate::authorize('viewAny', Disbursement::class);

        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));
        $orphanId = $request->query('orphan_id');

        $paginator = Disbursement::query()
            ->with([
                'orphan:id,orphan_code,full_name',
                'guardian:id,full_name,relationship,is_current',
                'paymentMethod:id,name',
                'creator:id,name',
                'reversedDisbursement:id,disbursement_number',
                'reversal:id,disbursement_number,reversed_disbursement_id',
            ])
            ->when(in_array($status, ['posted', 'reversed'], true), fn ($q) => $q->where('status', $status))
            ->when(is_numeric($orphanId), fn ($q) => $q->where('orphan_id', (int) $orphanId))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('disbursement_number', 'like', "%{$search}%")
                        ->orWhereHas('orphan', function ($orphanQuery) use ($search): void {
                            $orphanQuery->where('full_name', 'like', "%{$search}%")
                                ->orWhere('orphan_code', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('disbursement_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $paginator->through(fn (Disbursement $d) => $this->formatSummary($d));

        $payload = [
            'disbursements' => $paginator,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'orphan_id' => is_numeric($orphanId) ? (int) $orphanId : null,
            ],
        ];

        if ($request->expectsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('Disbursements/Index', $payload);
    }

    public function store(
        StoreDisbursementRequest $request,
        DisbursementService $disbursementService,
    ): JsonResponse|RedirectResponse {
        $disbursement = $disbursementService->disburse(
            data: $request->validated(),
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        $disbursement->load([
            'orphan:id,orphan_code,full_name',
            'guardian:id,full_name,relationship,is_current',
            'paymentMethod:id,name',
            'creator:id,name',
            'items',
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'disbursement' => $this->formatDetail($disbursement),
            ], 201);
        }

        return back()->with('success', "تم تسجيل الصرف بنجاح برقم {$disbursement->disbursement_number}.");
    }

    public function print(Request $request, Disbursement $disbursement): Response
    {
        Gate::authorize('print', $disbursement);

        $disbursement->load([
            'orphan:id,orphan_code,full_name',
            'guardian:id,full_name,relationship,phone,is_current',
            'paymentMethod:id,name',
            'creator:id,name',
            'reversedDisbursement:id,disbursement_number,disbursement_date,total_amount',
            'reversal:id,disbursement_number,disbursement_date,total_amount,reversal_reason,reversed_disbursement_id',
            'items' => fn ($query) => $query
                ->orderBy('billing_year')
                ->orderBy('billing_month')
                ->orderBy('id'),
        ]);

        return Inertia::render('Disbursements/Print', [
            'disbursement' => [
                'id' => $disbursement->id,
                'disbursement_number' => $disbursement->disbursement_number,
                'orphan_id' => $disbursement->orphan_id,
                'orphan' => $disbursement->orphan ? [
                    'id' => $disbursement->orphan->id,
                    'orphan_code' => $disbursement->orphan->orphan_code,
                    'full_name' => $disbursement->orphan->full_name,
                ] : null,
                'guardian' => $disbursement->guardian ? [
                    'full_name' => $disbursement->guardian->full_name,
                    'relationship' => $disbursement->guardian->relationship,
                    'phone' => $disbursement->guardian->phone,
                    'is_current' => $disbursement->guardian->is_current,
                ] : null,
                'payment_method_name' => $disbursement->paymentMethod?->name,
                'disbursement_date' => $disbursement->disbursement_date?->format('Y-m-d'),
                'total_amount' => $disbursement->total_amount,
                'status' => $disbursement->status,
                'reversed_disbursement_id' => $disbursement->reversed_disbursement_id,
                'reversed_disbursement_number' => $disbursement->reversedDisbursement?->disbursement_number,
                'reversal_disbursement_id' => $disbursement->reversal?->id,
                'reversal_disbursement_number' => $disbursement->reversal?->disbursement_number,
                'reversal_reason' => $disbursement->reversal_reason ?? $disbursement->reversal?->reversal_reason,
                'exception_note' => $disbursement->exception_note,
                'created_by_name' => $disbursement->creator?->name,
                'notes' => $disbursement->notes,
                'created_at' => $disbursement->created_at?->toIso8601String(),
                'items' => $disbursement->items->map(fn ($item) => [
                    'id' => $item->id,
                    'billing_year' => $item->billing_year,
                    'billing_month' => $item->billing_month,
                    'amount' => $item->amount,
                    'is_active' => $item->is_active,
                ])->values()->all(),
            ],
        ]);
    }

    public function show(Request $request, Disbursement $disbursement): JsonResponse|Response
    {
        Gate::authorize('view', $disbursement);

        $disbursement->load([
            'orphan:id,orphan_code,full_name',
            'guardian:id,full_name,relationship,phone,is_current',
            'paymentMethod:id,name',
            'creator:id,name',
            'reversedDisbursement:id,disbursement_number,disbursement_date,total_amount',
            'reversal:id,disbursement_number,disbursement_date,total_amount,reversal_reason,reversed_disbursement_id',
            'items' => fn ($query) => $query
                ->orderBy('billing_year')
                ->orderBy('billing_month')
                ->orderBy('id'),
        ]);

        $detail = $this->formatDetail($disbursement);

        if ($request->expectsJson()) {
            return response()->json([
                'disbursement' => $detail,
            ]);
        }

        return Inertia::render('Disbursements/Show', [
            'disbursement' => $detail,
            'reversalDisbursement' => $disbursement->reversal ? [
                'id' => $disbursement->reversal->id,
                'disbursement_number' => $disbursement->reversal->disbursement_number,
                'disbursement_date' => $disbursement->reversal->disbursement_date?->format('Y-m-d'),
                'total_amount' => $disbursement->reversal->total_amount,
                'reversal_reason' => $disbursement->reversal->reversal_reason,
            ] : null,
            'canPrint' => $request->user()?->can('print', $disbursement) ?? false,
            'canReverse' => $request->user()?->can('reverse', $disbursement) ?? false,
        ]);
    }

    public function reverse(
        ReverseDisbursementRequest $request,
        Disbursement $disbursement,
        DisbursementService $disbursementService,
    ): JsonResponse|RedirectResponse {
        $reversal = $disbursementService->reverse(
            disbursement: $disbursement,
            reason: (string) $request->validated()['reversal_reason'],
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'reversal' => [
                    'id' => $reversal->id,
                    'disbursement_number' => $reversal->disbursement_number,
                    'reversed_disbursement_id' => $reversal->reversed_disbursement_id,
                    'orphan_id' => $reversal->orphan_id,
                    'guardian_id' => $reversal->guardian_id,
                    'payment_method_id' => $reversal->payment_method_id,
                    'total_amount' => $reversal->total_amount,
                    'status' => $reversal->status,
                    'reversal_reason' => $reversal->reversal_reason,
                ],
            ], 201);
        }

        return back()->with('success', "تم عكس الصرف بنجاح برقم {$reversal->disbursement_number}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSummary(Disbursement $d): array
    {
        return [
            'id' => $d->id,
            'disbursement_number' => $d->disbursement_number,
            'orphan_id' => $d->orphan_id,
            'orphan' => $d->orphan ? [
                'id' => $d->orphan->id,
                'orphan_code' => $d->orphan->orphan_code,
                'full_name' => $d->orphan->full_name,
            ] : null,
            'guardian_id' => $d->guardian_id,
            'guardian' => $d->guardian ? [
                'id' => $d->guardian->id,
                'full_name' => $d->guardian->full_name,
                'relationship' => $d->guardian->relationship,
                'is_current' => $d->guardian->is_current,
            ] : null,
            'payment_method_id' => $d->payment_method_id,
            'payment_method_name' => $d->paymentMethod?->name,
            'disbursement_date' => $d->disbursement_date?->format('Y-m-d'),
            'total_amount' => $d->total_amount,
            'status' => $d->status,
            'reversed_disbursement_id' => $d->reversed_disbursement_id,
            'reversed_disbursement_number' => $d->relationLoaded('reversedDisbursement')
                ? $d->reversedDisbursement?->disbursement_number
                : null,
            'reversal_disbursement_id' => $d->relationLoaded('reversal')
                ? $d->reversal?->id
                : null,
            'reversal_disbursement_number' => $d->relationLoaded('reversal')
                ? $d->reversal?->disbursement_number
                : null,
            'created_by_name' => $d->creator?->name,
            'created_at' => $d->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDetail(Disbursement $d): array
    {
        return array_merge($this->formatSummary($d), [
            'reversal_reason' => $d->reversal_reason,
            'exception_note' => $d->exception_note,
            'notes' => $d->notes,
            'items' => $d->items->map(fn ($item) => [
                'id' => $item->id,
                'receipt_item_id' => $item->receipt_item_id,
                'billing_year' => $item->billing_year,
                'billing_month' => $item->billing_month,
                'amount' => $item->amount,
                'is_active' => $item->is_active,
            ])->values()->all(),
        ]);
    }
}
