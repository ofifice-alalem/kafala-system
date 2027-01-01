<?php

namespace App\Http\Controllers;

use App\Http\Requests\Allocations\ReverseAllocationRequest;
use App\Http\Requests\Allocations\StoreAllocationRequest;
use App\Models\Sponsorship;
use App\Models\SponsorshipAllocation;
use App\Services\BillingMonthEligibilityService;
use App\Services\ReversalService;
use App\Services\SponsorshipAllocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AllocationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SponsorshipAllocation::class);

        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));
        $sponsorId = $request->query('sponsor_id');

        $paginator = SponsorshipAllocation::query()
            ->with([
                'sponsor:id,sponsor_code,full_name',
                'creator:id,name',
            ])
            ->when(in_array($status, ['posted', 'reversed'], true), fn ($q) => $q->where('status', $status))
            ->when(is_numeric($sponsorId), fn ($q) => $q->where('sponsor_id', (int) $sponsorId))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('allocation_number', 'like', "%{$search}%")
                        ->orWhereHas('sponsor', function ($sponsorQuery) use ($search): void {
                            $sponsorQuery->where('full_name', 'like', "%{$search}%")
                                ->orWhere('sponsor_code', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $paginator->through(fn (SponsorshipAllocation $a) => [
            'id' => $a->id,
            'allocation_number' => $a->allocation_number,
            'sponsor_id' => $a->sponsor_id,
            'sponsor' => $a->sponsor ? [
                'id' => $a->sponsor->id,
                'sponsor_code' => $a->sponsor->sponsor_code,
                'full_name' => $a->sponsor->full_name,
            ] : null,
            'total_amount' => $a->total_amount,
            'orphan_share_total' => $a->orphan_share_total,
            'association_share_total' => $a->association_share_total,
            'status' => $a->status,
            'reversed_allocation_id' => $a->reversed_allocation_id,
            'created_by_name' => $a->creator?->name,
            'posted_at' => $a->posted_at?->toIso8601String(),
            'notes' => $a->notes,
        ]);

        return response()->json([
            'allocations' => $paginator,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'sponsor_id' => is_numeric($sponsorId) ? (int) $sponsorId : null,
            ],
        ]);
    }

    public function store(StoreAllocationRequest $request, SponsorshipAllocationService $service): JsonResponse|RedirectResponse
    {
        $allocation = $service->allocate(
            data: $request->validated(),
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        $allocation->load([
            'sponsor:id,sponsor_code,full_name',
            'items.orphan:id,orphan_code,full_name',
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'allocation' => [
                    'id' => $allocation->id,
                    'allocation_number' => $allocation->allocation_number,
                    'sponsor_id' => $allocation->sponsor_id,
                    'total_amount' => $allocation->total_amount,
                    'orphan_share_total' => $allocation->orphan_share_total,
                    'association_share_total' => $allocation->association_share_total,
                    'status' => $allocation->status,
                    'items' => $allocation->items->map(fn ($item) => [
                        'id' => $item->id,
                        'sponsorship_id' => $item->sponsorship_id,
                        'orphan_id' => $item->orphan_id,
                        'sponsorship_rate_id' => $item->sponsorship_rate_id,
                        'billing_year' => $item->billing_year,
                        'billing_month' => $item->billing_month,
                        'is_retroactive' => $item->is_retroactive,
                        'total_amount' => $item->total_amount,
                        'orphan_share' => $item->orphan_share,
                        'association_share' => $item->association_share,
                        'is_active' => $item->is_active,
                    ])->values()->all(),
                ],
            ], 201);
        }

        return back()->with('success', "تم تسجيل التخصيص بنجاح برقم {$allocation->allocation_number}.");
    }

    public function show(Request $request, SponsorshipAllocation $allocation): JsonResponse
    {
        Gate::authorize('view', $allocation);

        $allocation->load([
            'sponsor:id,sponsor_code,full_name',
            'creator:id,name',
            'items.orphan:id,orphan_code,full_name',
            'items.rate:id,age_bracket_id,total_amount,orphan_share,association_share',
        ]);

        return response()->json([
            'allocation' => [
                'id' => $allocation->id,
                'allocation_number' => $allocation->allocation_number,
                'sponsor_id' => $allocation->sponsor_id,
                'sponsor' => $allocation->sponsor ? [
                    'id' => $allocation->sponsor->id,
                    'sponsor_code' => $allocation->sponsor->sponsor_code,
                    'full_name' => $allocation->sponsor->full_name,
                ] : null,
                'total_amount' => $allocation->total_amount,
                'orphan_share_total' => $allocation->orphan_share_total,
                'association_share_total' => $allocation->association_share_total,
                'status' => $allocation->status,
                'reversed_allocation_id' => $allocation->reversed_allocation_id,
                'reversal_reason' => $allocation->reversal_reason,
                'created_by_name' => $allocation->creator?->name,
                'posted_at' => $allocation->posted_at?->toIso8601String(),
                'reversed_at' => $allocation->reversed_at?->toIso8601String(),
                'notes' => $allocation->notes,
                'items' => $allocation->items->map(fn ($item) => [
                    'id' => $item->id,
                    'sponsorship_id' => $item->sponsorship_id,
                    'orphan_id' => $item->orphan_id,
                    'orphan_code' => $item->orphan?->orphan_code,
                    'orphan_name' => $item->orphan?->full_name,
                    'sponsorship_rate_id' => $item->sponsorship_rate_id,
                    'billing_year' => $item->billing_year,
                    'billing_month' => $item->billing_month,
                    'is_retroactive' => $item->is_retroactive,
                    'total_amount' => $item->total_amount,
                    'orphan_share' => $item->orphan_share,
                    'association_share' => $item->association_share,
                    'is_active' => $item->is_active,
                ])->values()->all(),
            ],
        ]);
    }

    public function reverse(
        ReverseAllocationRequest $request,
        SponsorshipAllocation $allocation,
        ReversalService $reversalService,
    ): JsonResponse|RedirectResponse {
        $reversal = $reversalService->reverseAllocation(
            allocation: $allocation,
            reason: (string) $request->validated()['reversal_reason'],
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'reversal' => [
                    'id' => $reversal->id,
                    'allocation_number' => $reversal->allocation_number,
                    'reversed_allocation_id' => $reversal->reversed_allocation_id,
                    'sponsor_id' => $reversal->sponsor_id,
                    'total_amount' => $reversal->total_amount,
                    'orphan_share_total' => $reversal->orphan_share_total,
                    'association_share_total' => $reversal->association_share_total,
                    'status' => $reversal->status,
                    'reversal_reason' => $reversal->reversal_reason,
                ],
            ], 201);
        }

        return back()->with('success', "تم عكس التخصيص بنجاح برقم {$reversal->allocation_number}.");
    }

    public function eligibleMonths(
        Request $request,
        Sponsorship $sponsorship,
        BillingMonthEligibilityService $eligibilityService,
    ): JsonResponse {
        Gate::authorize('viewAny', SponsorshipAllocation::class);

        $result = $eligibilityService->eligibleUncoveredMonths($sponsorship);

        return response()->json([
            'sponsorship_id' => $sponsorship->id,
            'sponsor_id' => $sponsorship->sponsor_id,
            'orphan_id' => $sponsorship->orphan_id,
            'last_covered_month' => $result['last_covered_month'],
            'current_business_month' => $result['current_business_month'],
            'uncovered_months' => $result['uncovered_months'],
        ]);
    }
}
