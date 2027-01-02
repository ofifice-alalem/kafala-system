<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\Orphan;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class GuardiansHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function userWithRole(string $code): User
    {
        $role = Role::where('code', $code)->firstOrFail();

        return User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
    }

    public function test_assign_and_replace_guardian_preserves_history_and_non_overlapping_dates(): void
    {
        $registrar = $this->userWithRole('orphan_registrar');
        $orphan = Orphan::factory()->create();
        $this->actingAs($registrar);

        // Initial assignment
        $this->post("/orphans/{$orphan->id}/guardians", [
            'full_name' => 'الأم الأولى',
            'relationship' => 'mother',
            'phone' => '0911111111',
            'effective_from' => '2026-01-01',
        ])->assertRedirect()->assertSessionHas('success');

        $first = Guardian::where('orphan_id', $orphan->id)->firstOrFail();
        $this->assertTrue($first->is_current);
        $this->assertNull($first->effective_to);
        $this->assertDatabaseHas('audit_logs', ['action' => 'guardian.assigned', 'entity_id' => $first->id]);

        // Replacement with later date -> previous closes at newFrom - 1 day (2026-05-31)
        $this->post("/orphans/{$orphan->id}/guardians", [
            'full_name' => 'العم البديل',
            'relationship' => 'uncle',
            'phone' => '0922222222',
            'effective_from' => '2026-06-01',
            'notes' => 'سفر الأم',
        ])->assertRedirect()->assertSessionHas('success');

        $first->refresh();
        $this->assertFalse($first->is_current);
        $this->assertSame('2026-05-31', $first->effective_to->format('Y-m-d'));

        $second = Guardian::where('orphan_id', $orphan->id)->where('is_current', true)->firstOrFail();
        $this->assertSame('العم البديل', $second->full_name);
        $this->assertSame('2026-06-01', $second->effective_from->format('Y-m-d'));
        $this->assertNull($second->effective_to);

        $this->assertDatabaseHas('audit_logs', ['action' => 'guardian.closed', 'entity_id' => $first->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'guardian.replaced', 'entity_id' => $second->id]);
        $this->assertSame(1, Guardian::where('orphan_id', $orphan->id)->where('is_current', true)->count());

        // Same-day replacement -> effective_to equals newFrom (never < effective_from)
        $this->post("/orphans/{$orphan->id}/guardians", [
            'full_name' => 'الجد الثالث',
            'relationship' => 'grandparent',
            'effective_from' => '2026-06-01',
        ])->assertRedirect()->assertSessionHas('success');

        $second->refresh();
        $this->assertFalse($second->is_current);
        $this->assertSame('2026-06-01', $second->effective_to->format('Y-m-d'));
    }

    public function test_rejects_new_guardian_effective_from_earlier_than_current(): void
    {
        $registrar = $this->userWithRole('orphan_registrar');
        $orphan = Orphan::factory()->create();
        $current = Guardian::factory()->create([
            'orphan_id' => $orphan->id,
            'effective_from' => '2026-05-01',
            'is_current' => true,
        ]);
        $this->actingAs($registrar);

        $this->post("/orphans/{$orphan->id}/guardians", [
            'full_name' => 'مسؤول بتاريخ أقدم',
            'relationship' => 'uncle',
            'effective_from' => '2026-04-15',
        ])->assertSessionHasErrors('effective_from');

        $this->assertTrue($current->fresh()->is_current);
        $this->assertSame(1, Guardian::where('orphan_id', $orphan->id)->count());
        $this->assertSame(0, AuditLog::where('entity_type', 'guardian')->count());
    }

    public function test_update_prohibits_protected_fields_enforces_scope_and_no_delete_route(): void
    {
        $registrar = $this->userWithRole('orphan_registrar');
        $orphan = Orphan::factory()->create();
        $otherOrphan = Orphan::factory()->create();
        $guardian = Guardian::factory()->create([
            'orphan_id' => $orphan->id,
            'full_name' => 'مسؤول حالي',
            'relationship' => 'mother',
            'is_current' => true,
            'effective_from' => '2026-01-01',
        ]);
        $this->actingAs($registrar);

        // Protected fields prohibited on store
        $this->post("/orphans/{$orphan->id}/guardians", [
            'orphan_id' => $otherOrphan->id,
            'is_current' => false,
            'effective_to' => '2026-02-01',
            'full_name' => 'محاولة',
            'relationship' => 'uncle',
            'effective_from' => '2026-03-01',
        ])->assertSessionHasErrors(['orphan_id', 'is_current', 'effective_to']);

        // Protected fields prohibited on update
        $this->patch("/orphans/{$orphan->id}/guardians/{$guardian->id}", [
            'orphan_id' => $otherOrphan->id,
            'is_current' => false,
            'effective_from' => '2025-01-01',
            'effective_to' => '2026-02-01',
            'full_name' => 'محاولة',
            'relationship' => 'mother',
        ])->assertSessionHasErrors(['orphan_id', 'is_current', 'effective_from', 'effective_to']);

        // Mismatched orphan/guardian returns 404 via scopeBindings()
        $this->patch("/orphans/{$otherOrphan->id}/guardians/{$guardian->id}", [
            'full_name' => 'محاولة ربط خاطئ',
            'relationship' => 'mother',
        ])->assertNotFound();

        // Legitimate metadata update succeeds and logs guardian.updated
        $this->patch("/orphans/{$orphan->id}/guardians/{$guardian->id}", [
            'full_name' => 'مسؤول محدّث',
            'relationship' => 'mother',
            'phone' => '0955555555',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('مسؤول محدّث', $guardian->fresh()->full_name);
        $this->assertTrue($guardian->fresh()->is_current);
        $this->assertDatabaseHas('audit_logs', ['action' => 'guardian.updated', 'entity_id' => $guardian->id]);

        // No DELETE route exists
        $this->delete("/orphans/{$orphan->id}/guardians/{$guardian->id}")->assertStatus(405);
    }

    public function test_index_returns_history_without_family_notes_and_enforces_rbac(): void
    {
        $auditor = $this->userWithRole('management_auditor');
        $cashier = $this->userWithRole('cashier');
        $orphan = Orphan::factory()->create();
        Guardian::factory()->historical()->create(['orphan_id' => $orphan->id, 'full_name' => 'سابق']);
        Guardian::factory()->create(['orphan_id' => $orphan->id, 'full_name' => 'حالي', 'is_current' => true]);

        $this->actingAs($auditor)
            ->get("/orphans/{$orphan->id}/guardians")
            ->assertOk()
            ->assertJsonPath('orphan_id', $orphan->id)
            ->assertJsonCount(2, 'guardians')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonMissingPath('family.notes');

        // Verify bounded pagination preserves full history across pages without silent truncation
        $this->actingAs($auditor)
            ->get("/orphans/{$orphan->id}/guardians?per_page=1&page=2")
            ->assertOk()
            ->assertJsonCount(1, 'guardians')
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.total', 2);

        $this->actingAs($auditor)
            ->post("/orphans/{$orphan->id}/guardians", [
                'full_name' => 'ممنوع',
                'relationship' => 'uncle',
                'effective_from' => '2026-08-01',
            ])->assertForbidden();

        $this->actingAs($cashier)->get("/orphans/{$orphan->id}/guardians")->assertForbidden();
    }

    public function test_orphan_show_includes_guardian_address_and_notes_for_lossless_edit(): void
    {
        $registrar = $this->userWithRole('orphan_registrar');
        $orphan = Orphan::factory()->create();
        $guardian = Guardian::factory()->create([
            'orphan_id' => $orphan->id,
            'full_name' => 'العم سالم',
            'relationship' => 'uncle',
            'address' => 'طرابلس - الأندلس',
            'notes' => 'وصي معتمد بالمحكمة',
            'is_current' => true,
            'effective_from' => '2026-01-01',
        ]);

        $this->actingAs($registrar)
            ->get("/orphans/{$orphan->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Orphans/Show')
                ->where('orphan.current_guardian.address', 'طرابلس - الأندلس')
                ->where('orphan.current_guardian.notes', 'وصي معتمد بالمحكمة')
                ->where('orphan.guardians.0.address', 'طرابلس - الأندلس')
                ->where('orphan.guardians.0.notes', 'وصي معتمد بالمحكمة')
            );
    }
}
