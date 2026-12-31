<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Tests\TestCase;

class RbacAndAuditTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $code, array $permissions = ['view'], bool $isActive = true): User
    {
        $role = Role::firstOrCreate(
            ['code' => $code],
            [
                'name' => $code,
                'permissions' => $permissions,
                'is_system' => in_array($code, ['system_admin', 'management_auditor'], true),
            ],
        );

        return User::factory()->create([
            'role_id' => $role->id,
            'is_active' => $isActive,
        ]);
    }

    public function test_admin_routes_redirect_guests_to_login(): void
    {
        foreach (['/users', '/roles', '/settings', '/audit-logs'] as $uri) {
            $this->get($uri)->assertRedirect('/login');
        }
    }

    public function test_non_admin_users_including_management_auditor_receive_403_on_admin_routes(): void
    {
        $auditor = $this->createUserWithRole('management_auditor', ['view', 'approve', 'reverse', 'print', 'export']);
        $cashier = $this->createUserWithRole('cashier', ['view', 'create', 'print']);

        foreach ([$auditor, $cashier] as $user) {
            $this->actingAs($user);
            foreach (['/users', '/roles', '/settings', '/audit-logs'] as $uri) {
                $this->get($uri)->assertForbidden();
            }
        }
    }

    public function test_system_admin_can_access_admin_routes(): void
    {
        $admin = $this->createUserWithRole('system_admin', ['*']);
        $this->actingAs($admin);

        foreach (['/users', '/roles', '/settings', '/audit-logs'] as $uri) {
            $this->get($uri)->assertOk();
        }
    }

    public function test_inactive_user_mid_session_is_logged_out_invalidated_and_redirected_to_login(): void
    {
        $admin = $this->createUserWithRole('system_admin', ['*'], true);
        $this->actingAs($admin);
        $tokenBefore = session()->token();

        $admin->forceFill(['is_active' => false])->save();

        $response = $this->get('/dashboard');

        $response->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNotSame($tokenBefore, session()->token());

        // /login must remain accessible with no redirect loop
        $this->get('/login')->assertOk();
    }

    public function test_user_has_role_and_has_permission_reject_inactive_users_and_load_role(): void
    {
        $admin = $this->createUserWithRole('system_admin', ['*'], true);
        $cashier = $this->createUserWithRole('cashier', ['view', 'create'], true);
        $inactive = $this->createUserWithRole('system_admin', ['*'], false);

        // Fresh instances without eager-loaded role relation
        $freshAdmin = User::findOrFail($admin->id);
        $freshCashier = User::findOrFail($cashier->id);
        $freshInactive = User::findOrFail($inactive->id);

        $this->assertTrue($freshAdmin->hasRole('system_admin'));
        $this->assertTrue($freshAdmin->hasRole('cashier', 'system_admin'));
        $this->assertFalse($freshAdmin->hasRole('cashier'));
        $this->assertTrue($freshAdmin->hasPermission('export'));

        $this->assertTrue($freshCashier->hasRole('cashier'));
        $this->assertTrue($freshCashier->hasPermission('create'));
        $this->assertFalse($freshCashier->hasPermission('approve'));

        $this->assertFalse($freshInactive->hasRole('system_admin'));
        $this->assertFalse($freshInactive->hasPermission('view'));
    }

    public function test_audit_logger_sanitizes_secrets_recursively_and_case_insensitively(): void
    {
        $admin = $this->createUserWithRole('system_admin', ['*']);

        $log = AuditLogger::log(
            action: 'user.updated',
            entityType: 'user',
            entityId: $admin->id,
            oldValues: [
                'name' => 'Old Name',
                'password' => 'old-secret',
                'nested' => [
                    'PASSWORD_CONFIRMATION' => 'old-confirm',
                    'Current_Password' => 'old-current',
                    'keep' => 'safe-value',
                ],
            ],
            newValues: [
                'name' => 'New Name',
                'remember_token' => 'rem-123',
                'Token' => 'tok-123',
                'secret' => 'sec-123',
                'api_key' => 'key-123',
                'Authorization' => 'Bearer xyz',
            ],
            reason: 'Role update',
            userId: $admin->id,
            ipAddress: '127.0.0.1',
        );

        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('127.0.0.1', $log->ip_address);
        $this->assertSame('Old Name', $log->old_values['name']);
        $this->assertSame('safe-value', $log->old_values['nested']['keep']);

        $this->assertArrayNotHasKey('password', $log->old_values);
        $this->assertArrayNotHasKey('PASSWORD_CONFIRMATION', $log->old_values['nested']);
        $this->assertArrayNotHasKey('Current_Password', $log->old_values['nested']);
        $this->assertArrayNotHasKey('remember_token', $log->new_values);
        $this->assertArrayNotHasKey('Token', $log->new_values);
        $this->assertArrayNotHasKey('secret', $log->new_values);
        $this->assertArrayNotHasKey('api_key', $log->new_values);
        $this->assertArrayNotHasKey('Authorization', $log->new_values);
    }

    public function test_audit_logger_supports_nullable_user_id_and_nullable_values(): void
    {
        $log = AuditLogger::log(
            action: 'system.job_ran',
            entityType: 'system',
            entityId: null,
            oldValues: null,
            newValues: null,
            reason: 'Scheduled run',
            userId: null,
            ipAddress: null,
        );

        $this->assertNull($log->user_id);
        $this->assertNull($log->old_values);
        $this->assertNull($log->new_values);
        $this->assertDatabaseHas('audit_logs', [
            'id' => $log->id,
            'action' => 'system.job_ran',
            'user_id' => null,
        ]);
    }

    public function test_audit_log_model_is_append_only(): void
    {
        $this->assertNull(AuditLog::UPDATED_AT);

        $log = AuditLogger::log('setting.updated', 'system_setting', 1, ['v' => 1], ['v' => 2]);

        try {
            $log->update(['reason' => 'tampered']);
            $this->fail('Expected LogicException on AuditLog update.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_policies_enforce_system_admin_and_protect_system_roles(): void
    {
        $admin = $this->createUserWithRole('system_admin', ['*']);
        $auditor = $this->createUserWithRole('management_auditor', ['view', 'approve', 'export']);
        $systemRole = Role::where('code', 'system_admin')->firstOrFail();
        $customRole = Role::factory()->create(['code' => 'custom_role', 'is_system' => false]);
        $setting = SystemSetting::create(['key' => 'test_k', 'value' => 'v']);
        $method = PaymentMethod::create(['name' => 'تحويل تجريبي', 'is_active' => true]);
        $auditLog = AuditLogger::log('test', 'system');

        $this->assertTrue(Gate::forUser($admin)->allows('viewAny', User::class));
        $this->assertTrue(Gate::forUser($admin)->allows('viewAny', Role::class));
        $this->assertTrue(Gate::forUser($admin)->allows('viewAny', SystemSetting::class));
        $this->assertTrue(Gate::forUser($admin)->allows('viewAny', PaymentMethod::class));
        $this->assertTrue(Gate::forUser($admin)->allows('viewAny', AuditLog::class));

        $this->assertFalse(Gate::forUser($auditor)->allows('viewAny', User::class));
        $this->assertFalse(Gate::forUser($auditor)->allows('viewAny', Role::class));
        $this->assertFalse(Gate::forUser($auditor)->allows('viewAny', SystemSetting::class));
        $this->assertFalse(Gate::forUser($auditor)->allows('viewAny', PaymentMethod::class));
        $this->assertFalse(Gate::forUser($auditor)->allows('viewAny', AuditLog::class));

        $this->assertFalse(Gate::forUser($admin)->allows('delete', $systemRole));
        $this->assertTrue(Gate::forUser($admin)->allows('delete', $customRole));
        $this->assertFalse(Gate::forUser($admin)->allows('update', $auditLog));
        $this->assertFalse(Gate::forUser($admin)->allows('delete', $auditLog));
        $this->assertTrue(Gate::forUser($admin)->allows('update', $setting));
        $this->assertTrue(Gate::forUser($admin)->allows('update', $method));
    }
}
