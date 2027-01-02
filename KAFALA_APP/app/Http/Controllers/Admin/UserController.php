<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\Role;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $users = User::query()
            ->with('role:id,code,name')
            ->select(['id', 'role_id', 'name', 'username', 'email', 'phone', 'is_active', 'last_login_at', 'created_at'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $roles = Role::query()
            ->select(['id', 'code', 'name'])
            ->orderBy('name')
            ->limit(100)
            ->get();

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'roles' => $roles,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $request) {
            $user = User::create([
                'role_id' => $validated['role_id'],
                'name' => $validated['name'],
                'username' => $validated['username'] ?? null,
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'phone' => $validated['phone'] ?? null,
                'is_active' => $validated['is_active'],
            ]);

            AuditLogger::log(
                action: 'user.created',
                entityType: 'user',
                entityId: $user->id,
                oldValues: null,
                newValues: $user->only(['id', 'role_id', 'name', 'username', 'email', 'phone', 'is_active']),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم إنشاء المستخدم بنجاح.');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $validated = $request->validated();
        $actor = $request->user();

        if ($actor !== null && $actor->id === $user->id) {
            if (! $validated['is_active']) {
                throw ValidationException::withMessages([
                    'is_active' => 'لا يمكنك تعطيل حسابك الحالي.',
                ]);
            }

            $adminRoleId = Role::where('code', 'system_admin')->value('id');
            if ($adminRoleId !== null && (int) $validated['role_id'] !== (int) $adminRoleId) {
                throw ValidationException::withMessages([
                    'role_id' => 'لا يمكنك تغيير دورك بعيداً عن مدير النظام.',
                ]);
            }
        }

        DB::transaction(function () use ($validated, $user, $actor, $request) {
            $oldValues = $user->only(['id', 'role_id', 'name', 'username', 'email', 'phone', 'is_active']);

            $updates = [
                'role_id' => $validated['role_id'],
                'name' => $validated['name'],
                'username' => $validated['username'] ?? null,
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'is_active' => $validated['is_active'],
            ];

            if (! empty($validated['password'])) {
                $updates['password'] = Hash::make($validated['password']);
            }

            $user->fill($updates)->save();

            AuditLogger::log(
                action: 'user.updated',
                entityType: 'user',
                entityId: $user->id,
                oldValues: $oldValues,
                newValues: $user->only(['id', 'role_id', 'name', 'username', 'email', 'phone', 'is_active']),
                userId: $actor?->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم تحديث بيانات المستخدم بنجاح.');
    }
}
