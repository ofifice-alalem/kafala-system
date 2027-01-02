<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminPagesTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        $role = Role::firstOrCreate(
            ['code' => 'system_admin'],
            [
                'name' => 'مدير النظام',
                'permissions' => ['*'],
                'is_system' => true,
            ],
        );

        return User::factory()->create([
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }

    public function test_users_index_paginates_searches_and_never_exposes_secrets(): void
    {
        $admin = $this->createAdmin();
        $this->actingAs($admin);

        User::factory()->create([
            'role_id' => $admin->role_id,
            'name' => 'محمود الباحث',
            'email' => 'mahmoud@example.com',
        ]);

        $this->get('/users?search=mahmoud')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Index')
                ->has('users.data', 1)
                ->where('users.data.0.email', 'mahmoud@example.com')
                ->missing('users.data.0.password')
                ->missing('users.data.0.remember_token')
            );
    }

    public function test_admin_can_create_and_update_user_with_audit_logs(): void
    {
        $admin = $this->createAdmin();
        $cashierRole = Role::factory()->create(['code' => 'cashier', 'permissions' => ['view', 'create']]);
        $this->actingAs($admin);

        $this->post('/users', [
            'role_id' => $cashierRole->id,
            'name' => 'أمين صندوق جديد',
            'username' => 'cashier_new',
            'email' => 'cashier@example.com',
            'password' => 'StrongPass123!',
            'phone' => '0911111111',
            'is_active' => true,
        ])->assertRedirect();

        $created = User::where('email', 'cashier@example.com')->firstOrFail();

        $createLog = AuditLog::where('action', 'user.created')->where('entity_id', $created->id)->firstOrFail();
        $this->assertArrayNotHasKey('password', $createLog->new_values);

        $this->patch("/users/{$created->id}", [
            'role_id' => $cashierRole->id,
            'name' => 'أمين صندوق محدّث',
            'username' => 'cashier_new',
            'email' => 'cashier@example.com',
            'password' => '',
            'phone' => '0922222222',
            'is_active' => false,
        ])->assertRedirect();

        $this->assertFalse($created->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.updated', 'entity_id' => $created->id]);
    }

    public function test_admin_cannot_self_deactivate_or_self_demote(): void
    {
        $admin = $this->createAdmin();
        $otherRole = Role::factory()->create(['code' => 'cashier', 'permissions' => ['view']]);
        $this->actingAs($admin);

        $this->patch("/users/{$admin->id}", [
            'role_id' => $admin->role_id,
            'name' => $admin->name,
            'email' => $admin->email,
            'is_active' => false,
        ])->assertSessionHasErrors('is_active');
        $this->assertTrue($admin->fresh()->is_active);

        $this->patch("/users/{$admin->id}", [
            'role_id' => $otherRole->id,
            'name' => $admin->name,
            'email' => $admin->email,
            'is_active' => true,
        ])->assertSessionHasErrors('role_id');
        $this->assertSame($admin->role_id, $admin->fresh()->role_id);
    }

    public function test_role_validation_enforces_allowlist_and_distinct_permissions(): void
    {
        $admin = $this->createAdmin();
        $this->actingAs($admin);

        // Unknown permission rejected
        $this->post('/roles', [
            'code' => 'bad_role',
            'name' => 'دور خاطئ',
            'permissions' => ['view', 'super_hack'],
        ])->assertSessionHasErrors('permissions.1');

        // Duplicate permission rejected
        $this->post('/roles', [
            'code' => 'dup_role',
            'name' => 'دور مكرر',
            'permissions' => ['view', 'view'],
        ])->assertSessionHasErrors('permissions.1');

        $this->assertDatabaseMissing('roles', ['code' => 'bad_role']);
        $this->assertDatabaseMissing('roles', ['code' => 'dup_role']);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_role_validation_accepts_phase_01_permission_keys_and_preserves_generic_keys(): void
    {
        $admin = $this->createAdmin();
        $this->actingAs($admin);

        $phase01Keys = [
            'view',
            'create',
            'update',
            'families.view',
            'families.create',
            'families.update',
            'orphans.view',
            'orphans.create',
            'orphans.update',
            'orphans.terminate_benefit',
            'guardians.view',
            'guardians.create',
            'guardians.update',
        ];

        $this->post('/roles', [
            'code' => 'phase01_registrar',
            'name' => 'مسجل أيتام تجريبي',
            'permissions' => $phase01Keys,
        ])->assertRedirect()->assertSessionHas('success');

        $role = Role::where('code', 'phase01_registrar')->firstOrFail();
        $this->assertSame($phase01Keys, $role->permissions);

        $this->patch("/roles/{$role->id}", [
            'name' => 'مسجل أيتام محدّث',
            'permissions' => ['view', 'families.view', 'orphans.view'],
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(['view', 'families.view', 'orphans.view'], $role->fresh()->permissions);
    }

    public function test_role_deletion_protects_system_roles_and_assigned_custom_roles(): void
    {
        $admin = $this->createAdmin();
        $systemRole = Role::where('code', 'system_admin')->firstOrFail();
        $assignedRole = Role::factory()->create(['code' => 'assigned_custom', 'is_system' => false]);
        User::factory()->create(['role_id' => $assignedRole->id]);
        $freeRole = Role::factory()->create(['code' => 'free_custom', 'is_system' => false]);
        $this->actingAs($admin);

        $this->delete("/roles/{$systemRole->id}")->assertForbidden();

        $this->delete("/roles/{$assignedRole->id}")
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('roles', ['id' => $assignedRole->id]);

        $this->delete("/roles/{$freeRole->id}")
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('roles', ['id' => $freeRole->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.deleted', 'entity_id' => $freeRole->id]);
    }

    public function test_settings_and_payment_methods_validate_and_log_audit_entries(): void
    {
        $admin = $this->createAdmin();
        $monthsSetting = SystemSetting::create([
            'key' => 'alert_months_before',
            'value' => 3,
            'description' => 'أشهر التنبيه',
        ]);
        $currencySetting = SystemSetting::create([
            'key' => 'currency',
            'value' => ['code' => 'LYD', 'symbol' => 'د.ل'],
        ]);
        $this->actingAs($admin);

        $this->get('/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Settings/Index')
                ->has('settings', 2)
                ->has('paymentMethods')
            );

        // Invalid month range rejected
        $this->patch("/settings/{$monthsSetting->id}", ['value' => 25])
            ->assertSessionHasErrors('value');

        $this->patch("/settings/{$monthsSetting->id}", ['value' => 6])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame(6, $monthsSetting->fresh()->value);

        $this->patch("/settings/{$currencySetting->id}", [
            'value' => ['code' => 'USD', 'symbol' => '$'],
        ])->assertRedirect();
        $this->assertSame(['code' => 'USD', 'symbol' => '$'], $currencySetting->fresh()->value);

        $this->post('/payment-methods', ['name' => 'محفظة إلكترونية', 'is_active' => true])
            ->assertRedirect()
            ->assertSessionHas('success');
        $method = PaymentMethod::where('name', 'محفظة إلكترونية')->firstOrFail();

        $this->patch("/payment-methods/{$method->id}", ['name' => 'محفظة رقمية', 'is_active' => false])
            ->assertRedirect();
        $this->assertFalse($method->fresh()->is_active);

        $this->assertDatabaseHas('audit_logs', ['action' => 'setting.updated', 'entity_id' => $monthsSetting->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment_method.created', 'entity_id' => $method->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment_method.updated', 'entity_id' => $method->id]);
    }

    public function test_audit_logs_page_is_read_only_paginated_and_filterable(): void
    {
        $admin = $this->createAdmin();
        $this->actingAs($admin);

        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'role.created',
            'entity_type' => 'role',
            'entity_id' => 1,
        ]);
        AuditLog::create([
            'user_id' => null,
            'action' => 'system.job',
            'entity_type' => 'system',
            'entity_id' => null,
        ]);

        $this->get('/audit-logs?action=role.created&entity_type=role')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/AuditLogs/Index')
                ->has('logs.data', 1)
                ->where('logs.data.0.action', 'role.created')
            );
    }

    public function test_non_admin_cannot_mutate_admin_resources(): void
    {
        $role = Role::factory()->create(['code' => 'cashier', 'permissions' => ['view', 'create', 'update']]);
        $cashier = User::factory()->create(['role_id' => $role->id]);
        $setting = SystemSetting::create(['key' => 'receipt_prefix', 'value' => 'REC']);
        $method = PaymentMethod::create(['name' => 'نقداً', 'is_active' => true]);
        $this->actingAs($cashier);

        $this->post('/users', [])->assertForbidden();
        $this->post('/roles', [])->assertForbidden();
        $this->delete("/roles/{$role->id}")->assertForbidden();
        $this->patch("/settings/{$setting->id}", ['value' => 'X'])->assertForbidden();
        $this->post('/payment-methods', ['name' => 'شيك', 'is_active' => true])->assertForbidden();
        $this->patch("/payment-methods/{$method->id}", ['name' => 'شيك', 'is_active' => false])->assertForbidden();
    }

    public function test_system_admin_role_cannot_remove_wildcard_permission(): void
    {
        $admin = $this->createAdmin();
        $adminRole = $admin->role;
        $this->actingAs($admin);

        $this->patch("/roles/{$adminRole->id}", [
            'name' => $adminRole->name,
            'description' => $adminRole->description,
            'permissions' => ['view'],
        ])->assertSessionHasErrors('permissions');

        $this->assertContains('*', $adminRole->fresh()->permissions);
    }

    public function test_audit_logger_resolves_authenticated_user_with_named_arguments(): void
    {
        $admin = $this->createAdmin();
        $this->actingAs($admin);

        $log = AuditLogger::log(
            action: 'named.arg.test',
            entityType: 'system',
            ipAddress: '127.0.0.1',
        );

        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('127.0.0.1', $log->ip_address);

        $systemLog = AuditLogger::log(
            action: 'system.null.user',
            entityType: 'system',
            userId: null,
            ipAddress: null,
        );

        $this->assertNull($systemLog->user_id);
    }
}
