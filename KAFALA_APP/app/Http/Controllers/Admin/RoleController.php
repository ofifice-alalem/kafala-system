<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreRoleRequest;
use App\Http\Requests\Admin\UpdateRoleRequest;
use App\Models\Role;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function index(): Response
    {
        $roles = Role::query()
            ->withCount('users')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'code', 'name', 'description', 'permissions', 'is_system', 'created_at']);

        return Inertia::render('Admin/Roles/Index', [
            'roles' => $roles,
            'availablePermissions' => StoreRoleRequest::ALLOWED_PERMISSIONS,
        ]);
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $request) {
            $role = Role::create([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'permissions' => array_values($validated['permissions']),
                'is_system' => false,
            ]);

            AuditLogger::log(
                action: 'role.created',
                entityType: 'role',
                entityId: $role->id,
                oldValues: null,
                newValues: $role->only(['id', 'code', 'name', 'description', 'permissions', 'is_system']),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم إنشاء الدور بنجاح.');
    }

    public function update(UpdateRoleRequest $request, Role $role): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $role, $request) {
            $oldValues = $role->only(['id', 'code', 'name', 'description', 'permissions', 'is_system']);

            $role->fill([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'permissions' => array_values($validated['permissions']),
            ])->save();

            AuditLogger::log(
                action: 'role.updated',
                entityType: 'role',
                entityId: $role->id,
                oldValues: $oldValues,
                newValues: $role->only(['id', 'code', 'name', 'description', 'permissions', 'is_system']),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم تحديث الدور بنجاح.');
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        Gate::authorize('delete', $role);

        if ($role->users()->exists()) {
            return back()->with('error', 'لا يمكن حذف الدور لأنه مرتبط بمستخدمين حاليين.');
        }

        DB::transaction(function () use ($role, $request) {
            $oldValues = $role->only(['id', 'code', 'name', 'description', 'permissions', 'is_system']);
            $roleId = $role->id;
            $role->delete();

            AuditLogger::log(
                action: 'role.deleted',
                entityType: 'role',
                entityId: $roleId,
                oldValues: $oldValues,
                newValues: null,
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم حذف الدور بنجاح.');
    }
}
