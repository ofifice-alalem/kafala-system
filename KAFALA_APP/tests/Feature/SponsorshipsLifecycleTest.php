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
            'birth_date' => now()->subYears(8)->format('Y-m-d'),
            'benefit_status' => 'active',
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
        $terminated = Orphan::factory()->create(['benefit_status' => 'terminated']);
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $terminated->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-02-01',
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
        ])->assertSessionHasErrors(['sponsorship_rate_id']);

        // Rate outside effective window
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2025-12-31',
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
            'created_by' => $mgr->id,
            'overlap_override_by' => $mgr->id,
            'status' => 'ended',
            'end_reason' => 'forged',
        ])->assertSessionHasErrors(['end_date', 'created_by', 'overlap_override_by', 'status', 'end_reason']);

        $this->assertDatabaseCount('sponsorships', 0);
    }

    public function test_overlap_returns_actual_409_and_override_requires_permission_and_reason(): void
    {
        $regular = $this->userWithPermissions(['sponsorships.view', 'sponsorships.create', 'sponsorships.update'], 'sp_reg');
        $overrider = $this->userWithPermissions(['sponsorships.view', 'sponsorships.create', 'sponsorships.update', 'sponsorships.override'], 'sp_ovr');
        [$orphan, $sponsor, $bracket, $rate] = $this->eligibleSetup();
        $sponsor2 = Sponsor::factory()->create(['status' => 'active']);
        $bracket2 = AgeBracket::factory()->create(['min_age_years' => 6, 'max_age_years' => 12, 'gender_scope' => 'all', 'is_active' => true]);
        $rate2 = SponsorshipRate::factory()->approved()->create(['age_bracket_id' => $bracket2->id, 'effective_from' => '2026-01-01']);

        // First active sponsorship succeeds and syncs orphan status
        $this->actingAs($regular)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
        ])->assertRedirect();

        $first = Sponsorship::firstOrFail();
        $this->assertSame('sponsored', $orphan->fresh()->sponsorship_status);
        $this->assertSame($bracket->id, $orphan->fresh()->current_age_bracket_id);

        // Inclusive boundary overlap (starts on exact end_date) WITHOUT override returns actual HTTP 409
        $this->actingAs($regular)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor2->id,
            'age_bracket_id' => $bracket2->id,
            'sponsorship_rate_id' => $rate2->id,
            'sponsorship_type' => 'general',
            'start_date' => '2026-12-31',
        ])->assertStatus(409);

        // Attempting override WITHOUT sponsorships.override returns 403
        $this->actingAs($regular)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor2->id,
            'age_bracket_id' => $bracket2->id,
            'sponsorship_rate_id' => $rate2->id,
            'sponsorship_type' => 'general',
            'start_date' => '2026-06-01',
            'override_overlap' => true,
            'notes' => 'محاولة بدون صلاحية',
        ])->assertForbidden();

        // Authorized override WITHOUT mandatory reason returns 422
        $this->actingAs($overrider)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor2->id,
            'age_bracket_id' => $bracket2->id,
            'sponsorship_rate_id' => $rate2->id,
            'sponsorship_type' => 'general',
            'start_date' => '2026-06-01',
            'override_overlap' => true,
            'notes' => '',
        ])->assertSessionHasErrors(['notes']);

        // Authorized override WITH reason succeeds and logs overlapping IDs
        $this->actingAs($overrider)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor2->id,
            'age_bracket_id' => $bracket2->id,
            'sponsorship_rate_id' => $rate2->id,
            'sponsorship_type' => 'general',
            'start_date' => '2026-06-01',
            'override_overlap' => true,
            'notes' => 'تجاوز معتمد لاحتياج طبي طارئ',
        ])->assertRedirect();

        $second = Sponsorship::whereKeyNot($first->id)->firstOrFail();
        $this->assertSame($overrider->id, $second->overlap_override_by);
        $this->assertSame('تجاوز معتمد لاحتياج طبي طارئ', $second->notes);

        $audit = AuditLog::where('action', 'sponsorship.created_with_override')->where('entity_id', $second->id)->firstOrFail();
        $this->assertSame([$first->id], $audit->new_values['overlapping_sponsorship_ids']);

        // Ending the second active sponsorship keeps orphan 'sponsored' and restores first bracket
        $this->actingAs($overrider)->post("/sponsorships/{$second->id}/end", [
            'end_date' => '2026-08-01',
            'end_reason' => 'انتهاء الحاجة الطارئة',
        ])->assertRedirect();

        $this->assertSame('sponsored', $orphan->fresh()->sponsorship_status);
        $this->assertSame($bracket->id, $orphan->fresh()->current_age_bracket_id);
        $this->actingAs($overrider)->delete("/sponsorships/{$first->id}")->assertStatus(404);
    }

    public function test_b5_paused_lifecycle_same_day_auto_end_and_b6_status_priority(): void
    {
        $mgr = $this->userWithPermissions(['sponsorships.view', 'sponsorships.create', 'sponsorships.update'], 'sp_b5');
        [$orphan, $sponsor, $bracket, $rate] = $this->eligibleSetup();
        $sponsor2 = Sponsor::factory()->create(['status' => 'active']);

        // Create and pause s1
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-05-01',
            'notes' => 'ملاحظة أصلية',
        ])->assertRedirect();
        $s1 = Sponsorship::firstOrFail();

        $this->actingAs($mgr)->post("/sponsorships/{$s1->id}/pause", ['reason' => 'سفر الكفيل'])->assertRedirect();
        $this->assertSame('paused', $orphan->fresh()->sponsorship_status);
        $this->assertStringContainsString('ملاحظة أصلية', $s1->fresh()->notes);
        $this->assertStringContainsString('سفر الكفيل', $s1->fresh()->notes);

        // Resume works when no newer sponsorship exists
        $this->actingAs($mgr)->post("/sponsorships/{$s1->id}/resume")->assertRedirect();
        $this->assertSame('active', $s1->fresh()->status);
        $this->assertSame('sponsored', $orphan->fresh()->sponsorship_status);

        // Pause again, then create new sponsorship s2 on the EXACT SAME start_date
        $this->actingAs($mgr)->post("/sponsorships/{$s1->id}/pause", ['reason' => 'توقف مؤقت'])->assertRedirect();
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor2->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-05-01',
        ])->assertRedirect();

        $s1->refresh();
        $this->assertSame('ended', $s1->status);
        $this->assertSame('2026-05-01', $s1->end_date->format('Y-m-d')); // same-day safe: end_date == start_date

        // Ended sponsorship can NEVER be resumed
        $this->actingAs($mgr)->post("/sponsorships/{$s1->id}/resume")->assertSessionHasErrors(['status']);

        // End s2 -> orphan status becomes 'ended'
        $s2 = Sponsorship::whereKeyNot($s1->id)->firstOrFail();
        $this->actingAs($mgr)->post("/sponsorships/{$s2->id}/end", [
            'end_date' => '2026-06-01',
            'end_reason' => 'اكتمال المدة',
        ])->assertRedirect();
        $this->assertSame('ended', $orphan->fresh()->sponsorship_status);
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
        ]);

        $this->actingAs($admin)->get("/sponsors/{$sponsor->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sponsors/Show')
                ->has('sponsor.sponsorships', 1)
                ->where('sponsor.sponsorships.0.id', $sponsorship->id)
            );

        $this->actingAs($admin)->get("/orphans/{$orphan->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orphans/Show')
                ->has('orphan.sponsorships', 1)
                ->where('orphan.sponsorships.0.id', $sponsorship->id)
            );
    }
}
