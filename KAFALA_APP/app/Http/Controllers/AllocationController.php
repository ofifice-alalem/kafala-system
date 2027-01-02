<?php

namespace App\Http\Controllers;

use App\Http\Requests\Allocations\ReverseAllocationRequest;
use App\Http\Requests\Allocations\StoreAllocationRequest;
use App\Http\Requests\Allocations\StoreBatchAllocationRequest;
use App\Http\Requests\Allocations\StoreTopUpRequest;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\SponsorshipAllocation;
use App\Services\BillingMonthEligibilityService;
use App\Services\ReversalService;
use App\Services\SponsorAccountBalance;
use App\Services\SponsorshipAllocationService;
use App\Support\BusinessTimezone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AllocationController extends Controller
{
    public function index(Request $request): JsonResponse|Response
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
            ->paginate(30)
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

        $filters = [
            'search' => $search,
            'status' => $status,
            'sponsor_id' => is_numeric($sponsorId) ? (int) $sponsorId : null,
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'allocations' => $paginator,
                'filters' => $filters,
            ]);
        }

        return Inertia::render('Allocations/Index', [
            'allocations' => $paginator,
            'filters' => $filters,
            'canCreate' => $request->user()?->can('create', SponsorshipAllocation::class) ?? false,
        ]);
    }

    public function create(
        Request $request,
        SponsorAccountBalance $balanceService,
    ): Response {
        Gate::authorize('create', SponsorshipAllocation::class);

        $sponsors = Sponsor::query()
            ->with([
                'sponsorships' => fn ($q) => $q->where('status', 'active')
                    ->with(['orphan:id,orphan_code,full_name,benefit_status,benefit_start_date,benefit_end_date'])
                    ->orderBy('id'),
            ])
            ->orderBy('full_name')
            ->limit(200)
            ->get(['id', 'sponsor_code', 'full_name', 'status']);

        $canViewSponsorAccount = $request->user()?->hasPermission('sponsor_accounts.view') ?? false;

        $payload = $sponsors->map(fn (Sponsor $sponsor) => [
            'id' => $sponsor->id,
            'sponsor_code' => $sponsor->sponsor_code,
            'full_name' => $sponsor->full_name,
            'status' => $sponsor->status,
            'balance' => $canViewSponsorAccount ? $balanceService->forSponsor($sponsor) : null,
            'active_sponsorships' => $sponsor->sponsorships->map(fn (Sponsorship $s) => [
                'id' => $s->id,
                'orphan_id' => $s->orphan_id,
                'orphan_code' => $s->orphan?->orphan_code,
                'orphan_name' => $s->orphan?->full_name,
                'benefit_status' => $s->orphan?->benefit_status,
                'start_billing_year' => $s->start_billing_year,
                'start_billing_month' => $s->start_billing_month,
            ])->values()->all(),
        ])->values()->all();

        $selectedSponsorId = is_numeric($request->query('sponsor_id'))
            ? (int) $request->query('sponsor_id')
            : null;

        return Inertia::render('Allocations/Create', [
            'sponsors' => $payload,
            'selectedSponsorId' => $selectedSponsorId,
            'canViewSponsorAccount' => $canViewSponsorAccount,
            'canFetchEligibleMonths' => $request->user()?->can('viewAny', SponsorshipAllocation::class) ?? false,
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

    public function show(Request $request, SponsorshipAllocation $allocation): JsonResponse|Response
    {
        Gate::authorize('view', $allocation);

        $allocation->load([
            'sponsor:id,sponsor_code,full_name',
            'creator:id,name',
            'reversedAllocation:id,allocation_number,total_amount',
            'items.orphan:id,orphan_code,full_name',
            'items.rate:id,age_bracket_id,total_amount,orphan_share,association_share',
        ]);

        $payload = [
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
            'reversed_allocation_number' => $allocation->reversedAllocation?->allocation_number,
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
        ];

        if ($request->expectsJson()) {
            return response()->json(['allocation' => $payload]);
        }

        $reversalAllocation = SponsorshipAllocation::query()
            ->where('reversed_allocation_id', $allocation->id)
            ->first(['id', 'allocation_number', 'total_amount', 'reversal_reason', 'posted_at']);

        return Inertia::render('Allocations/Show', [
            'allocation' => $payload,
            'reversalAllocation' => $reversalAllocation ? [
                'id' => $reversalAllocation->id,
                'allocation_number' => $reversalAllocation->allocation_number,
                'total_amount' => $reversalAllocation->total_amount,
                'reversal_reason' => $reversalAllocation->reversal_reason,
                'posted_at' => $reversalAllocation->posted_at?->toIso8601String(),
            ] : null,
            'canReverse' => $request->user()?->can('reverse', $allocation) ?? false,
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

    public function topUp(StoreTopUpRequest $request, SponsorshipAllocationService $service): JsonResponse|RedirectResponse
    {
        $allocation = $service->topUp(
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
                        'line_kind' => $item->line_kind,
                        'base_item_id' => $item->base_item_id,
                        'sponsorship_id' => $item->sponsorship_id,
                        'orphan_id' => $item->orphan_id,
                        'billing_year' => $item->billing_year,
                        'billing_month' => $item->billing_month,
                        'total_amount' => $item->total_amount,
                        'orphan_share' => $item->orphan_share,
                        'association_share' => $item->association_share,
                        'is_active' => $item->is_active,
                    ])->values()->all(),
                ],
            ], 201);
        }

        return back()->with('success', "تم تسجيل الدفعة التكميلية بنجاح برقم {$allocation->allocation_number}.");
    }

    public function batch(StoreBatchAllocationRequest $request, SponsorshipAllocationService $service): RedirectResponse
    {
        $validated = $request->validated();
        $baseItems = array_values($validated['items'] ?? []);
        $topUps = array_values($validated['top_ups'] ?? []);
        $notes = $validated['notes'] ?? null;
        $actor = $request->user();
        $ipAddress = $request->ip();

        $createdCount = 0;

        DB::transaction(function () use (
            $validated,
            $baseItems,
            $topUps,
            $notes,
            $actor,
            $ipAddress,
            $service,
            &$createdCount,
        ): void {
            if ($baseItems !== []) {
                $service->allocate(
                    data: [
                        'sponsor_id' => $validated['sponsor_id'],
                        'items' => $baseItems,
                        'notes' => $notes,
                    ],
                    actor: $actor,
                    ipAddress: $ipAddress,
                );
                $createdCount++;
            }

            foreach ($topUps as $topUp) {
                $service->topUp(
                    data: [
                        'base_item_id' => $topUp['base_item_id'],
                        'amount' => $topUp['amount'],
                        'notes' => $notes,
                    ],
                    actor: $actor,
                    ipAddress: $ipAddress,
                );
                $createdCount++;
            }
        });

        return back()->with('success', "تم حفظ التخصيصات بنجاح ({$createdCount} عملية ذرّية).");
    }

    public function eligibleMonths(
        Request $request,
        Sponsorship $sponsorship,
        BillingMonthEligibilityService $eligibilityService,
    ): JsonResponse {
        Gate::authorize('viewAny', SponsorshipAllocation::class);

        $yearParam = $request->query('year');
        $year = is_numeric($yearParam) && (int) $yearParam >= 2000 && (int) $yearParam <= 9999
            ? (int) $yearParam
            : BusinessTimezone::now()->year;

        $result = $eligibilityService->eligibleUncoveredMonths($sponsorship, $yearParam !== null ? $year : null);
        $annualMonths = $eligibilityService->annualCoverageForYear($sponsorship, $year);

        return response()->json([
            'sponsorship_id' => $sponsorship->id,
            'sponsor_id' => $sponsorship->sponsor_id,
            'orphan_id' => $sponsorship->orphan_id,
            'year' => $year,
            'last_covered_month' => $result['last_covered_month'],
            'current_business_month' => $result['current_business_month'],
            'uncovered_months' => $result['uncovered_months'],
            'annual_months' => $annualMonths,
        ]);
    }
}
