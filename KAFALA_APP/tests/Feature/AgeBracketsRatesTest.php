<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\SponsorshipRate;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AgeBracketsRatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function userWithPermissions(array $permissions, string $code = 'custom_role'): User
    {
        $role = Role::factory()->create([
            'code' => $code,
            'permissions' => $permissions,
        ]);

        return User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
    }

    public function test_age_bracket_crud_validation_audit_and_no_delete_route(): void
    {
        $manager = $this->userWithPermissions(['age_brackets.view', 'age_brackets.manage'], 'bracket_mgr');
        $viewer = $this->userWithPermissions(['age_brackets.view'], 'bracket_viewer');

        // Viewer cannot create
        $this->actingAs($viewer)->post('/age-brackets', [
            'name' => 'ممنوع',
            'min_age_years' => 0,
            'max_age_years' => 5,
            'gender_scope' => 'all',
            'alert_months_before' => 3,
        ])->assertForbidden();

        // Reject invalid max < min
        $this->actingAs($manager)->post('/age-brackets', [
            'name' => 'خاطئ',
            'min_age_years' => 10,
            'max_age_years' => 5,
            'gender_scope' => 'all',
            'alert_months_before' => 3,
        ])->assertSessionHasErrors(['max_age_years']);

        $this->actingAs($manager)->post('/age-brackets', [
            'name' => '0-6 سنوات',
            'min_age_years' => 0,
            'max_age_years' => 6,
            'gender_scope' => 'all',
            'ends_sponsorship_at_max' => false,
            'alert_months_before' => 3,
            'is_active' => true,
        ])->assertRedirect()->assertSessionHas('success');

        $bracket = AgeBracket::where('name', '0-6 سنوات')->firstOrFail();
        $this->assertDatabaseHas('audit_logs', ['action' => 'age_bracket.created', 'entity_id' => $bracket->id]);

        $this->actingAs($manager)->patch("/age-brackets/{$bracket->id}", [
            'name' => '0-6 (محدّث)',
            'min_age_years' => 0,
            'max_age_years' => 6,
            'gender_scope' => 'male',
            'ends_sponsorship_at_max' => true,
            'alert_months_before' => 4,
            'is_active' => true,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('male', $bracket->fresh()->gender_scope);
        $this->assertTrue($bracket->fresh()->ends_sponsorship_at_max);
        $this->assertDatabaseHas('audit_logs', ['action' => 'age_bracket.updated', 'entity_id' => $bracket->id]);

        // No DELETE route
        $this->actingAs($manager)->delete("/age-brackets/{$bracket->id}")->assertStatus(405);
    }

    public function test_rate_validation_rejects_mismatched_split_and_prohibited_fields(): void
    {
        $manager = $this->userWithPermissions(['rates.view', 'rates.manage'], 'rate_mgr');
        $other = User::factory()->create();
        $bracket = AgeBracket::factory()->create();

        // Mismatched exact decimal split
        $this->actingAs($manager)->post('/sponsorship-rates', [
            'age_bracket_id' => $bracket->id,
            'orphan_share' => '100.01',
            'association_share' => '20.00',
            'total_amount' => '120.00',
            'effective_from' => '2026-01-01',
        ])->assertSessionHasErrors(['total_amount']);

        // Negative amount & prohibited server-controlled fields
        $this->actingAs($manager)->post('/sponsorship-rates', [
            'age_bracket_id' => $bracket->id,
            'orphan_share' => '-10.00',
            'association_share' => '20.00',
            'total_amount' => '10.00',
            'effective_from' => '2026-01-01',
            'effective_to' => '2026-12-31',
            'created_by' => $other->id,
            'last_modified_by' => $other->id,
            'approved_by' => $other->id,
            'approved_at' => now()->toDateTimeString(),
        ])->assertSessionHasErrors([
            'orphan_share',
            'effective_to',
            'created_by',
            'last_modified_by',
            'approved_by',
            'approved_at',
        ]);

        $this->assertDatabaseCount('sponsorship_rates', 0);
    }

    public function test_rate_approval_separation_of_duties_and_effective_period_closing(): void
    {
        $creator = $this->userWithPermissions(['rates.view', 'rates.manage', 'rates.approve'], 'rate_creator');
        $modifier = $this->userWithPermissions(['rates.view', 'rates.manage', 'rates.approve'], 'rate_modifier');
        $approver = $this->userWithPermissions(['rates.view', 'rates.approve'], 'rate_approver');
        $bracket = AgeBracket::factory()->create();

        // Create and approve v1
        $this->actingAs($creator)->post('/sponsorship-rates', [
            'age_bracket_id' => $bracket->id,
            'orphan_share' => '120.00',
            'association_share' => '20.00',
            'total_amount' => '140.00',
            'effective_from' => '2026-01-01',
        ])->assertRedirect();

        $v1 = SponsorshipRate::firstOrFail();
        $this->assertSame($creator->id, $v1->created_by);
        $this->assertSame($creator->id, $v1->last_modified_by);
        $this->assertNull($v1->approved_by);

        // Creator cannot self-approve (B8)
        $this->actingAs($creator)->post("/sponsorship-rates/{$v1->id}/approve")->assertForbidden();
        $this->assertNull($v1->fresh()->approved_by);

        // Another user approves v1
        $this->actingAs($approver)->post("/sponsorship-rates/{$v1->id}/approve")->assertRedirect();
        $v1->refresh();
        $this->assertSame($approver->id, $v1->approved_by);
        $this->assertNotNull($v1->approved_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'rate.approved', 'entity_id' => $v1->id]);

        // Approved financial fields are immutable (HTTP + model guard)
        $this->actingAs($creator)->patch("/sponsorship-rates/{$v1->id}", [
            'age_bracket_id' => $bracket->id,
            'orphan_share' => '130.00',
            'association_share' => '20.00',
            'total_amount' => '150.00',
            'effective_from' => '2026-01-01',
        ])->assertSessionHasErrors(['approved_by']);

        try {
            $v1->update(['created_by' => $approver->id]);
            $this->fail('Expected LogicException for immutable created_by');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        // Create pending v2 — MUST NOT close v1 effective_to
        $this->actingAs($creator)->post('/sponsorship-rates', [
            'age_bracket_id' => $bracket->id,
            'orphan_share' => '145.00',
            'association_share' => '20.00',
            'total_amount' => '165.00',
            'effective_from' => '2026-06-01',
        ])->assertRedirect();

        $v2 = SponsorshipRate::where('id', '!=', $v1->id)->firstOrFail();
        $this->assertNull($v1->fresh()->effective_to);

        // Modifier edits pending v2 -> created_by stays immutable, last_modified_by updates
        $this->actingAs($modifier)->patch("/sponsorship-rates/{$v2->id}", [
            'age_bracket_id' => $bracket->id,
            'orphan_share' => '150.00',
            'association_share' => '20.00',
            'total_amount' => '170.00',
            'effective_from' => '2026-06-01',
        ])->assertRedirect();

        $v2->refresh();
        $this->assertSame($creator->id, $v2->created_by);
        $this->assertSame($modifier->id, $v2->last_modified_by);

        // Both creator AND last modifier are forbidden from approving v2 (B8)
        $this->actingAs($creator)->post("/sponsorship-rates/{$v2->id}/approve")->assertForbidden();
        $this->actingAs($modifier)->post("/sponsorship-rates/{$v2->id}/approve")->assertForbidden();
        $this->assertNull($v1->fresh()->effective_to);

        // Approver approves v2 -> v1 effective_to becomes 2026-05-31 atomically
        $this->actingAs($approver)->post("/sponsorship-rates/{$v2->id}/approve")->assertRedirect();
        $this->assertSame('2026-05-31', $v1->fresh()->effective_to->format('Y-m-d'));
        $this->assertSame($approver->id, $v2->fresh()->approved_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'rate.closed', 'entity_id' => $v1->id]);

        // No DELETE route
        $this->actingAs($approver)->delete("/sponsorship-rates/{$v2->id}")->assertStatus(405);
    }

    public function test_approval_rejects_non_increasing_effective_from_and_preserves_prior_rate(): void
    {
        $creator = $this->userWithPermissions(['rates.view', 'rates.manage'], 'c_role');
        $approver = $this->userWithPermissions(['rates.view', 'rates.approve'], 'a_role');
        $bracket = AgeBracket::factory()->create();

        $v1 = SponsorshipRate::factory()->approved($approver)->create([
            'age_bracket_id' => $bracket->id,
            'effective_from' => '2026-05-01',
            'created_by' => $creator->id,
            'last_modified_by' => $creator->id,
        ]);

        $v2 = SponsorshipRate::factory()->create([
            'age_bracket_id' => $bracket->id,
            'effective_from' => '2026-05-01', // same date as v1
            'created_by' => $creator->id,
            'last_modified_by' => $creator->id,
        ]);

        $this->actingAs($approver)
            ->post("/sponsorship-rates/{$v2->id}/approve")
            ->assertSessionHasErrors(['effective_from']);

        $this->assertNull($v1->fresh()->effective_to);
        $this->assertNull($v2->fresh()->approved_by);
        $this->assertSame(0, AuditLog::where('action', 'rate.approved')->count());
    }

    public function test_dynamic_rbac_accepts_phase_02_keys_and_rejects_unknown_keys(): void
    {
        $admin = User::factory()->create([
            'role_id' => Role::where('code', 'system_admin')->firstOrFail()->id,
        ]);

        $this->actingAs($admin)->post('/roles', [
            'code' => 'phase2_custom',
            'name' => 'دور مرحلة 2',
            'permissions' => ['age_brackets.view', 'rates.view', 'rates.approve'],
        ])->assertRedirect();

        $this->assertDatabaseHas('roles', ['code' => 'phase2_custom']);

        $this->actingAs($admin)->post('/roles', [
            'code' => 'override_forbidden',
            'name' => 'دور تجاوز مرفوض',
            'permissions' => ['sponsorships.override'],
        ])->assertSessionHasErrors(['permissions.0']);

        $this->actingAs($admin)->post('/roles', [
            'code' => 'bad_role',
            'name' => 'دور خاطئ',
            'permissions' => ['rates.magic_power'],
        ])->assertSessionHasErrors(['permissions.0']);
    }
}
