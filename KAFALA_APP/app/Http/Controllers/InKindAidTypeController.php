<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInKindAidTypeRequest;
use App\Http\Requests\UpdateInKindAidTypeRequest;
use App\Models\InKindAidType;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InKindAidTypeController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', InKindAidType::class);

        $types = InKindAidType::query()
            ->orderBy('name')
            ->paginate(30, ['id', 'name', 'unit', 'is_active', 'created_at', 'updated_at'])
            ->withQueryString();

        return Inertia::render('InKindAid/Types', [
            'aidTypes' => $types,
        ]);
    }

    public function store(StoreInKindAidTypeRequest $request): RedirectResponse
    {
        Gate::authorize('create', InKindAidType::class);

        $validated = $request->validated();
        $user = $request->user();

        DB::transaction(function () use ($validated, $user, $request): void {
            $type = InKindAidType::create([
                'name' => trim($validated['name']),
                'unit' => trim($validated['unit']),
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);

            AuditLogger::log(
                action: 'in_kind_aid_type.created',
                entityType: 'in_kind_aid_type',
                entityId: $type->id,
                oldValues: null,
                newValues: $type->only(['name', 'unit', 'is_active']),
                userId: $user->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم إضافة صنف المساعدة العينية بنجاح.');
    }

    public function update(UpdateInKindAidTypeRequest $request, InKindAidType $inKindAidType): RedirectResponse
    {
        Gate::authorize('update', $inKindAidType);

        $validated = $request->validated();
        $user = $request->user();

        DB::transaction(function () use ($inKindAidType, $validated, $user, $request): void {
            $locked = InKindAidType::query()
                ->whereKey($inKindAidType->id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldValues = $locked->only(['name', 'unit', 'is_active']);

            if (isset($validated['name'])) {
                $validated['name'] = trim($validated['name']);
            }
            if (isset($validated['unit'])) {
                $validated['unit'] = trim($validated['unit']);
            }

            $locked->fill($validated)->save();

            AuditLogger::log(
                action: 'in_kind_aid_type.updated',
                entityType: 'in_kind_aid_type',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: $locked->only(['name', 'unit', 'is_active']),
                userId: $user->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم تحديث صنف المساعدة العينية بنجاح.');
    }
}
