<?php

namespace App\Http\Controllers;

use App\Http\Requests\Families\StoreFamilyRequest;
use App\Http\Requests\Families\UpdateFamilyRequest;
use App\Models\Family;
use App\Models\InKindAidDisbursement;
use App\Models\Orphan;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class FamilyController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Family::class);

        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));

        $paginator = Family::query()
            ->withCount('orphans')
            ->when($status !== '' && in_array($status, ['active', 'benefit_ended'], true), fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('family_code', 'like', "%{$search}%")
                        ->orWhere('family_name', 'like', "%{$search}%")
                        ->orWhere('family_book_number', 'like', "%{$search}%")
                        ->orWhere('deceased_father_name', 'like', "%{$search}%")
                        ->orWhere('mother_name', 'like', "%{$search}%")
                        ->orWhere('primary_phone', 'like', "%{$search}%")
                        ->orWhere('secondary_phone', 'like', "%{$search}%")
                        ->orWhere('area', 'like', "%{$search}%")
                        ->orWhereHas('orphans', function ($orphanQuery) use ($search) {
                            $orphanQuery->where('full_name', 'like', "%{$search}%")
                                ->orWhere('orphan_code', 'like', "%{$search}%")
                                ->orWhere('national_id', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        // Explicit field allowlist — never serialize raw Family model or expose notes in listings.
        $families = $paginator->through(fn (Family $family) => [
            'id' => $family->id,
            'family_code' => $family->family_code,
            'family_book_number' => $family->family_book_number,
            'family_name' => $family->family_name,
            'deceased_father_name' => $family->deceased_father_name,
            'mother_name' => $family->mother_name,
            'orphan_type' => $family->orphan_type,
            'members_count' => $family->members_count,
            'primary_phone' => $family->primary_phone,
            'area' => $family->area,
            'status' => $family->status,
            'orphans_count' => $family->orphans_count,
        ]);

        return Inertia::render('Families/Index', [
            'families' => $families,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Family::class);

        return Inertia::render('Families/Create', [
            'canSetNotes' => $request->user()?->can('updateNotes', Family::class) ?? false,
        ]);
    }

    public function show(Request $request, Family $family): Response
    {
        Gate::authorize('view', $family);

        $family->load(['orphans' => fn ($q) => $q->orderBy('birth_order')->orderBy('id')]);

        $payload = [
            'id' => $family->id,
            'family_code' => $family->family_code,
            'family_book_number' => $family->family_book_number,
            'family_name' => $family->family_name,
            'deceased_father_name' => $family->deceased_father_name,
            'father_death_date' => $family->father_death_date?->format('Y-m-d'),
            'mother_name' => $family->mother_name,
            'mother_status' => $family->mother_status,
            'orphan_type' => $family->orphan_type,
            'members_count' => $family->members_count,
            'primary_phone' => $family->primary_phone,
            'secondary_phone' => $family->secondary_phone,
            'area' => $family->area,
            'address' => $family->address,
            'status' => $family->status,
            'benefit_ended_at' => $family->benefit_ended_at?->format('Y-m-d'),
            'benefit_end_reason' => $family->benefit_end_reason,
            'orphans' => $family->orphans->map(fn (Orphan $orphan) => [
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
                'benefit_start_date' => $orphan->benefit_start_date?->format('Y-m-d'),
                'sponsorship_status' => $orphan->sponsorship_status,
                'notes' => $orphan->notes,
                'exception_notes' => $orphan->exception_notes,
            ])->values()->all(),
        ];

        $canViewNotes = $request->user()?->can('viewNotes', $family) ?? false;
        if ($canViewNotes) {
            $payload['notes'] = $family->notes;
        }

        $canViewInKindAid = $request->user()?->hasPermission('aid.view') ?? false;
        $inKindAid = $canViewInKindAid
            ? InKindAidDisbursement::query()
                ->where('family_id', $family->id)
                ->with(['aidType:id,name,unit', 'orphan:id,orphan_code,full_name', 'creator:id,name'])
                ->orderByDesc('disbursement_date')
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->map(fn (InKindAidDisbursement $d) => [
                    'id' => $d->id,
                    'aid_type_name' => $d->aidType?->name,
                    'aid_type_unit' => $d->aidType?->unit,
                    'orphan_name' => $d->orphan?->full_name,
                    'quantity' => (string) $d->quantity,
                    'disbursement_date' => $d->disbursement_date?->format('Y-m-d'),
                    'creator_name' => $d->creator?->name,
                    'notes' => $d->notes,
                ])
                ->values()
                ->all()
            : [];

        return Inertia::render('Families/Show', [
            'family' => $payload,
            'canViewNotes' => $canViewNotes,
            'canUpdateNotes' => $request->user()?->can('updateNotes', $family) ?? false,
            'canViewInKindAid' => $canViewInKindAid,
            'inKindAid' => $inKindAid,
        ]);
    }

    public function store(StoreFamilyRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $children = $validated['children'] ?? [];
        $canUpdateNotes = $request->user()?->can('updateNotes', Family::class) ?? false;

        $familyData = Arr::only($validated, [
            'family_book_number',
            'family_name',
            'deceased_father_name',
            'father_death_date',
            'mother_name',
            'mother_status',
            'orphan_type',
            'members_count',
            'primary_phone',
            'secondary_phone',
            'area',
            'address',
        ]);
        $familyData['status'] = $validated['status'] ?? 'active';

        if ($canUpdateNotes && array_key_exists('notes', $validated)) {
            $familyData['notes'] = $validated['notes'];
        }

        $family = DB::transaction(function () use ($familyData, $children, $request, $canUpdateNotes) {
            $family = Family::create($familyData);

            $auditFields = array_keys($familyData);
            AuditLogger::log(
                action: 'family.created',
                entityType: 'family',
                entityId: $family->id,
                oldValues: null,
                newValues: $family->only($canUpdateNotes ? array_unique(array_merge(['family_code'], $auditFields)) : array_diff(array_unique(array_merge(['family_code'], $auditFields)), ['notes'])),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );

            foreach ($children as $childData) {
                $orphan = Orphan::create([
                    'family_id' => $family->id,
                    'full_name' => $childData['full_name'],
                    'legacy_serial' => $childData['legacy_serial'] ?? null,
                    'national_id' => $childData['national_id'] ?? null,
                    'is_foreign' => (bool) ($childData['is_foreign'] ?? false),
                    'gender' => $childData['gender'],
                    'birth_date' => $childData['birth_date'],
                    'birth_order' => $childData['birth_order'] ?? null,
                    'benefit_start_date' => $childData['benefit_start_date'],
                    'benefit_status' => 'active',
                    'sponsorship_status' => 'unsponsored',
                ]);

                AuditLogger::log(
                    action: 'orphan.created',
                    entityType: 'orphan',
                    entityId: $orphan->id,
                    oldValues: null,
                    newValues: $orphan->only(['orphan_code', 'family_id', 'full_name', 'gender', 'birth_date', 'is_foreign', 'birth_order']),
                    userId: $request->user()?->id,
                    ipAddress: $request->ip(),
                );
            }

            return $family;
        });

        return redirect()
            ->route('families.show', $family)
            ->with('success', 'تم تسجيل الأسرة بنجاح.');
    }

    public function update(UpdateFamilyRequest $request, Family $family): RedirectResponse
    {
        $validated = $request->validated();
        $canUpdateNotes = $request->user()?->can('updateNotes', $family) ?? false;

        $updateData = Arr::only($validated, [
            'family_book_number',
            'family_name',
            'deceased_father_name',
            'father_death_date',
            'mother_name',
            'mother_status',
            'members_count',
            'primary_phone',
            'secondary_phone',
            'area',
            'address',
            'benefit_ended_at',
            'benefit_end_reason',
        ]);

        if (isset($validated['status'])) {
            $updateData['status'] = $validated['status'];
        }

        if (array_key_exists('orphan_type', $validated)) {
            $updateData['orphan_type'] = $validated['orphan_type'];
        }

        if ($canUpdateNotes && array_key_exists('notes', $validated)) {
            $updateData['notes'] = $validated['notes'];
        }

        $auditKeys = array_keys($updateData);

        DB::transaction(function () use ($family, $updateData, $auditKeys, $request) {
            $oldValues = $family->only($auditKeys);

            $family->fill($updateData)->save();

            AuditLogger::log(
                action: 'family.updated',
                entityType: 'family',
                entityId: $family->id,
                oldValues: $oldValues,
                newValues: $family->only($auditKeys),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم تحديث بيانات الأسرة بنجاح.');
    }
}
