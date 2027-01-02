<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInKindAidDisbursementRequest;
use App\Http\Requests\UpdateInKindAidDisbursementRequest;
use App\Models\Family;
use App\Models\InKindAidDisbursement;
use App\Models\InKindAidType;
use App\Models\Orphan;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InKindAidDisbursementController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', InKindAidDisbursement::class);

        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'aid_type_id' => ['nullable', 'integer'],
            'family_id' => ['nullable', 'integer'],
            'orphan_id' => ['nullable', 'integer'],
        ]);

        $query = InKindAidDisbursement::query()
            ->with([
                'aidType:id,name,unit,is_active',
                'family:id,family_code,family_name,status',
                'orphan:id,orphan_code,full_name,benefit_status',
                'creator:id,name',
            ])
            ->orderByDesc('disbursement_date')
            ->orderByDesc('id');

        if (isset($validated['year'])) {
            $year = (int) $validated['year'];
            $query->whereBetween('disbursement_date', ["{$year}-01-01", "{$year}-12-31"]);
        }

        if (isset($validated['aid_type_id'])) {
            $query->where('aid_type_id', (int) $validated['aid_type_id']);
        }

        if (isset($validated['family_id'])) {
            $query->where('family_id', (int) $validated['family_id']);
        }

        if (isset($validated['orphan_id'])) {
            $query->where('orphan_id', (int) $validated['orphan_id']);
        }

        $disbursements = $query->paginate(20)->withQueryString();

        $canCreateOrUpdate = ($request->user()?->hasPermission('aid.create') ?? false)
            || ($request->user()?->hasPermission('aid.update') ?? false);

        // Only active families & active orphans appear for new disbursements (ended/terminated strictly excluded).
        $activeFamilies = $canCreateOrUpdate
            ? Family::query()
                ->where('status', 'active')
                ->with([
                    'orphans' => fn ($q) => $q->where('benefit_status', '!=', 'terminated')
                        ->orderBy('full_name')
                        ->select(['id', 'family_id', 'orphan_code', 'full_name', 'benefit_status']),
                ])
                ->orderBy('family_name')
                ->limit(200)
                ->get(['id', 'family_code', 'family_name'])
            : [];

        return Inertia::render('InKindAid/Index', [
            'disbursements' => $disbursements,
            'aidTypes' => InKindAidType::query()
                ->orderBy('name')
                ->limit(200)
                ->get(['id', 'name', 'unit', 'is_active']),
            'activeFamilies' => $activeFamilies,
            'filters' => $validated,
        ]);
    }

    public function store(StoreInKindAidDisbursementRequest $request): RedirectResponse
    {
        Gate::authorize('create', InKindAidDisbursement::class);

        $validated = $request->validated();
        $quantity = $this->validatePositiveQuantity($validated['quantity']);
        $user = $request->user();

        DB::transaction(function () use ($validated, $quantity, $user, $request): void {
            $aidType = InKindAidType::query()
                ->whereKey((int) $validated['aid_type_id'])
                ->lockForUpdate()
                ->first();

            if ($aidType === null || ! $aidType->is_active) {
                throw ValidationException::withMessages([
                    'aid_type_id' => 'صنف المساعدة غير موجود أو غير مفعّل.',
                ]);
            }

            $family = Family::query()
                ->whereKey((int) $validated['family_id'])
                ->lockForUpdate()
                ->first();

            if ($family === null || $family->status !== 'active') {
                throw ValidationException::withMessages([
                    'family_id' => 'لا يمكن صرف مساعدة عينية لأسرة منتهية الاستفادة أو غير موجودة.',
                ]);
            }

            $orphanId = isset($validated['orphan_id']) && $validated['orphan_id'] !== null
                ? (int) $validated['orphan_id']
                : null;

            if ($orphanId !== null) {
                $orphan = Orphan::query()
                    ->whereKey($orphanId)
                    ->lockForUpdate()
                    ->first();

                if ($orphan === null || $orphan->family_id !== $family->id) {
                    throw ValidationException::withMessages([
                        'orphan_id' => 'اليتيم المختار لا يتبع للأسرة المحددة.',
                    ]);
                }

                if ($orphan->benefit_status === 'terminated') {
                    throw ValidationException::withMessages([
                        'orphan_id' => 'لا يمكن صرف مساعدة عينية ليتيم منتهية استفادته.',
                    ]);
                }
            }

            $notes = isset($validated['notes']) && trim((string) $validated['notes']) !== ''
                ? trim((string) $validated['notes'])
                : null;

            $record = InKindAidDisbursement::create([
                'aid_type_id' => $aidType->id,
                'family_id' => $family->id,
                'orphan_id' => $orphanId,
                'quantity' => $quantity,
                'disbursement_date' => $validated['disbursement_date'],
                'created_by' => $user->id,
                'notes' => $notes,
            ]);

            AuditLogger::log(
                action: 'in_kind_aid.recorded',
                entityType: 'in_kind_aid_disbursement',
                entityId: $record->id,
                oldValues: null,
                newValues: [
                    'aid_type_id' => $record->aid_type_id,
                    'family_id' => $record->family_id,
                    'orphan_id' => $record->orphan_id,
                    'quantity' => $quantity,
                    'disbursement_date' => $validated['disbursement_date'],
                    'notes' => $notes,
                ],
                userId: $user->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم تسجيل المساعدة العينية بنجاح.');
    }

    public function update(UpdateInKindAidDisbursementRequest $request, InKindAidDisbursement $inKindAidDisbursement): RedirectResponse
    {
        Gate::authorize('update', $inKindAidDisbursement);

        $validated = $request->validated();
        $user = $request->user();

        DB::transaction(function () use ($inKindAidDisbursement, $validated, $user, $request): void {
            $locked = InKindAidDisbursement::query()
                ->whereKey($inKindAidDisbursement->id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldValues = [
                'aid_type_id' => $locked->aid_type_id,
                'family_id' => $locked->family_id,
                'orphan_id' => $locked->orphan_id,
                'quantity' => (string) $locked->quantity,
                'disbursement_date' => $locked->disbursement_date->format('Y-m-d'),
                'notes' => $locked->notes,
            ];

            $nextAidTypeId = array_key_exists('aid_type_id', $validated)
                ? (int) $validated['aid_type_id']
                : $locked->aid_type_id;

            // Allow keeping an existing (now deactivated) aid type on historical correction,
            // but block switching to a different inactive aid type.
            if ($nextAidTypeId !== $locked->aid_type_id) {
                $aidType = InKindAidType::query()->whereKey($nextAidTypeId)->lockForUpdate()->first();
                if ($aidType === null || ! $aidType->is_active) {
                    throw ValidationException::withMessages([
                        'aid_type_id' => 'صنف المساعدة غير موجود أو غير مفعّل.',
                    ]);
                }
            }

            $nextFamilyId = array_key_exists('family_id', $validated)
                ? (int) $validated['family_id']
                : $locked->family_id;

            // Allow correcting quantity/date/notes for a family whose benefit ended later,
            // but block reassigning to a different ended family.
            if ($nextFamilyId !== $locked->family_id) {
                $family = Family::query()->whereKey($nextFamilyId)->lockForUpdate()->first();
                if ($family === null || $family->status !== 'active') {
                    throw ValidationException::withMessages([
                        'family_id' => 'لا يمكن نقل المساعدة إلى أسرة منتهية الاستفادة.',
                    ]);
                }
            }

            $nextOrphanId = array_key_exists('orphan_id', $validated)
                ? ($validated['orphan_id'] !== null ? (int) $validated['orphan_id'] : null)
                : $locked->orphan_id;

            if ($nextOrphanId !== null) {
                $orphan = Orphan::query()->whereKey($nextOrphanId)->lockForUpdate()->first();
                if ($orphan === null || $orphan->family_id !== $nextFamilyId) {
                    throw ValidationException::withMessages([
                        'orphan_id' => 'اليتيم المختار لا يتبع للأسرة المحددة.',
                    ]);
                }
                if ($nextOrphanId !== $locked->orphan_id && $orphan->benefit_status === 'terminated') {
                    throw ValidationException::withMessages([
                        'orphan_id' => 'لا يمكن نقل المساعدة إلى يتيم منتهية استفادته.',
                    ]);
                }
            }

            $nextQuantity = array_key_exists('quantity', $validated)
                ? $this->validatePositiveQuantity($validated['quantity'])
                : bcadd(trim((string) $locked->quantity), '0.00', 2);

            $nextDate = array_key_exists('disbursement_date', $validated)
                ? (string) $validated['disbursement_date']
                : $locked->disbursement_date->format('Y-m-d');

            $nextNotes = array_key_exists('notes', $validated)
                ? (trim((string) ($validated['notes'] ?? '')) !== '' ? trim((string) $validated['notes']) : null)
                : $locked->notes;

            $locked->forceFill([
                'aid_type_id' => $nextAidTypeId,
                'family_id' => $nextFamilyId,
                'orphan_id' => $nextOrphanId,
                'quantity' => $nextQuantity,
                'disbursement_date' => $nextDate,
                'notes' => $nextNotes,
            ])->save();

            AuditLogger::log(
                action: 'in_kind_aid.updated',
                entityType: 'in_kind_aid_disbursement',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: [
                    'aid_type_id' => $nextAidTypeId,
                    'family_id' => $nextFamilyId,
                    'orphan_id' => $nextOrphanId,
                    'quantity' => $nextQuantity,
                    'disbursement_date' => $nextDate,
                    'notes' => $nextNotes,
                ],
                userId: $user->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم تحديث سجل المساعدة العينية بنجاح.');
    }

    private function validatePositiveQuantity(mixed $rawValue): string
    {
        $trimmed = trim((string) $rawValue);
        $normalized = bcadd($trimmed, '0.00', 2);

        if (bccomp($normalized, '0.00', 2) <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'الكمية يجب أن تكون أكبر من الصفر.',
            ]);
        }

        if (bccomp($normalized, '99999999.99', 2) > 0) {
            throw ValidationException::withMessages([
                'quantity' => 'الكمية تتجاوز الحد الأقصى المسموح به.',
            ]);
        }

        return $normalized;
    }
}
