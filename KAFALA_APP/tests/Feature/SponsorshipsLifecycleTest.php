<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\AuditLog;
use App\Models\Orphan;
use App\Models\Role;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\SponsorshipRate;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SponsorshipsLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function userWithPermissions(array $permissions, string $code): User
    {
        $role = Role::factory()->create(['code' => $code, 'permissions' => $permissions]);

        return User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
    }

    private function eligibleSetup(): array
    {
        $orphan = Orphan::factory()->create([
            'gender' => 'male',
            'birth_date' => '2018-06-15',
            'benefit_status' => 'active',
            'benefit_start_date' => '2025-01-01',
        ]);
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $bracket = AgeBracket::factory()->create([
            'min_age_years' => 6,
            'max_age_years' => 12,
            'gender_scope' => 'all',
            'is_active' => true,
        ]);
        $approver = User::factory()->create();
        $rate = SponsorshipRate::factory()->approved($approver)->create([
            'age_bracket_id' => $bracket->id,
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);

        return [$orphan, $sponsor, $bracket, $rate];
    }

    public function test_create_validates_eligibility_approved_rate_effective_window_and_protected_fields(): void
    {
        $mgr = $this->userWithPermissions(['sponsorships.view', 'sponsorships.create', 'sponsorships.update'], 'sp_mgr_1');
        [$orphan, $sponsor, $bracket, $rate] = $this->eligibleSetup();

        // Terminated orphan
        $terminated = Orphan::factory()->create(['benefit_status' => 'terminated', 'benefit_start_date' => '2025-01-01']);
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $terminated->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-02-01',
            'start_billing_year' => 2026,
            'start_billing_month' => 2,
        ])->assertSessionHasErrors(['orphan_id']);

        // Inactive sponsor
        $inactiveSponsor = Sponsor::factory()->create(['status' => 'inactive']);
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $inactiveSponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-02-01',
            'start_billing_year' => 2026,
            'start_billing_month' => 2,
        ])->assertSessionHasErrors(['sponsor_id']);

        // Unapproved rate rejected (F1/B8)
        $pendingRate = SponsorshipRate::factory()->create(['age_bracket_id' => $bracket->id, 'effective_from' => '2026-01-01']);
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $pendingRate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-02-01',
            'start_billing_year' => 2026,
            'start_billing_month' => 2,
        ])->assertSessionHasErrors(['sponsorship_rate_id']);

        // Rate outside effective window evaluated at YYYY-MM-01 (D4)
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-02-01',
            'start_billing_year' => 2025,
            'start_billing_month' => 12,
        ])->assertSessionHasErrors(['sponsorship_rate_id']);

        // Gender mismatch
        $femaleBracket = AgeBracket::factory()->create(['min_age_years' => 6, 'max_age_years' => 12, 'gender_scope' => 'female', 'is_active' => true]);
        $femaleRate = SponsorshipRate::factory()->approved()->create(['age_bracket_id' => $femaleBracket->id, 'effective_from' => '2026-01-01']);
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $femaleBracket->id,
            'sponsorship_rate_id' => $femaleRate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-02-01',
            'start_billing_year' => 2026,
            'start_billing_month' => 2,
        ])->assertSessionHasErrors(['age_bracket_id']);

        // Protected fields & invalid end_date rejected
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-05-01',
            'end_date' => '2026-04-01',
            'start_billing_year' => 2026,
            'start_billing_month' => 5,
            'created_by' => $mgr->id,
            'overlap_override_by' => $mgr->id,
            'status' => 'ended',
            'end_reason' => 'forged',
        ])->assertSessionHasErrors(['end_date', 'created_by', 'overlap_override_by', 'status', 'end_reason']);

        $this->assertDatabaseCount('sponsorships', 0);
    }

    public function test_second_active_sponsorship_returns_409_even_without_date_overlap_and_ending_releases_slot(): void
    {
        $mgr = $this->userWithPermissions(['sponsorships.view', 'sponsorships.create', 'sponsorships.update'], 'sp_reg');
        [$orphan, $sponsor, $bracket, $rate] = $this->eligibleSetup();
        $sponsor2 = Sponsor::factory()->create(['status' => 'active']);
        $bracket2 = AgeBracket::factory()->create(['min_age_years' => 6, 'max_age_years' => 12, 'gender_scope' => 'all', 'is_active' => true]);
        $rate2 = SponsorshipRate::factory()->approved()->create(['age_bracket_id' => $bracket2->id, 'effective_from' => '2026-01-01']);

        // First active sponsorship succeeds and syncs orphan status
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-01-01',
            'end_date' => '2026-03-31',
            'start_billing_year' => 2026,
            'start_billing_month' => 1,
        ])->assertRedirect();

        $first = Sponsorship::firstOrFail();
        $this->assertSame('sponsored', $orphan->fresh()->sponsorship_status);
        $this->assertSame($bracket->id, $orphan->fresh()->current_age_bracket_id);

        $audit = AuditLog::where('action', 'sponsorship.created')->where('entity_id', $first->id)->firstOrFail();
        $this->assertSame(2026, $audit->new_values['start_billing_year']);
        $this->assertSame(1, $audit->new_values['start_billing_month']);
        $this->assertArrayNotHasKey('overlap_override_by', $audit->new_values);

        // Second active sponsorship is ALWAYS rejected with HTTP 409 even for non-overlapping future dates
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor2->id,
            'age_bracket_id' => $bracket2->id,
            'sponsorship_rate_id' => $rate2->id,
            'sponsorship_type' => 'general',
            'start_date' => '2026-06-01',
            'start_billing_year' => 2026,
            'start_billing_month' => 6,
            'override_overlap' => true,
            'notes' => 'محاولة تجاوز مرفوضة',
        ])->assertStatus(409);

        // Ending the first sponsorship releases the active uniqueness slot
        $this->actingAs($mgr)->post("/sponsorships/{$first->id}/end", [
            'end_date' => '2026-03-31',
            'end_reason' => 'انتهاء العقد الأول',
        ])->assertRedirect();
        $this->assertSame('ended', $orphan->fresh()->sponsorship_status);

        // Creating a new active sponsorship now succeeds
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor2->id,
            'age_bracket_id' => $bracket2->id,
            'sponsorship_rate_id' => $rate2->id,
            'sponsorship_type' => 'general',
            'start_date' => '2026-04-01',
            'start_billing_year' => 2026,
            'start_billing_month' => 4,
        ])->assertRedirect();

        $this->assertSame('sponsored', $orphan->fresh()->sponsorship_status);
        $this->assertSame($bracket2->id, $orphan->fresh()->current_age_bracket_id);
        $this->actingAs($mgr)->delete("/sponsorships/{$first->id}")->assertStatus(404);
    }

    public function test_pause_and_resume_routes_are_removed_and_lifecycle_is_active_or_ended_only(): void
    {
        $mgr = $this->userWithPermissions(['sponsorships.view', 'sponsorships.create', 'sponsorships.update'], 'sp_b5');
        [$orphan, $sponsor, $bracket, $rate] = $this->eligibleSetup();

        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-05-01',
            'start_billing_year' => 2026,
            'start_billing_month' => 5,
            'notes' => 'ملاحظة أصلية',
        ])->assertRedirect();
        $s1 = Sponsorship::firstOrFail();

        $this->actingAs($mgr)->post("/sponsorships/{$s1->id}/pause", ['reason' => 'سبب'])->assertStatus(404);
        $this->actingAs($mgr)->post("/sponsorships/{$s1->id}/resume")->assertStatus(404);
        $this->assertSame('active', $s1->fresh()->status);

        $this->actingAs($mgr)->post("/sponsorships/{$s1->id}/end", [
            'end_date' => '2026-06-01',
            'end_reason' => 'اكتمال المدة',
        ])->assertRedirect();

        $this->assertSame('ended', $s1->fresh()->status);
        $this->assertSame('ended', $orphan->fresh()->sponsorship_status);
        $this->assertStringContainsString('ملاحظة أصلية', $s1->fresh()->notes);
        $this->assertStringContainsString('اكتمال المدة', $s1->fresh()->notes);
    }

    public function test_sponsor_and_orphan_show_pages_include_real_sponsorships(): void
    {
        $admin = User::factory()->create([
            'role_id' => Role::where('code', 'system_admin')->firstOrFail()->id,
        ]);
        [$orphan, $sponsor, $bracket, $rate] = $this->eligibleSetup();
        $sponsorship = Sponsorship::factory()->create([
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'start_billing_year' => 2026,
            'start_billing_month' => 5,
        ]);

        $this->actingAs($admin)->get("/sponsors/{$sponsor->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sponsors/Show')
                ->has('sponsor.sponsorships', 1)
                ->where('sponsor.sponsorships.0.id', $sponsorship->id)
                ->where('sponsor.sponsorships.0.start_billing_year', 2026)
                ->where('sponsor.sponsorships.0.start_billing_month', 5)
            );

        $this->actingAs($admin)->get("/orphans/{$orphan->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orphans/Show')
                ->has('orphan.sponsorships', 1)
                ->where('orphan.sponsorships.0.id', $sponsorship->id)
                ->where('orphan.sponsorships.0.start_billing_year', 2026)
                ->where('orphan.sponsorships.0.start_billing_month', 5)
            );
    }
}
