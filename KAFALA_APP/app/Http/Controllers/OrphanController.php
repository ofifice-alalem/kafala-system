<?php

namespace App\Http\Controllers;

use App\Http\Requests\Orphans\StoreOrphanRequest;
use App\Http\Requests\Orphans\TerminateOrphanBenefitRequest;
use App\Http\Requests\Orphans\UpdateOrphanRequest;
use App\Models\Disbursement;
use App\Models\Guardian;
use App\Models\InKindAidDisbursement;
use App\Models\Orphan;
use App\Models\PaymentMethod;
use App\Models\Sponsorship;
use App\Models\SponsorshipAllocation;
use App\Services\DisbursementService;
use App\Services\GuardianService;
use App\Support\AuditLogger;
use App\Support\CoverageTimelineBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrphanController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Orphan::class);

        $search = trim((string) $request->query('search', ''));
        $benefitStatus = trim((string) $request->query('benefit_status', ''));
        $sponsorshipStatus = trim((string) $request->query('sponsorship_status', ''));
        $orphanType = trim((string) $request->query('orphan_type', ''));
        $gender = trim((string) $request->query('gender', ''));

        $paginator = Orphan::query()
            ->with([
                'family:id,family_code,family_book_number,family_name,deceased_father_name,mother_name,orphan_type,primary_phone,secondary_phone,area,status',
                'currentGuardian:id,orphan_id,full_name,relationship,phone,effective_from,is_current',
            ])
            ->when(in_array($benefitStatus, ['active', 'paused', 'terminated'], true), fn ($q) => $q->where('benefit_status', $benefitStatus))
            ->when(in_array($sponsorshipStatus, ['sponsored', 'unsponsored', 'ended'], true), fn ($q) => $q->where('sponsorship_status', $sponsorshipStatus))
            ->when(
                in_array($orphanType, ['father_deceased', 'both_parents_deceased'], true),
                fn ($q) => $q->whereHas('family', fn ($familyQuery) => $familyQuery->where('orphan_type', $orphanType))
            )
            ->when(in_array($gender, ['male', 'female'], true), fn ($q) => $q->where('gender', $gender))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('full_name', 'like', "%{$search}%")
                        ->orWhere('orphan_code', 'like', "%{$search}%")
                        ->orWhere('national_id', 'like', "%{$search}%");

                    if (ctype_digit($search)) {
                        $sub->orWhere('legacy_serial', (int) $search);
                    }

                    $sub->orWhereHas('family', function ($familyQuery) use ($search) {
                        $familyQuery->where('family_name', 'like', "%{$search}%")
                            ->orWhere('family_book_number', 'like', "%{$search}%")
                            ->orWhere('deceased_father_name', 'like', "%{$search}%")
                            ->orWhere('mother_name', 'like', "%{$search}%")
                            ->orWhere('primary_phone', 'like', "%{$search}%")
                            ->orWhere('secondary_phone', 'like', "%{$search}%")
                            ->orWhere('area', 'like', "%{$search}%");
                    })->orWhereHas('guardians', function ($guardianQuery) use ($search) {
                        $guardianQuery->where('full_name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
                });
            })
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        // Explicit field allowlist — never serialize raw Family/Orphan models or expose families.notes.
        $orphans = $paginator->through(fn (Orphan $orphan) => [
            'id' => $orphan->id,
            'orphan_code' => $orphan->orphan_code,
            'legacy_serial' => $orphan->legacy_serial,
            'full_name' => $orphan->full_name,
            'national_id' => $orphan->national_id,
            'is_foreign' => $orphan->is_foreign,
            'gender' => $orphan->gender,
            'birth_date' => $orphan->birth_date?->format('Y-m-d'),
            'age' => $orphan->age,
            'birth_order' => $orphan->birth_order,
            'benefit_status' => $orphan->benefit_status,
            'sponsorship_status' => $orphan->sponsorship_status,
            'family' => $orphan->family ? [
                'id' => $orphan->family->id,
                'family_code' => $orphan->family->family_code,
                'family_book_number' => $orphan->family->family_book_number,
                'family_name' => $orphan->family->family_name,
                'deceased_father_name' => $orphan->family->deceased_father_name,
                'orphan_type' => $orphan->family->orphan_type,
                'primary_phone' => $orphan->family->primary_phone,
                'area' => $orphan->family->area,
            ] : null,
            'current_guardian' => $orphan->currentGuardian ? [
                'id' => $orphan->currentGuardian->id,
                'full_name' => $orphan->currentGuardian->full_name,
                'relationship' => $orphan->currentGuardian->relationship,
                'phone' => $orphan->currentGuardian->phone,
            ] : null,
        ]);

        return Inertia::render('Orphans/Index', [
            'orphans' => $orphans,
            'filters' => [
                'search' => $search,
                'benefit_status' => $benefitStatus,
                'sponsorship_status' => $sponsorshipStatus,
                'orphan_type' => $orphanType,
                'gender' => $gender,
            ],
        ]);
    }

    public function show(
        Request $request,
        Orphan $orphan,
        CoverageTimelineBuilder $timelineBuilder,
        DisbursementService $disbursementService,
    ): Response {
        Gate::authorize('view', $orphan);

        $user = $request->user();
        $canViewSponsorships = $user?->can('viewAny', Sponsorship::class) ?? false;
        $canViewAllocations = $user?->can('viewAny', SponsorshipAllocation::class) ?? false;
        $canViewCoverageTimeline = $canViewSponsorships && $canViewAllocations;
        $canViewDisbursements = $user?->can('viewAny', Disbursement::class) ?? false;
        $canCreateDisbursement = $user?->can('create', Disbursement::class) ?? false;
        $canPrintDisbursement = $user?->hasPermission('disbursements.print') ?? false;
        $canApproveDisbursementException = $user?->can('approveException', Disbursement::class) ?? false;
        $entitlements = $canViewDisbursements ? $disbursementService->entitlements($orphan) : null;
        $disbursementMonths = $canViewDisbursements ? $disbursementService->monthBreakdown($orphan) : [];
        $disbursements = $canViewDisbursements
            ? Disbursement::query()
                ->where('orphan_id', $orphan->id)
                ->with([
                    'guardian:id,full_name,relationship,is_current',
                    'paymentMethod:id,name',
                    'creator:id,name',
                    'reversedDisbursement:id,disbursement_number',
                    'reversal:id,disbursement_number,reversed_disbursement_id',
                ])
                ->orderByDesc('disbursement_date')
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->map(fn (Disbursement $d) => [
                    'id' => $d->id,
                    'disbursement_number' => $d->disbursement_number,
                    'guardian_name' => $d->guardian?->full_name,
                    'guardian_is_current' => $d->guardian?->is_current,
                    'payment_method_name' => $d->paymentMethod?->name,
                    'disbursement_date' => $d->disbursement_date?->format('Y-m-d'),
                    'total_amount' => $d->total_amount,
                    'status' => $d->status,
                    'reversed_disbursement_id' => $d->reversed_disbursement_id,
                    'reversed_disbursement_number' => $d->reversedDisbursement?->disbursement_number,
                    'reversal_disbursement_number' => $d->reversal?->disbursement_number,
                    'created_by_name' => $d->creator?->name,
                ])
                ->values()
                ->all()
            : [];
        $paymentMethods = $canCreateDisbursement
            ? PaymentMethod::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->limit(100)
                ->get(['id', 'name'])
                ->map(fn (PaymentMethod $m) => ['id' => $m->id, 'name' => $m->name])
                ->values()
                ->all()
            : [];

        $canViewInKindAid = $user?->hasPermission('aid.view') ?? false;
        $inKindAid = $canViewInKindAid
            ? InKindAidDisbursement::query()
                ->where('family_id', $orphan->family_id)
                ->where(function ($q) use ($orphan): void {
                    $q->whereNull('orphan_id')
                        ->orWhere('orphan_id', $orphan->id);
                })
                ->with(['aidType:id,name,unit', 'orphan:id,orphan_code,full_name', 'creator:id,name'])
                ->orderByDesc('disbursement_date')
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->map(fn (InKindAidDisbursement $d) => [
                    'id' => $d->id,
                    'aid_type_name' => $d->aidType?->name,
                    'aid_type_unit' => $d->aidType?->unit,
                    'orphan_id' => $d->orphan_id,
                    'orphan_name' => $d->orphan?->full_name,
                    'quantity' => (string) $d->quantity,
                    'disbursement_date' => $d->disbursement_date?->format('Y-m-d'),
                    'creator_name' => $d->creator?->name,
                    'notes' => $d->notes,
                ])
                ->values()
                ->all()
            : [];

        $relations = [
            'family:id,family_code,family_book_number,family_name,deceased_father_name,father_death_date,mother_name,mother_status,orphan_type,members_count,primary_phone,secondary_phone,area,address,status,notes',
            'guardians',
            'currentGuardian',
        ];

        if ($canViewSponsorships) {
            $relations[] = 'sponsorships.sponsor:id,sponsor_code,full_name';
            $relations[] = 'sponsorships.ageBracket:id,name';
            $relations[] = 'sponsorships.rate:id,total_amount';
        }

        $orphan->load($relations);

        $sponsorships = $canViewSponsorships
            ? $orphan->sponsorships->map(fn (Sponsorship $s) => [
                'id' => $s->id,
                'sponsor_id' => $s->sponsor_id,
                'sponsor_code' => $s->sponsor?->sponsor_code,
                'sponsor_name' => $s->sponsor?->full_name,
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
            ])->values()->all()
            : [];

        // M-3: Only query receipt_items / BillingMonthEligibilityService when BOTH sponsorships.view and allocations.view are granted.
        $coverageTimelines = [];
        if ($canViewCoverageTimeline && $orphan->sponsorships->isNotEmpty()) {
            $orphan->sponsorships->each(fn (Sponsorship $s) => $s->setRelation('orphan', $orphan));
            $coverageTimelines = $timelineBuilder->forSponsorships($orphan->sponsorships);
        }

        $familyPayload = null;
        $canViewFamilyNotes = false;

        if ($orphan->family !== null) {
            $canViewFamilyNotes = $request->user()?->can('viewNotes', $orphan->family) ?? false;
            $orphan->family->loadCount('orphans');

            $familyPayload = [
                'id' => $orphan->family->id,
                'family_code' => $orphan->family->family_code,
                'family_book_number' => $orphan->family->family_book_number,
                'family_name' => $orphan->family->family_name,
                'deceased_father_name' => $orphan->family->deceased_father_name,
                'father_death_date' => $orphan->family->father_death_date?->format('Y-m-d'),
                'mother_name' => $orphan->family->mother_name,
                'mother_status' => $orphan->family->mother_status,
                'orphan_type' => $orphan->family->orphan_type,
                'members_count' => $orphan->family->members_count,
                'orphans_count' => $orphan->family->orphans_count,
                'primary_phone' => $orphan->family->primary_phone,
                'secondary_phone' => $orphan->family->secondary_phone,
                'area' => $orphan->family->area,
                'address' => $orphan->family->address,
                'status' => $orphan->family->status,
            ];

            if ($canViewFamilyNotes) {
                $familyPayload['notes'] = $orphan->family->notes;
            }
        }

        return Inertia::render('Orphans/Show', [
            'orphan' => [
                'id' => $orphan->id,
                'orphan_code' => $orphan->orphan_code,
                'legacy_serial' => $orphan->legacy_serial,
                'family_id' => $orphan->family_id,
                'current_age_bracket_id' => $orphan->current_age_bracket_id,
                'full_name' => $orphan->full_name,
                'national_id' => $orphan->national_id,
                'is_foreign' => $orphan->is_foreign,
                'gender' => $orphan->gender,
                'birth_date' => $orphan->birth_date?->format('Y-m-d'),
                'age' => $orphan->age,
                'birth_order' => $orphan->birth_order,
                'benefit_status' => $orphan->benefit_status,
                'benefit_start_date' => $orphan->benefit_start_date?->format('Y-m-d'),
                'benefit_end_date' => $orphan->benefit_end_date?->format('Y-m-d'),
                'benefit_end_reason' => $orphan->benefit_end_reason,
                'sponsorship_status' => $orphan->sponsorship_status,
                'exception_notes' => $orphan->exception_notes,
                'notes' => $orphan->notes,
                'remaining_balance' => $entitlements['available_restricted_balance'] ?? '0.00',
                'family' => $familyPayload,
                'current_guardian' => $orphan->currentGuardian ? [
                    'id' => $orphan->currentGuardian->id,
                    'full_name' => $orphan->currentGuardian->full_name,
                    'relationship' => $orphan->currentGuardian->relationship,
                    'national_id' => $orphan->currentGuardian->national_id,
                    'phone' => $orphan->currentGuardian->phone,
                    'address' => $orphan->currentGuardian->address,
                    'notes' => $orphan->currentGuardian->notes,
                    'effective_from' => $orphan->currentGuardian->effective_from?->format('Y-m-d'),
                    'effective_to' => $orphan->currentGuardian->effective_to?->format('Y-m-d'),
                    'is_current' => $orphan->currentGuardian->is_current,
                ] : null,
                'guardians' => $orphan->guardians->map(fn (Guardian $guardian) => [
                    'id' => $guardian->id,
                    'full_name' => $guardian->full_name,
                    'relationship' => $guardian->relationship,
                    'national_id' => $guardian->national_id,
                    'phone' => $guardian->phone,
                    'address' => $guardian->address,
                    'notes' => $guardian->notes,
                    'effective_from' => $guardian->effective_from?->format('Y-m-d'),
                    'effective_to' => $guardian->effective_to?->format('Y-m-d'),
                    'is_current' => $guardian->is_current,
                ])->values()->all(),
                'sponsorships' => $sponsorships,
            ],
            'canViewFamilyNotes' => $canViewFamilyNotes,
            'canTerminateBenefit' => $user?->can('terminateBenefit', $orphan) ?? false,
            'canViewSponsorships' => $canViewSponsorships,
            'canViewCoverageTimeline' => $canViewCoverageTimeline,
            'coverageTimelines' => $coverageTimelines,
            'canViewDisbursements' => $canViewDisbursements,
            'canCreateDisbursement' => $canCreateDisbursement,
            'canPrintDisbursement' => $canPrintDisbursement,
            'canApproveDisbursementException' => $canApproveDisbursementException,
            'entitlements' => $entitlements,
            'disbursementMonths' => $disbursementMonths,
            'disbursements' => $disbursements,
            'paymentMethods' => $paymentMethods,
            'canViewInKindAid' => $canViewInKindAid,
            'inKindAid' => $inKindAid,
        ]);
    }

    public function store(StoreOrphanRequest $request, GuardianService $guardianService): RedirectResponse
    {
        $validated = $request->validated();
        $guardianInput = $validated['guardian'] ?? null;
        $hasGuardian = is_array($guardianInput) && trim((string) ($guardianInput['full_name'] ?? '')) !== '';

        if ($hasGuardian) {
            Gate::authorize('create', Guardian::class);
        }

        $data = Arr::only($validated, [
            'family_id',
            'current_age_bracket_id',
            'legacy_serial',
            'full_name',
            'national_id',
            'birth_date',
            'birth_order',
            'benefit_start_date',
            'exception_notes',
            'notes',
        ]);
        $data['is_foreign'] = (bool) ($validated['is_foreign'] ?? false);
        $data['gender'] = $validated['gender'];
        $data['benefit_status'] = $validated['benefit_status'] ?? 'active';
        $data['sponsorship_status'] = $validated['sponsorship_status'] ?? 'unsponsored';

        $orphan = DB::transaction(function () use ($data, $request, $hasGuardian, $guardianInput, $guardianService) {
            $orphan = Orphan::create($data);

            AuditLogger::log(
                action: 'orphan.created',
                entityType: 'orphan',
                entityId: $orphan->id,
                oldValues: null,
                newValues: $orphan->only([
                    'orphan_code',
                    'family_id',
                    'legacy_serial',
                    'full_name',
                    'national_id',
                    'is_foreign',
                    'gender',
                    'birth_date',
                    'birth_order',
                    'benefit_status',
                    'benefit_start_date',
                ]),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );

            if ($hasGuardian) {
                $guardianService->assignOrReplace(
                    orphan: $orphan,
                    data: [
                        'full_name' => trim((string) $guardianInput['full_name']),
                        'relationship' => (string) $guardianInput['relationship'],
                        'national_id' => $guardianInput['national_id'] ?? null,
                        'phone' => $guardianInput['phone'] ?? null,
                        'address' => $guardianInput['address'] ?? null,
                        'effective_from' => $guardianInput['effective_from'] ?? $data['benefit_start_date'],
                    ],
                    actorId: $request->user()?->id,
                    ipAddress: $request->ip(),
                );
            }

            return $orphan;
        });

        return redirect()
            ->route('orphans.show', $orphan)
            ->with('success', 'تم تسجيل اليتيم بنجاح.');
    }

    public function update(UpdateOrphanRequest $request, Orphan $orphan): RedirectResponse
    {
        $validated = $request->validated();

        $updateData = Arr::only($validated, [
            'family_id',
            'current_age_bracket_id',
            'legacy_serial',
            'full_name',
            'national_id',
            'gender',
            'birth_date',
            'birth_order',
            'benefit_start_date',
            'exception_notes',
            'notes',
        ]);
        $updateData['is_foreign'] = (bool) ($validated['is_foreign'] ?? $orphan->is_foreign);

        if (isset($validated['benefit_status'])) {
            $updateData['benefit_status'] = $validated['benefit_status'];
        }

        $auditKeys = array_keys($updateData);

        DB::transaction(function () use ($orphan, $updateData, $auditKeys, $validated, $request) {
            $locked = Orphan::query()
                ->whereKey($orphan->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->benefit_status === 'terminated' && array_key_exists('benefit_status', $validated) && $validated['benefit_status'] !== null) {
                throw ValidationException::withMessages([
                    'benefit_status' => 'لا يمكن تغيير حالة استفادة يتيم منهية استفادته عبر التعديل العادي.',
                ]);
            }

            $oldValues = $locked->only($auditKeys);

            $locked->fill($updateData)->save();

            AuditLogger::log(
                action: 'orphan.updated',
                entityType: 'orphan',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: $locked->only($auditKeys),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم تحديث بيانات اليتيم بنجاح.');
    }

    public function terminateBenefit(TerminateOrphanBenefitRequest $request, Orphan $orphan): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($orphan, $validated, $request) {
            $locked = Orphan::query()
                ->whereKey($orphan->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->benefit_status === 'terminated') {
                throw ValidationException::withMessages([
                    'benefit_status' => 'استفادة هذا اليتيم منهية مسبقاً.',
                ]);
            }

            $oldValues = $locked->only(['benefit_status', 'benefit_end_date', 'benefit_end_reason']);

            $locked->forceFill([
                'benefit_status' => 'terminated',
                'benefit_end_date' => $validated['benefit_end_date'],
                'benefit_end_reason' => $validated['benefit_end_reason'],
            ])->save();

            AuditLogger::log(
                action: 'orphan.benefit_terminated',
                entityType: 'orphan',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: [
                    'benefit_status' => 'terminated',
                    'benefit_end_date' => $validated['benefit_end_date'],
                    'benefit_end_reason' => $validated['benefit_end_reason'],
                    'remaining_balance' => '0.00',
                ],
                reason: $validated['benefit_end_reason'],
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم إنهاء استفادة اليتيم مع حفظ كامل السجل.');
    }
}
