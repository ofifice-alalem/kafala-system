<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\AuditLog;
use App\Models\Orphan;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\SponsorshipRate;
use App\Models\User;
use App\Support\BusinessTimezone;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class P2Corr2AmendmentTest extends TestCase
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

    private function insertReceiptItem(int $sponsorshipId, int $orphanId, int $rateId, int $sponsorId, int $year, int $month, bool $isActive = true): void
    {
        $paymentMethod = PaymentMethod::first() ?? PaymentMethod::create([
            'code' => 'cash',
            'name' => 'نقدي',
            'is_active' => true,
        ]);

        $actor = User::first() ?? User::factory()->create();

        $receiptId = DB::table('receipts')->insertGetId([
            'receipt_number' => 'RCP-'.uniqid(),
            'sponsor_id' => $sponsorId,
            'payment_method_id' => $paymentMethod->id,
            'payment_date' => sprintf('%04d-%02d-10', $year, $month),
            'total_amount' => '100.00',
            'orphan_share_total' => '90.00',
            'association_share_total' => '10.00',
            'status' => 'posted',
            'created_by' => $actor->id,
            'created_at' => now(),
        ]);

        DB::table('receipt_items')->insert([
            'receipt_id' => $receiptId,
            'sponsorship_id' => $sponsorshipId,
            'orphan_id' => $orphanId,
            'sponsorship_rate_id' => $rateId,
            'billing_year' => $year,
            'billing_month' => $month,
            'is_retroactive' => false,
            'total_amount' => '100.00',
            'orphan_share' => '90.00',
            'association_share' => '10.00',
            'is_active' => $isActive ? 1 : 0,
            'created_at' => now(),
        ]);
    }

    public function test_business_timezone_defaults_to_africa_tripoli_and_validates_configuration(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('Africa/Tripoli', BusinessTimezone::name());

        // UTC timestamp belonging to the NEXT month in Africa/Tripoli (+02:00)
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-31 23:00:00', 'UTC'));
        try {
            $nowTripoli = BusinessTimezone::now();
            $this->assertSame('2027-01', $nowTripoli->format('Y-m'));
        } finally {
            CarbonImmutable::setTestNow();
        }

        // Override via config works
        config(['app.business_timezone' => 'Africa/Cairo']);
        $this->assertSame('Africa/Cairo', BusinessTimezone::name());

        // Invalid timezone throws explicit exception
        config(['app.business_timezone' => 'Invalid/Zone']);
        $this->expectException(InvalidArgumentException::class);
        BusinessTimezone::get();
    }

    public function test_d1_enforces_benefit_start_date_and_latest_allocated_month_not_contract_start_date(): void
    {
        $mgr = $this->userWithPermissions(['sponsorships.view', 'sponsorships.create', 'sponsorships.update'], 'p2_d1');
        $orphan = Orphan::factory()->create([
            'gender' => 'male',
            'birth_date' => '2018-01-01',
            'benefit_status' => 'active',
            'benefit_start_date' => '2026-03-15',
        ]);
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $bracket = AgeBracket::factory()->create(['min_age_years' => 6, 'max_age_years' => 12, 'gender_scope' => 'all', 'is_active' => true]);
        $rate = SponsorshipRate::factory()->approved()->create(['age_bracket_id' => $bracket->id, 'effective_from' => '2025-01-01']);

        // Month before benefit_start_date is rejected
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-06-01',
            'start_billing_year' => 2026,
            'start_billing_month' => 2,
        ])->assertSessionHasErrors(['start_billing_month']);

        // max:9999 validation (m-1)
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-06-01',
            'start_billing_year' => 10000,
            'start_billing_month' => 1,
        ])->assertSessionHasErrors(['start_billing_year']);

        // Previous ended sponsorship with active allocation for 2026-05
        $ended = Sponsorship::factory()->create([
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'status' => 'ended',
            'start_date' => '2026-03-15',
            'end_date' => '2026-05-31',
            'start_billing_year' => 2026,
            'start_billing_month' => 3,
        ]);
        $this->insertReceiptItem($ended->id, $orphan->id, $rate->id, $sponsor->id, 2026, 5, true);

        // Selecting 2026-05 (already allocated) is rejected
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-10-01',
            'start_billing_year' => 2026,
            'start_billing_month' => 5,
        ])->assertSessionHasErrors(['start_billing_month']);

        // Selecting 2026-06 (after last covered month, even though start_date is 2026-10-01) succeeds
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-10-01',
            'start_billing_year' => 2026,
            'start_billing_month' => 6,
        ])->assertRedirect();

        $this->assertSame('sponsored', $orphan->fresh()->sponsorship_status);
    }

    public function test_d3_immediate_sponsored_status_and_d4_age_evaluated_on_first_day_of_billing_month(): void
    {
        $mgr = $this->userWithPermissions(['sponsorships.view', 'sponsorships.create', 'sponsorships.update'], 'p2_d3d4');
        // Turns 6 on 2026-05-15 -> on 2026-05-01 orphan is still 5 years old; on 2026-06-01 orphan is 6.
        $orphan = Orphan::factory()->create([
            'gender' => 'male',
            'birth_date' => '2020-05-15',
            'benefit_status' => 'active',
            'benefit_start_date' => '2026-01-01',
        ]);
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $bracket6to12 = AgeBracket::factory()->create(['min_age_years' => 6, 'max_age_years' => 12, 'gender_scope' => 'all', 'is_active' => true]);
        $rate = SponsorshipRate::factory()->approved()->create(['age_bracket_id' => $bracket6to12->id, 'effective_from' => '2026-01-01']);

        // For 2026-05, age on 2026-05-01 is 5 -> rejected for bracket 6..12
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket6to12->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-05-20',
            'start_billing_year' => 2026,
            'start_billing_month' => 5,
        ])->assertSessionHasErrors(['age_bracket_id']);

        // For a future month (2028-06), age on 2028-06-01 is 8 -> accepted, and orphan immediately becomes 'sponsored' (D3)
        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket6to12->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-05-20',
            'start_billing_year' => 2028,
            'start_billing_month' => 6,
        ])->assertRedirect();

        $this->assertSame('sponsored', $orphan->fresh()->sponsorship_status);
    }

    public function test_legacy_first_billing_month_completion_enforces_auth_immutability_d1_and_audit(): void
    {
        $viewer = $this->userWithPermissions(['sponsorships.view'], 'p2_view');
        $updater = $this->userWithPermissions(['sponsorships.view', 'sponsorships.update'], 'p2_upd');

        $orphan = Orphan::factory()->create([
            'gender' => 'male',
            'birth_date' => '2018-01-01',
            'benefit_status' => 'active',
            'benefit_start_date' => '2027-01-01',
        ]);
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $bracket = AgeBracket::factory()->create(['min_age_years' => 6, 'max_age_years' => 12, 'gender_scope' => 'all', 'is_active' => true]);
        $rate = SponsorshipRate::factory()->approved()->create(['age_bracket_id' => $bracket->id, 'effective_from' => '2026-01-01']);

        $legacy = Sponsorship::factory()->create([
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'status' => 'active',
            'start_date' => '2026-12-31',
            'start_billing_year' => null,
            'start_billing_month' => null,
        ]);

        // Unauthorized -> 403
        $this->actingAs($viewer)->patch("/sponsorships/{$legacy->id}/first-billing-month", [
            'start_billing_year' => 2027,
            'start_billing_month' => 1,
        ])->assertForbidden();

        // max:9999 -> 422
        $this->actingAs($updater)->patch("/sponsorships/{$legacy->id}/first-billing-month", [
            'start_billing_year' => 10000,
            'start_billing_month' => 1,
        ])->assertSessionHasErrors(['start_billing_year']);

        // Before benefit_start_date (2026-12 < 2027-01) -> 422
        $this->actingAs($updater)->patch("/sponsorships/{$legacy->id}/first-billing-month", [
            'start_billing_year' => 2026,
            'start_billing_month' => 12,
        ])->assertSessionHasErrors(['start_billing_month']);

        // Conflict with own earliest active allocation (2027-03 > 2027-02) -> 422
        $this->insertReceiptItem($legacy->id, $orphan->id, $rate->id, $sponsor->id, 2027, 2, true);
        $this->actingAs($updater)->patch("/sponsorships/{$legacy->id}/first-billing-month", [
            'start_billing_year' => 2027,
            'start_billing_month' => 3,
        ])->assertSessionHasErrors(['start_billing_month']);

        // Valid completion -> succeeds, immutable fields preserved, audit logged
        $this->actingAs($updater)->patch("/sponsorships/{$legacy->id}/first-billing-month", [
            'start_billing_year' => 2027,
            'start_billing_month' => 1,
        ])->assertRedirect();

        $legacy->refresh();
        $this->assertSame(2027, $legacy->start_billing_year);
        $this->assertSame(1, $legacy->start_billing_month);
        $this->assertSame($bracket->id, $legacy->age_bracket_id);
        $this->assertSame($rate->id, $legacy->sponsorship_rate_id);
        $this->assertSame('active', $legacy->status);

        $audit = AuditLog::where('action', 'sponsorship.first_billing_month_completed')
            ->where('entity_id', $legacy->id)
            ->firstOrFail();
        $this->assertNull($audit->old_values['start_billing_year']);
        $this->assertSame(2027, $audit->new_values['start_billing_year']);
        $this->assertSame(1, $audit->new_values['start_billing_month']);

        // Second attempt -> immutable HTTP 409 Conflict
        $this->actingAs($updater)->patch("/sponsorships/{$legacy->id}/first-billing-month", [
            'start_billing_year' => 2027,
            'start_billing_month' => 2,
        ])->assertStatus(409);
    }

    public function test_orphan_benefit_status_paused_remains_independent_and_valid(): void
    {
        $mgr = $this->userWithPermissions(['orphans.view', 'orphans.update', 'sponsorships.view', 'sponsorships.create'], 'p2_benefit');
        $orphan = Orphan::factory()->create([
            'gender' => 'male',
            'birth_date' => '2018-01-01',
            'benefit_status' => 'paused',
            'benefit_start_date' => '2026-01-01',
            'sponsorship_status' => 'unsponsored',
        ]);
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $bracket = AgeBracket::factory()->create(['min_age_years' => 6, 'max_age_years' => 12, 'gender_scope' => 'all', 'is_active' => true]);
        $rate = SponsorshipRate::factory()->approved()->create(['age_bracket_id' => $bracket->id, 'effective_from' => '2026-01-01']);

        $this->actingAs($mgr)->post('/sponsorships', [
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2026-02-01',
            'start_billing_year' => 2026,
            'start_billing_month' => 2,
        ])->assertRedirect();

        $orphan->refresh();
        $this->assertSame('paused', $orphan->benefit_status);
        $this->assertSame('sponsored', $orphan->sponsorship_status);
    }
}
