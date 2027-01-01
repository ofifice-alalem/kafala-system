<?php

namespace App\Http\Controllers;

use App\Http\Requests\Sponsors\StoreSponsorRequest;
use App\Http\Requests\Sponsors\UpdateSponsorRequest;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SponsorController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Sponsor::class);

        $search = trim((string) $request->query('search', ''));
        $sponsorType = trim((string) $request->query('sponsor_type', ''));
        $status = trim((string) $request->query('status', ''));

        $paginator = Sponsor::query()
            ->when(in_array($sponsorType, ['individual', 'organization', 'group'], true), fn ($q) => $q->where('sponsor_type', $sponsorType))
            ->when(in_array($status, ['active', 'inactive'], true), fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('sponsor_code', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%")
                        ->orWhere('national_id', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('secondary_phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $sponsors = $paginator->through(fn (Sponsor $sponsor) => [
            'id' => $sponsor->id,
            'sponsor_code' => $sponsor->sponsor_code,
            'full_name' => $sponsor->full_name,
            'sponsor_type' => $sponsor->sponsor_type,
            'national_id' => $sponsor->national_id,
            'phone' => $sponsor->phone,
            'secondary_phone' => $sponsor->secondary_phone,
            'email' => $sponsor->email,
            'status' => $sponsor->status,
        ]);

        return Inertia::render('Sponsors/Index', [
            'sponsors' => $sponsors,
            'filters' => [
                'search' => $search,
                'sponsor_type' => $sponsorType,
                'status' => $status,
            ],
        ]);
    }

    public function show(Request $request, Sponsor $sponsor): Response
    {
        Gate::authorize('view', $sponsor);

        $canViewSponsorships = $request->user()?->can('viewAny', Sponsorship::class) ?? false;
        $sponsorships = [];

        if ($canViewSponsorships) {
            $sponsor->load([
                'sponsorships.orphan:id,orphan_code,full_name,birth_date',
                'sponsorships.ageBracket:id,name',
                'sponsorships.rate:id,total_amount',
            ]);

            $sponsorships = $sponsor->sponsorships->map(fn (Sponsorship $s) => [
                'id' => $s->id,
                'orphan_id' => $s->orphan_id,
                'orphan_code' => $s->orphan?->orphan_code,
                'orphan_name' => $s->orphan?->full_name,
                'orphan_age' => $s->orphan?->age,
                'age_bracket_name' => $s->ageBracket?->name,
                'rate_total' => $s->rate?->total_amount,
                'sponsorship_type' => $s->sponsorship_type,
                'duration_label' => $s->duration_label,
                'start_date' => $s->start_date?->format('Y-m-d'),
                'end_date' => $s->end_date?->format('Y-m-d'),
                'start_billing_year' => $s->start_billing_year,
                'start_billing_month' => $s->start_billing_month,
                'status' => $s->status,
                'end_reason' => $s->end_reason,
                'notes' => $s->notes,
            ])->values()->all();
        }

        return Inertia::render('Sponsors/Show', [
            'sponsor' => [
                'id' => $sponsor->id,
                'sponsor_code' => $sponsor->sponsor_code,
                'full_name' => $sponsor->full_name,
                'sponsor_type' => $sponsor->sponsor_type,
                'national_id' => $sponsor->national_id,
                'phone' => $sponsor->phone,
                'secondary_phone' => $sponsor->secondary_phone,
                'email' => $sponsor->email,
                'address' => $sponsor->address,
                'status' => $sponsor->status,
                'notes' => $sponsor->notes,
                'sponsorships' => $sponsorships,
            ],
            'canViewSponsorships' => $canViewSponsorships,
        ]);
    }

    public function store(StoreSponsorRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $data = Arr::only($validated, [
            'full_name',
            'sponsor_type',
            'national_id',
            'phone',
            'secondary_phone',
            'email',
            'address',
            'notes',
        ]);
        $data['status'] = $validated['status'] ?? 'active';

        $sponsor = DB::transaction(function () use ($data, $request): Sponsor {
            $sponsor = Sponsor::create($data);

            AuditLogger::log(
                action: 'sponsor.created',
                entityType: 'sponsor',
                entityId: $sponsor->id,
                oldValues: null,
                newValues: $sponsor->only(array_unique(array_merge(['sponsor_code'], array_keys($data)))),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );

            return $sponsor;
        });

        return redirect()
            ->route('sponsors.show', $sponsor)
            ->with('success', 'تم تسجيل الكفيل بنجاح.');
    }

    public function update(UpdateSponsorRequest $request, Sponsor $sponsor): RedirectResponse
    {
        $validated = $request->validated();

        $updateData = Arr::only($validated, [
            'full_name',
            'sponsor_type',
            'national_id',
            'phone',
            'secondary_phone',
            'email',
            'address',
            'notes',
        ]);

        if (array_key_exists('status', $validated)) {
            $updateData['status'] = $validated['status'];
        }

        $auditKeys = array_keys($updateData);

        DB::transaction(function () use ($sponsor, $updateData, $auditKeys, $request): void {
            $locked = Sponsor::query()
                ->whereKey($sponsor->id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldValues = $locked->only($auditKeys);

            $locked->fill($updateData)->save();

            AuditLogger::log(
                action: 'sponsor.updated',
                entityType: 'sponsor',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: $locked->only($auditKeys),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم تحديث بيانات الكفيل بنجاح.');
    }
}
