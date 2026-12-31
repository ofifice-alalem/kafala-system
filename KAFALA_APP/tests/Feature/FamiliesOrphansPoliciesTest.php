<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Guardian;
use App\Models\Orphan;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class FamiliesOrphansPoliciesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function userWithRole(string $code, bool $isActive = true): User
    {
        $role = Role::where('code', $code)->firstOrFail();

        return User::factory()->create([
            'role_id' => $role->id,
            'is_active' => $isActive,
        ]);
    }

    public function test_role_seeder_includes_phase_01_keys_and_preserves_generic_keys(): void
    {
        $registrar = Role::where('code', 'orphan_registrar')->firstOrFail();
        $auditor = Role::where('code', 'management_auditor')->firstOrFail();

        foreach ([
            'view', 'create', 'update', 'print',
            'families.view', 'families.create', 'families.update',
            'orphans.view', 'orphans.create', 'orphans.update', 'orphans.terminate_benefit',
            'guardians.view', 'guardians.create', 'guardians.update',
        ] as $key) {
            $this->assertContains($key, $registrar->permissions);
        }

        foreach (['view', 'approve', 'reverse', 'print', 'export', 'families.view', 'orphans.view', 'guardians.view'] as $key) {
            $this->assertContains($key, $auditor->permissions);
        }
        $this->assertNotContains('families.update', $auditor->permissions);
        $this->assertNotContains('orphans.terminate_benefit', $auditor->permissions);
    }

    public function test_policies_enforce_phase_01_permissions_and_deny_hard_delete(): void
    {
        $admin = $this->userWithRole('system_admin');
        $registrar = $this->userWithRole('orphan_registrar');
        $auditor = $this->userWithRole('management_auditor');
        $cashier = $this->userWithRole('cashier');

        $family = Family::factory()->create();
        $orphan = Orphan::factory()->create(['family_id' => $family->id]);
        $guardian = Guardian::factory()->create(['orphan_id' => $orphan->id]);

        // system_admin & orphan_registrar: full non-destructive access
        foreach ([$admin, $registrar] as $allowed) {
            $this->assertTrue(Gate::forUser($allowed)->allows('viewAny', Family::class));
            $this->assertTrue(Gate::forUser($allowed)->allows('create', Family::class));
            $this->assertTrue(Gate::forUser($allowed)->allows('update', $family));
            $this->assertTrue(Gate::forUser($allowed)->allows('viewNotes', $family));
            $this->assertTrue(Gate::forUser($allowed)->allows('updateNotes', $family));
            $this->assertFalse(Gate::forUser($allowed)->allows('delete', $family));

            $this->assertTrue(Gate::forUser($allowed)->allows('viewAny', Orphan::class));
            $this->assertTrue(Gate::forUser($allowed)->allows('create', Orphan::class));
            $this->assertTrue(Gate::forUser($allowed)->allows('update', $orphan));
            $this->assertTrue(Gate::forUser($allowed)->allows('terminateBenefit', $orphan));
            $this->assertFalse(Gate::forUser($allowed)->allows('delete', $orphan));

            $this->assertTrue(Gate::forUser($allowed)->allows('viewAny', Guardian::class));
            $this->assertTrue(Gate::forUser($allowed)->allows('create', Guardian::class));
            $this->assertTrue(Gate::forUser($allowed)->allows('update', $guardian));
            $this->assertFalse(Gate::forUser($allowed)->allows('delete', $guardian));
        }

        // management_auditor: read-only, NO notes access, NO writes
        $this->assertTrue(Gate::forUser($auditor)->allows('viewAny', Family::class));
        $this->assertTrue(Gate::forUser($auditor)->allows('view', $family));
        $this->assertFalse(Gate::forUser($auditor)->allows('create', Family::class));
        $this->assertFalse(Gate::forUser($auditor)->allows('update', $family));
        $this->assertFalse(Gate::forUser($auditor)->allows('viewNotes', $family));
        $this->assertFalse(Gate::forUser($auditor)->allows('updateNotes', $family));
        $this->assertFalse(Gate::forUser($auditor)->allows('terminateBenefit', $orphan));
        $this->assertTrue(Gate::forUser($auditor)->allows('viewAny', Orphan::class));
        $this->assertTrue(Gate::forUser($auditor)->allows('viewAny', Guardian::class));

        // cashier: denied everything in Phase 01
        $this->assertFalse(Gate::forUser($cashier)->allows('viewAny', Family::class));
        $this->assertFalse(Gate::forUser($cashier)->allows('viewNotes', $family));
        $this->assertFalse(Gate::forUser($cashier)->allows('viewAny', Orphan::class));
        $this->assertFalse(Gate::forUser($cashier)->allows('viewAny', Guardian::class));
    }
}
