<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Orphan;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrphansCrudTest extends TestCase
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

    public function test_registrar_can_create_and_update_orphan_with_immutable_code_and_no_delete_route(): void
    {
        $registrar = $this->userWithRole('orphan_registrar');
        $family = Family::factory()->create();
        $this->actingAs($registrar);

        // Cannot pass client orphan_code or benefit_status=terminated on store
        $this->post('/orphans', [
            'family_id' => $family->id,
            'orphan_code' => 'ORP-9999',
            'orphan_type' => 'both_parents_deceased',
            'full_name' => 'محاولة',
            'gender' => 'male',
            'birth_date' => '2018-01-01',
            'benefit_start_date' => '2026-01-01',
            'benefit_status' => 'terminated',
        ])->assertSessionHasErrors(['orphan_code', 'orphan_type', 'benefit_status']);

        $this->post('/orphans', [
            'family_id' => $family->id,
            'legacy_serial' => 456,
            'full_name' => 'يوسف خالد',
            'national_id' => '112233445566',
            'is_foreign' => true,
            'gender' => 'male',
            'birth_date' => now()->subYears(8)->subDays(10)->format('Y-m-d'),
            'birth_order' => 2,
            'benefit_start_date' => '2026-01-01',
        ])->assertRedirect();

        $orphan = Orphan::where('full_name', 'يوسف خالد')->firstOrFail();
        $this->assertMatchesRegularExpression('/^ORP-\d{4,}$/', $orphan->orphan_code);
        $this->assertSame(8, $orphan->age);
        $this->assertDatabaseHas('audit_logs', ['action' => 'orphan.created', 'entity_id' => $orphan->id]);

        // Cannot update orphan_code, orphan_type, or set benefit_status=terminated via ordinary update
        $this->patch("/orphans/{$orphan->id}", [
            'family_id' => $family->id,
            'orphan_code' => 'ORP-8888',
            'orphan_type' => 'both_parents_deceased',
            'full_name' => 'يوسف خالد',
            'gender' => 'male',
            'birth_date' => $orphan->birth_date->format('Y-m-d'),
            'benefit_start_date' => '2026-01-01',
            'benefit_status' => 'terminated',
        ])->assertSessionHasErrors(['orphan_code', 'orphan_type', 'benefit_status']);

        $this->patch("/orphans/{$orphan->id}", [
            'family_id' => $family->id,
            'full_name' => 'يوسف خالد المحدّث',
            'gender' => 'male',
            'birth_date' => $orphan->birth_date->format('Y-m-d'),
            'benefit_start_date' => '2026-01-01',
            'benefit_status' => 'paused',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('paused', $orphan->fresh()->benefit_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'orphan.updated', 'entity_id' => $orphan->id]);

        $this->delete("/orphans/{$orphan->id}")->assertStatus(405);
    }

    public function test_rich_search_across_orphan_family_and_guardian_fields_respects_filters(): void
    {
        $registrar = $this->userWithRole('orphan_registrar');
        $this->actingAs($registrar);

        $family = Family::factory()->create([
            'family_name' => 'أسرة الهدى',
            'family_book_number' => 'FB-9001',
            'deceased_father_name' => 'عمر المختار',
            'mother_name' => 'فاطمة سالم',
            'orphan_type' => 'both_parents_deceased',
            'primary_phone' => '0919998888',
            'area' => 'سبها',
            'notes' => 'ملاحظة سرية جداً',
        ]);
        $target = Orphan::factory()->create([
            'family_id' => $family->id,
            'full_name' => 'زياد عمر',
            'legacy_serial' => 777,
            'national_id' => '998877665544',
            'benefit_status' => 'active',
        ]);
        Guardian::factory()->create([
            'orphan_id' => $target->id,
            'full_name' => 'خليفة المسؤول',
            'phone' => '0941234567',
            'is_current' => true,
        ]);

        $terminatedFamily = Family::factory()->create(['deceased_father_name' => 'عمر المختار']);
        Orphan::factory()->create([
            'family_id' => $terminatedFamily->id,
            'benefit_status' => 'terminated',
        ]);

        foreach (['زياد عمر', $target->orphan_code, '998877665544', '777', 'FB-9001', 'عمر المختار', 'فاطمة سالم', '0919998888', 'أسرة الهدى', 'سبها', 'خليفة المسؤول', '0941234567'] as $term) {
            $this->get('/orphans?benefit_status=active&search='.urlencode($term))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Orphans/Index', false)
                    ->has('orphans.data', 1)
                    ->where('orphans.data.0.id', $target->id)
                    ->missing('orphans.data.0.family.notes')
                );
        }
    }

    public function test_show_protects_family_notes_and_computes_dynamic_age(): void
    {
        $auditor = $this->userWithRole('management_auditor');
        $registrar = $this->userWithRole('orphan_registrar');

        $family = Family::factory()->create(['notes' => 'ملاحظة أسرة سرية']);
        $orphan = Orphan::factory()->create([
            'family_id' => $family->id,
            'birth_date' => now()->subYears(12)->subDays(2)->format('Y-m-d'),
        ]);
        Guardian::factory()->historical()->create(['orphan_id' => $orphan->id]);
        Guardian::factory()->create(['orphan_id' => $orphan->id, 'is_current' => true]);

        $this->actingAs($auditor)
            ->get("/orphans/{$orphan->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orphans/Show', false)
                ->where('orphan.age', 12)
                ->where('orphan.remaining_balance', '0.00')
                ->has('orphan.guardians', 2)
                ->missing('orphan.family.notes')
                ->where('canViewFamilyNotes', false)
                ->where('canTerminateBenefit', false)
            );

        $this->actingAs($registrar)
            ->get("/orphans/{$orphan->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orphans/Show', false)
                ->where('orphan.family.notes', 'ملاحظة أسرة سرية')
                ->where('canViewFamilyNotes', true)
                ->where('canTerminateBenefit', true)
            );
    }

    public function test_benefit_termination_is_non_destructive_prevents_duplicates_and_logs_audit(): void
    {
        $registrar = $this->userWithRole('orphan_registrar');
        $auditor = $this->userWithRole('management_auditor');
        $cashier = $this->userWithRole('cashier');

        $orphan = Orphan::factory()->create(['benefit_status' => 'active']);
        $guardian = Guardian::factory()->create(['orphan_id' => $orphan->id, 'is_current' => true]);

        // Unauthorized roles denied
        $this->actingAs($auditor)
            ->post("/orphans/{$orphan->id}/terminate-benefit", [
                'benefit_end_date' => '2026-12-31',
                'benefit_end_reason' => 'سبب تجريبي',
            ])->assertForbidden();
        $this->actingAs($cashier)->get('/orphans')->assertForbidden();

        // Authorized termination
        $this->actingAs($registrar)
            ->post("/orphans/{$orphan->id}/terminate-benefit", [
                'benefit_end_date' => '2026-12-31',
                'benefit_end_reason' => 'بلوغ السن القانوني',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $orphan->refresh();
        $this->assertSame('terminated', $orphan->benefit_status);
        $this->assertSame('2026-12-31', $orphan->benefit_end_date->format('Y-m-d'));
        $this->assertSame('بلوغ السن القانوني', $orphan->benefit_end_reason);
        $this->assertTrue($guardian->fresh()->is_current);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'orphan.benefit_terminated',
            'entity_id' => $orphan->id,
        ]);

        // Duplicate termination rejected cleanly
        $this->actingAs($registrar)
            ->post("/orphans/{$orphan->id}/terminate-benefit", [
                'benefit_end_date' => '2026-12-31',
                'benefit_end_reason' => 'محاولة تكرار',
            ])
            ->assertSessionHasErrors('benefit_status');

        $this->assertSame(1, AuditLog::where('action', 'orphan.benefit_terminated')->count());
    }

    public function test_terminated_orphan_cannot_be_reactivated_via_ordinary_update_but_allows_other_fields(): void
    {
        $registrar = $this->userWithRole('orphan_registrar');
        $orphan = Orphan::factory()->create([
            'benefit_status' => 'terminated',
            'benefit_end_date' => '2026-12-31',
            'benefit_end_reason' => 'بلوغ السن القانوني',
        ]);
        $this->actingAs($registrar);

        // Reactivating via ordinary PATCH must be rejected
        $this->patch("/orphans/{$orphan->id}", [
            'family_id' => $orphan->family_id,
            'full_name' => $orphan->full_name,
            'gender' => $orphan->gender,
            'birth_date' => $orphan->birth_date->format('Y-m-d'),
            'benefit_start_date' => $orphan->benefit_start_date->format('Y-m-d'),
            'benefit_status' => 'active',
        ])->assertSessionHasErrors('benefit_status');

        $this->assertSame('terminated', $orphan->fresh()->benefit_status);

        // Legitimate update without benefit_status must still succeed and keep terminated
        $this->patch("/orphans/{$orphan->id}", [
            'family_id' => $orphan->family_id,
            'full_name' => 'اسم محدّث بعد الإنهاء',
            'gender' => $orphan->gender,
            'birth_date' => $orphan->birth_date->format('Y-m-d'),
            'benefit_start_date' => $orphan->benefit_start_date->format('Y-m-d'),
        ])->assertRedirect()->assertSessionHas('success');

        $orphan->refresh();
        $this->assertSame('terminated', $orphan->benefit_status);
        $this->assertSame('اسم محدّث بعد الإنهاء', $orphan->full_name);
    }
}
