<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\Alert;
use App\Models\Orphan;
use App\Models\Role;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\SponsorshipRate;
use App\Models\User;
use App\Services\AlertGenerationService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Phase02IntegrationTest extends TestCase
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

    public function test_sponsor_and_orphan_show_do_not_load_or_leak_sponsorships_without_permission(): void
    {
        $sponsorViewer = $this->userWithPermissions(['sponsors.view'], 'sp_only');
        $orphanViewer = $this->userWithPermissions(['orphans.view'], 'or_only');

        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $orphan = Orphan::factory()->create(['birth_date' => '2016-05-01', 'benefit_status' => 'active']);
        $bracket = AgeBracket::factory()->create(['min_age_years' => 0, 'max_age_years' => 18, 'is_active' => true]);
        $rate = SponsorshipRate::factory()->approved()->create([
            'age_bracket_id' => $bracket->id,
            'effective_from' => '2020-01-01',
            'orphan_share' => '120.50',
            'association_share' => '29.50',
            'total_amount' => '150.00',
        ]);
        Sponsorship::factory()->create([
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'start_date' => '2026-01-01',
            'status' => 'active',
            'notes' => 'ملاحظة سرية للعقد',
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($sponsorViewer)
            ->get("/sponsors/{$sponsor->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sponsors/Show')
                ->where('canViewSponsorships', false)
                ->has('sponsor.sponsorships', 0)
            );
        $sponsorQueries = collect(DB::getQueryLog())->pluck('query')->implode(' ');
        $this->assertStringNotContainsString('sponsorships', $sponsorQueries);

        DB::flushQueryLog();
        $this->actingAs($orphanViewer)
            ->get("/orphans/{$orphan->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orphans/Show')
                ->where('canViewSponsorships', false)
                ->has('orphan.sponsorships', 0)
            );
        $orphanQueries = collect(DB::getQueryLog())->pluck('query')->implode(' ');
        $this->assertStringNotContainsString('sponsorships', $orphanQueries);
        DB::disableQueryLog();
    }

    public function test_full_phase_02_integration_flow_with_timelines_exact_decimals_and_idempotent_alerts(): void
    {
        $configurer = $this->userWithPermissions([
            'age_brackets.view',
            'age_brackets.manage',
            'rates.view',
            'rates.manage',
        ], 'cfg_user');

        $approver = $this->userWithPermissions([
            'rates.view',
            'rates.approve',
            'sponsors.view',
            'sponsors.create',
            'orphans.view',
            'sponsorships.view',
            'sponsorships.create',
            'sponsorships.update',
            'alerts.view',
            'alerts.manage',
        ], 'ops_approver');

        // 1. S1: Create age bracket + pending rate
        $this->actingAs($configurer)->post('/age-brackets', [
            'name' => 'أطفال 6-12',
            'min_age_years' => 6,
            'max_age_years' => 12,
            'gender_scope' => 'all',
            'ends_sponsorship_at_max' => false,
            'alert_months_before' => 3,
            'is_active' => true,
        ])->assertRedirect();
        $bracket = AgeBracket::firstOrFail();

        $this->actingAs($configurer)->post('/sponsorship-rates', [
            'age_bracket_id' => $bracket->id,
            'orphan_share' => '135.25',
            'association_share' => '14.75',
            'total_amount' => '150.00',
            'effective_from' => '2025-01-01',
        ])->assertRedirect();
        $rate = SponsorshipRate::firstOrFail();

        // 2. S1: Approve rate by a second user (B8)
        $this->actingAs($approver)->post("/sponsorship-rates/{$rate->id}/approve")->assertRedirect();
        $this->assertNotNull($rate->fresh()->approved_by);

        // 3. S2: Create active sponsor
        $this->actingAs($approver)->post('/sponsors', [
            'full_name' => 'مؤسسة التكافل',
            'sponsor_type' => 'organization',
            'phone' => '0911112233',
        ])->assertRedirect();
        $sponsor = Sponsor::firstOrFail();

        // Two orphans (first approaching bracket max age 12)
        $orphan1 = Orphan::factory()->create([
            'full_name' => 'طارق سالم',
            'gender' => 'male',
            'birth_date' => '2014-06-01',
            'benefit_status' => 'active',
            'benefit_start_date' => '2025-01-01',
        ]);
        $orphan2 = Orphan::factory()->create([
            'full_name' => 'ليلى سالم',
            'gender' => 'female',
            'birth_date' => '2017-01-01',
            'benefit_status' => 'active',
            'benefit_start_date' => '2025-01-01',
        ]);

        // 4. S3: One sponsor sponsors two orphans simultaneously
        $this->actingAs($approver)->post('/sponsorships', [
            'orphan_id' => $orphan1->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2025-02-01',
            'start_billing_year' => 2025,
            'start_billing_month' => 2,
            'notes' => 'كفالة أولى',
        ])->assertRedirect();

        $this->actingAs($approver)->post('/sponsorships', [
            'orphan_id' => $orphan2->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'general',
            'start_date' => '2025-03-01',
            'start_billing_year' => 2025,
            'start_billing_month' => 3,
        ])->assertRedirect();

        $sp2 = Sponsorship::where('orphan_id', $orphan2->id)->firstOrFail();

        // End orphan2 sponsorship and verify derived status = ended
        $this->actingAs($approver)->post("/sponsorships/{$sp2->id}/end", [
            'end_date' => '2025-09-01',
            'end_reason' => 'إنهاء الكفالة بطلب الكفيل',
        ])->assertRedirect();
        $this->assertSame('ended', $orphan2->fresh()->sponsorship_status);

        // 5. S5: Verify authorized Sponsor & Orphan detail payloads (dynamic age + exact decimals)
        $this->actingAs($approver)
            ->get("/sponsors/{$sponsor->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sponsors/Show')
                ->where('canViewSponsorships', true)
                ->has('sponsor.sponsorships', 2)
                ->where('sponsor.sponsorships.0.orphan_age', $orphan2->fresh()->age)
                ->where('sponsor.sponsorships.0.rate_total', '150.00')
                ->where('sponsor.sponsorships.1.orphan_age', $orphan1->fresh()->age)
                ->where('sponsor.sponsorships.1.notes', 'كفالة أولى')
            );

        $this->actingAs($approver)
            ->get("/orphans/{$orphan1->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orphans/Show')
                ->where('canViewSponsorships', true)
                ->where('orphan.sponsorship_status', 'sponsored')
                ->has('orphan.sponsorships', 1)
                ->where('orphan.sponsorships.0.rate_total', '150.00')
                ->where('orphan.sponsorships.0.notes', 'كفالة أولى')
            );

        // 6. S4: Generate alerts idempotently (no duplicate active alert)
        $alertService = app(AlertGenerationService::class);
        $asOf = CarbonImmutable::parse('2026-04-01');
        $firstRun = $alertService->generate($asOf);
        $secondRun = $alertService->generate($asOf);

        $this->assertSame(1, $firstRun['created']);
        $this->assertSame(0, $secondRun['created']);
        $this->assertSame(1, $secondRun['skipped']);
        $this->assertDatabaseCount('alerts', 1);
        $this->assertSame('age_transition', Alert::firstOrFail()->alert_type);
    }
}
