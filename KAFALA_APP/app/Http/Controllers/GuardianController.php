<?php

namespace App\Http\Controllers;

use App\Http\Requests\Guardians\StoreGuardianRequest;
use App\Http\Requests\Guardians\UpdateGuardianRequest;
use App\Models\Guardian;
use App\Models\Orphan;
use App\Services\GuardianService;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class GuardianController extends Controller
{
    public function index(Request $request, Orphan $orphan): JsonResponse
    {
        Gate::authorize('viewAny', Guardian::class);

        $perPage = min(max($request->integer('per_page', 30), 1), 100);

        $paginator = Guardian::query()
            ->where('orphan_id', $orphan->id)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->paginate($perPage);

        $guardians = collect($paginator->items())
            ->map(fn (Guardian $guardian) => [
                'id' => $guardian->id,
                'orphan_id' => $guardian->orphan_id,
                'full_name' => $guardian->full_name,
                'relationship' => $guardian->relationship,
                'national_id' => $guardian->national_id,
                'phone' => $guardian->phone,
                'address' => $guardian->address,
                'effective_from' => $guardian->effective_from?->format('Y-m-d'),
                'effective_to' => $guardian->effective_to?->format('Y-m-d'),
                'is_current' => $guardian->is_current,
                'notes' => $guardian->notes,
            ])
            ->values()
            ->all();

        return response()->json([
            'orphan_id' => $orphan->id,
            'guardians' => $guardians,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreGuardianRequest $request, Orphan $orphan, GuardianService $service): RedirectResponse
    {
        $service->assignOrReplace(
            orphan: $orphan,
            data: $request->validated(),
            actorId: $request->user()?->id,
            ipAddress: $request->ip(),
        );

        return back()->with('success', 'تم تسجيل المسؤول عن اليتيم بنجاح.');
    }

    public function update(UpdateGuardianRequest $request, Orphan $orphan, Guardian $guardian): RedirectResponse
    {
        abort_if($guardian->orphan_id !== $orphan->id, 404);

        $updateData = Arr::only($request->validated(), [
            'full_name',
            'relationship',
            'national_id',
            'phone',
            'address',
            'notes',
        ]);
        $auditKeys = array_keys($updateData);

        DB::transaction(function () use ($guardian, $updateData, $auditKeys, $request): void {
            $locked = Guardian::query()
                ->whereKey($guardian->id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldValues = $locked->only($auditKeys);

            $locked->fill($updateData)->save();

            AuditLogger::log(
                action: 'guardian.updated',
                entityType: 'guardian',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: $locked->only($auditKeys),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم تحديث بيانات المسؤول بنجاح.');
    }
}
