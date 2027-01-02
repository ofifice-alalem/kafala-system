<?php

namespace App\Http\Controllers;

use App\Http\Requests\Sponsorships\CompleteFirstBillingMonthRequest;
use App\Http\Requests\Sponsorships\EndSponsorshipRequest;
use App\Http\Requests\Sponsorships\StoreSponsorshipRequest;
use App\Models\AgeBracket;
use App\Models\Orphan;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\SponsorshipRate;
use App\Services\SponsorshipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SponsorshipController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Sponsorship::class);

        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));
        $type = trim((string) $request->query('sponsorship_type', ''));

        $paginator = Sponsorship::query()
            ->with([
                'orphan:id,orphan_code,full_name,gender,birth_date,benefit_status',
                'sponsor:id,sponsor_code,full_name,status',
                'ageBracket:id,name,min_age_years,max_age_years,gender_scope',
                'rate:id,age_bracket_id,total_amount,orphan_share,association_share,effective_from,effective_to',
                'overrideApprover:id,name',
            ])
            ->when(in_array($status, ['active', 'ended'], true), fn ($q) => $q->where('status', $status))
            ->when(in_array($type, ['private', 'general'], true), fn ($q) => $q->where('sponsorship_type', $type))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->whereHas('orphan', function ($orphanQuery) use ($search) {
                        $orphanQuery->where('full_name', 'like', "%{$search}%")
                            ->orWhere('orphan_code', 'like', "%{$search}%");
                    })->orWhereHas('sponsor', function ($sponsorQuery) use ($search) {
                        $sponsorQuery->where('full_name', 'like', "%{$search}%")
                            ->orWhere('sponsor_code', 'like', "%{$search}%");
                    });
                });
            })
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $sponsorships = $paginator->through(fn (Sponsorship $s) => [
            'id' => $s->id,
            'orphan_id' => $s->orphan_id,
            'orphan' => $s->orphan ? [
                'id' => $s->orphan->id,
                'orphan_code' => $s->orphan->orphan_code,
                'full_name' => $s->orphan->full_name,
            ] : null,
            'sponsor_id' => $s->sponsor_id,
            'sponsor' => $s->sponsor ? [
                'id' => $s->sponsor->id,
                'sponsor_code' => $s->sponsor->sponsor_code,
                'full_name' => $s->sponsor->full_name,
            ] : null,
            'age_bracket_id' => $s->age_bracket_id,
            'age_bracket_name' => $s->ageBracket?->name,
            'sponsorship_rate_id' => $s->sponsorship_rate_id,
            'rate_total' => $s->rate?->total_amount,
            'sponsorship_type' => $s->sponsorship_type,
            'duration_label' => $s->duration_label,
            'start_date' => $s->start_date?->format('Y-m-d'),
            'end_date' => $s->end_date?->format('Y-m-d'),
            'start_billing_year' => $s->start_billing_year,
            'start_billing_month' => $s->start_billing_month,
            'status' => $s->status,
            'end_reason' => $s->end_reason,
            'overlap_override_by' => $s->overlap_override_by,
            'override_approver_name' => $s->overrideApprover?->name,
            'notes' => $s->notes,
        ]);

        // Options for creation modal: ONLY active orphans, active sponsors, active brackets, APPROVED rates.
        $orphans = Orphan::query()
            ->where('benefit_status', '!=', 'terminated')
            ->orderBy('full_name')
            ->limit(100)
            ->get(['id', 'orphan_code', 'full_name', 'gender', 'birth_date', 'benefit_start_date'])
            ->map(fn (Orphan $o) => [
                'id' => $o->id,
                'orphan_code' => $o->orphan_code,
                'full_name' => $o->full_name,
                'gender' => $o->gender,
                'age' => $o->age,
                'benefit_start_date' => $o->benefit_start_date?->format('Y-m-d'),
            ])->values()->all();

        $sponsors = Sponsor::query()
            ->where('status', 'active')
            ->orderBy('full_name')
            ->limit(100)
            ->get(['id', 'sponsor_code', 'full_name'])
            ->map(fn (Sponsor $s) => [
                'id' => $s->id,
                'sponsor_code' => $s->sponsor_code,
                'full_name' => $s->full_name,
            ])->values()->all();

        $ageBrackets = AgeBracket::query()
            ->where('is_active', true)
            ->orderBy('min_age_years')
            ->limit(100)
            ->get(['id', 'name', 'min_age_years', 'max_age_years', 'gender_scope'])
            ->values()->all();

        $approvedRates = SponsorshipRate::query()
            ->whereNotNull('approved_by')
            ->orderByDesc('effective_from')
            ->limit(200)
            ->get(['id', 'age_bracket_id', 'total_amount', 'orphan_share', 'association_share', 'effective_from', 'effective_to'])
            ->map(fn (SponsorshipRate $r) => [
                'id' => $r->id,
                'age_bracket_id' => $r->age_bracket_id,
                'total_amount' => $r->total_amount,
                'orphan_share' => $r->orphan_share,
                'association_share' => $r->association_share,
                'effective_from' => $r->effective_from?->format('Y-m-d'),
                'effective_to' => $r->effective_to?->format('Y-m-d'),
            ])->values()->all();

        return Inertia::render('Sponsorships/Index', [
            'sponsorships' => $sponsorships,
            'options' => [
                'orphans' => $orphans,
                'sponsors' => $sponsors,
                'ageBrackets' => $ageBrackets,
                'approvedRates' => $approvedRates,
            ],
            'filters' => [
                'search' => $search,
                'status' => $status,
                'sponsorship_type' => $type,
            ],
        ]);
    }

    public function store(StoreSponsorshipRequest $request, SponsorshipService $service): RedirectResponse
    {
        $service->create(
            data: $request->validated(),
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        return back()->with('success', 'تم تسجيل عقد الكفالة بنجاح.');
    }

    public function completeFirstBillingMonth(
        CompleteFirstBillingMonthRequest $request,
        Sponsorship $sponsorship,
        SponsorshipService $service,
    ): RedirectResponse {
        $validated = $request->validated();

        $service->completeFirstBillingMonth(
            sponsorship: $sponsorship,
            year: (int) $validated['start_billing_year'],
            month: (int) $validated['start_billing_month'],
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        return back()->with('success', 'تم استكمال أول شهر فوترة بنجاح.');
    }

    public function end(EndSponsorshipRequest $request, Sponsorship $sponsorship, SponsorshipService $service): RedirectResponse
    {
        $validated = $request->validated();

        $service->end(
            sponsorship: $sponsorship,
            endDate: $validated['end_date'],
            endReason: $validated['end_reason'],
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        return back()->with('success', 'تم إنهاء الكفالة مع حفظ كامل السجل.');
    }
}
