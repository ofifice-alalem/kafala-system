<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\AuditLog;
use App\Models\Orphan;
use App\Models\PaymentMethod;
use App\Models\ReceiptItem;
use App\Models\Role;
use App\Models\Sponsor;
use App\Models\SponsorBalanceDisposition;
use App\Models\Sponsorship;
use App\Models\SponsorshipAllocation;
use App\Models\SponsorshipRate;
use App\Models\TreasuryTransaction;
use App\Models\User;
use App\Services\BillingMonthEligibilityService;
use App\Services\SponsorAccountBalance;
use App\Services\SponsorDepositService;
use App\Services\SponsorshipAllocationService;
use App\Support\AllocationNumberGenerator;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SponsorshipAllocationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-07-15 10:00:00', 'Africa/Tripoli'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function userWithPermissions(array $permissions, string $code): User
    {
        $role = Role::factory()->create(['code' => $code, 'permissions' => $permissions]);

        return User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
    }

    private function deposit(Sponsor $sponsor, string $amount, User $actor): void
    {
        $method = PaymentMethod::first() ?? PaymentMethod::create(['name' => 'نقدي', 'is_active' => true]);
        app(SponsorDepositService::class)->deposit([
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $method->id,
            'payment_date' => '2027-07-01',
            'total_amount' => $amount,
        ], $actor);
    }

    private function makeSponsorship(array $attrs): Sponsorship
    {
        $actor = User::first() ?? User::factory()->create();

        return Sponsorship::create(array_merge([
            'sponsorship_type' => 'private',
            'duration_label' => null,
            'legacy_serial' => null,
            'start_date' => '2027-01-01',
            'end_date' => null,
            'status' => 'active',
            'end_reason' => null,
            'created_by' => $actor->id,
            'notes' => null,
        ], $attrs));
    }

    public function test_allocate_320_from_520_deposit_leaves_200_and_posts_balanced_internal_transfer_group(): void
    {
        $actor = $this->userWithPermissions(
            ['receipts.create', 'allocations.view', 'allocations.create', 'sponsor_accounts.view'],
            's3_actor',
        );
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $this->deposit($sponsor, '520.00', $actor);

        $b0to5 = AgeBracket::factory()->create(['min_age_years' => 0, 'max_age_years' => 5, 'gender_scope' => 'all', 'is_active' => true]);
        $b6to12 = AgeBracket::factory()->create(['min_age_years' => 6, 'max_age_years' => 12, 'gender_scope' => 'all', 'is_active' => true]);
        $r100 = SponsorshipRate::factory()->approved()->create([
            'age_bracket_id' => $b0to5->id,
            'total_amount' => '100.00',
            'orphan_share' => '90.00',
            'association_share' => '10.00',
            'effective_from' => '2027-01-01',
        ]);
        $r120 = SponsorshipRate::factory()->approved()->create([
            'age_bracket_id' => $b6to12->id,
            'total_amount' => '120.00',
            'orphan_share' => '100.00',
            'association_share' => '20.00',
            'effective_from' => '2027-01-01',
        ]);

        $orphanA = Orphan::factory()->create(['birth_date' => '2024-01-01', 'benefit_start_date' => '2027-01-01', 'benefit_status' => 'active']);
        $orphanB = Orphan::factory()->create(['birth_date' => '2024-01-01', 'benefit_start_date' => '2027-01-01', 'benefit_status' => 'active']);
        $orphanC = Orphan::factory()->create(['birth_date' => '2019-01-01', 'benefit_start_date' => '2027-01-01', 'benefit_status' => 'active']);

        $spA = $this->makeSponsorship(['orphan_id' => $orphanA->id, 'sponsor_id' => $sponsor->id, 'age_bracket_id' => $b0to5->id, 'sponsorship_rate_id' => $r100->id, 'status' => 'active', 'start_date' => '2027-01-01', 'start_billing_year' => 2027, 'start_billing_month' => 1]);
        $spB = $this->makeSponsorship(['orphan_id' => $orphanB->id, 'sponsor_id' => $sponsor->id, 'age_bracket_id' => $b0to5->id, 'sponsorship_rate_id' => $r100->id, 'status' => 'active', 'start_date' => '2027-01-01', 'start_billing_year' => 2027, 'start_billing_month' => 1]);
        $spC = $this->makeSponsorship(['orphan_id' => $orphanC->id, 'sponsor_id' => $sponsor->id, 'age_bracket_id' => $b6to12->id, 'sponsorship_rate_id' => $r120->id, 'status' => 'active', 'start_date' => '2027-01-01', 'start_billing_year' => 2027, 'start_billing_month' => 1]);

        $response = $this->actingAs($actor)->postJson('/allocations', [
            'sponsor_id' => $sponsor->id,
            'items' => [
                ['sponsorship_id' => $spA->id, 'billing_year' => 2027, 'billing_month' => 7],
                ['sponsorship_id' => $spB->id, 'billing_year' => 2027, 'billing_month' => 7],
                ['sponsorship_id' => $spC->id, 'billing_year' => 2027, 'billing_month' => 7],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('allocation.total_amount', '320.00')
            ->assertJsonPath('allocation.orphan_share_total', '280.00')
            ->assertJsonPath('allocation.association_share_total', '40.00')
            ->assertJsonCount(3, 'allocation.items');

        $allocation = SponsorshipAllocation::firstOrFail();
        $this->assertMatchesRegularExpression('/^ALC-2027-\d{6}$/', $allocation->allocation_number);

        // Remaining unallocated balance = 200.00
        $this->assertSame([
            'ledger_balance' => '200.00',
            'pending_reserved' => '0.00',
            'available_to_spend' => '200.00',
        ], app(SponsorAccountBalance::class)->forSponsor($sponsor));

        // All receipt_items exclusively owned by allocation_id and sponsor_id
        $this->assertSame(3, ReceiptItem::where('allocation_id', $allocation->id)->whereNull('receipt_id')->where('sponsor_id', $sponsor->id)->count());

        // Balanced internal treasury transfer sharing one transfer_group_id (net physical cash unchanged at 520.00)
        $internalLegs = TreasuryTransaction::where('is_internal_transfer', true)->get();
        $this->assertCount(3, $internalLegs);
        $this->assertSame(1, $internalLegs->pluck('transfer_group_id')->unique()->count());
        $this->assertTrue($internalLegs->every(fn ($leg) => $leg->payment_method_id === null));

        $sumIn = $internalLegs->where('direction', 'in')->reduce(fn ($c, $l) => bcadd($c, (string) $l->amount, 2), '0.00');
        $sumOut = $internalLegs->where('direction', 'out')->reduce(fn ($c, $l) => bcadd($c, (string) $l->amount, 2), '0.00');
        $this->assertSame('320.00', $sumOut);
        $this->assertSame('320.00', $sumIn);

        $physicalCash = TreasuryTransaction::where('is_internal_transfer', false)->sum('amount');
        $this->assertSame('520.00', bcadd((string) $physicalCash, '0.00', 2));

        // Audit logged
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'allocation.posted',
            'entity_id' => $allocation->id,
        ]);

        // Duplicate active month returns HTTP 409
        $this->actingAs($actor)->postJson('/allocations', [
            'sponsor_id' => $sponsor->id,
            'items' => [
                ['sponsorship_id' => $spA->id, 'billing_year' => 2027, 'billing_month' => 7],
            ],
        ])->assertStatus(409);

        // No DELETE route
        $this->actingAs($actor)->deleteJson("/allocations/{$allocation->id}")->assertStatus(405);
    }

    public function test_d4_and_m1_evaluate_age_and_rate_independently_per_month_with_non_overlapping_brackets(): void
    {
        $actor = $this->userWithPermissions(['receipts.create', 'allocations.view', 'allocations.create'], 's3_d4');
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $this->deposit($sponsor, '1000.00', $actor);

        // Non-overlapping brackets 0-5 and 6-12
        $b0to5 = AgeBracket::factory()->create(['min_age_years' => 0, 'max_age_years' => 5, 'gender_scope' => 'all', 'is_active' => true]);
        $b6to12 = AgeBracket::factory()->create(['min_age_years' => 6, 'max_age_years' => 12, 'gender_scope' => 'all', 'is_active' => true]);

        // Rate change: Jan-May = 100.00, Jun+ = 120.00 (for both brackets here to test AC4 440.00 and bracket switch)
        $r0to5 = SponsorshipRate::factory()->approved()->create([
            'age_bracket_id' => $b0to5->id,
            'total_amount' => '100.00',
            'orphan_share' => '90.00',
            'association_share' => '10.00',
            'effective_from' => '2027-01-01',
            'effective_to' => '2027-05-31',
        ]);
        $r6to12AprMay = SponsorshipRate::factory()->approved()->create([
            'age_bracket_id' => $b6to12->id,
            'total_amount' => '100.00',
            'orphan_share' => '90.00',
            'association_share' => '10.00',
            'effective_from' => '2027-01-01',
            'effective_to' => '2027-05-31',
        ]);
        $r6to12Jun = SponsorshipRate::factory()->approved()->create([
            'age_bracket_id' => $b6to12->id,
            'total_amount' => '120.00',
            'orphan_share' => '105.00',
            'association_share' => '15.00',
            'effective_from' => '2027-06-01',
            'effective_to' => null,
        ]);

        // Turns 6 on 2027-04-15:
        // 2027-04-01 -> age 5 -> b0to5 (100.00)
        // 2027-05-01 -> age 6 -> b6to12 (100.00)
        // 2027-06-01 -> age 6 -> b6to12 (120.00)
        // 2027-07-01 -> age 6 -> b6to12 (120.00)
        // Total = 440.00
        $orphan = Orphan::factory()->create([
            'birth_date' => '2021-04-15',
            'benefit_start_date' => '2027-01-01',
            'benefit_status' => 'active',
        ]);
        $sp = $this->makeSponsorship([
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $b0to5->id,
            'sponsorship_rate_id' => $r0to5->id,
            'status' => 'active',
            'start_date' => '2027-04-01',
            'start_billing_year' => 2027,
            'start_billing_month' => 4,
        ]);

        $this->actingAs($actor)->postJson('/allocations', [
            'sponsor_id' => $sponsor->id,
            'items' => [
                ['sponsorship_id' => $sp->id, 'billing_year' => 2027, 'billing_month' => 4],
                ['sponsorship_id' => $sp->id, 'billing_year' => 2027, 'billing_month' => 5],
                ['sponsorship_id' => $sp->id, 'billing_year' => 2027, 'billing_month' => 6],
                ['sponsorship_id' => $sp->id, 'billing_year' => 2027, 'billing_month' => 7],
            ],
        ])->assertCreated()
            ->assertJsonPath('allocation.total_amount', '440.00');

        $ratesByMonth = ReceiptItem::where('orphan_id', $orphan->id)->orderBy('billing_month')->pluck('sponsorship_rate_id', 'billing_month')->all();
        $this->assertSame($r0to5->id, $ratesByMonth[4]);
        $this->assertSame($r6to12AprMay->id, $ratesByMonth[5]);
        $this->assertSame($r6to12Jun->id, $ratesByMonth[6]);
        $this->assertSame($r6to12Jun->id, $ratesByMonth[7]);

        // Ambiguous overlapping bracket rejected with 422 (M-1)
        AgeBracket::factory()->create(['min_age_years' => 6, 'max_age_years' => 10, 'gender_scope' => 'all', 'is_active' => true]);
        $this->actingAs($actor)->postJson('/allocations', [
            'sponsor_id' => $sponsor->id,
            'items' => [
                ['sponsorship_id' => $sp->id, 'billing_year' => 2027, 'billing_month' => 7],
            ],
        ])->assertStatus(409); // already allocated check fires first

        // Try uncovered month 2027-03 after lowering start_billing_month or new orphan
        $orphan2 = Orphan::factory()->create(['birth_date' => '2021-01-01', 'benefit_start_date' => '2027-01-01', 'benefit_status' => 'active']);
        $sp2 = $this->makeSponsorship(['orphan_id' => $orphan2->id, 'sponsor_id' => $sponsor->id, 'age_bracket_id' => $b6to12->id, 'sponsorship_rate_id' => $r6to12Jun->id, 'status' => 'active', 'start_date' => '2027-01-01', 'start_billing_year' => 2027, 'start_billing_month' => 1]);
        $this->actingAs($actor)->postJson('/allocations', [
            'sponsor_id' => $sponsor->id,
            'items' => [
                ['sponsorship_id' => $sp2->id, 'billing_year' => 2027, 'billing_month' => 7],
            ],
        ])->assertStatus(422);
    }

    public function test_d1_d2_m3_pending_reserved_cross_sponsor_inactive_sponsor_and_zero_share_leg(): void
    {
        $actor = $this->userWithPermissions(['receipts.create', 'allocations.view', 'allocations.create'], 's3_rules');
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $otherSponsor = Sponsor::factory()->create(['status' => 'active']);
        $this->deposit($sponsor, '150.00', $actor);

        // m-1: Set sponsor inactive AFTER deposit — allocation MUST still succeed for active contract!
        $sponsor->update(['status' => 'inactive']);

        // Pending reservation of 50.00 leaves available_to_spend = 100.00
        SponsorBalanceDisposition::factory()->create([
            'sponsor_id' => $sponsor->id,
            'disposition_type' => 'pending',
            'status' => 'pending',
            'amount' => '50.00',
            'created_by' => $actor->id,
        ]);

        $bracket = AgeBracket::factory()->create(['min_age_years' => 0, 'max_age_years' => 18, 'gender_scope' => 'all', 'is_active' => true]);
        // Zero association share rate tests omitting 0.00 treasury leg
        $rateZeroAssoc = SponsorshipRate::factory()->approved()->create([
            'age_bracket_id' => $bracket->id,
            'total_amount' => '100.00',
            'orphan_share' => '100.00',
            'association_share' => '0.00',
            'effective_from' => '2027-01-01',
        ]);

        $orphan = Orphan::factory()->create([
            'birth_date' => '2020-01-01',
            'benefit_start_date' => '2027-03-01',
            'benefit_status' => 'terminated',
            'benefit_end_date' => '2027-05-31',
        ]);
        $sp = $this->makeSponsorship([
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rateZeroAssoc->id,
            'status' => 'active',
            'start_date' => '2027-04-01',
            'start_billing_year' => 2027,
            'start_billing_month' => 4,
        ]);

        // M-3: Terminated orphan still rejects month after benefit_end_date (2027-08 > 2027-05) with 422.
        $this->actingAs($actor)->postJson('/allocations', [
            'sponsor_id' => $sponsor->id,
            'items' => [['sponsorship_id' => $sp->id, 'billing_year' => 2027, 'billing_month' => 8]],
        ])->assertStatus(422);

        // M-3: Month before sponsorship.start_billing_month (2027-03 < 2027-04) rejected 422
        $this->actingAs($actor)->postJson('/allocations', [
            'sponsor_id' => $sponsor->id,
            'items' => [['sponsorship_id' => $sp->id, 'billing_year' => 2027, 'billing_month' => 3]],
        ])->assertStatus(422);

        // M-3: Terminated orphan month after benefit_end_date (2027-06 > 2027-05) rejected 422
        $this->actingAs($actor)->postJson('/allocations', [
            'sponsor_id' => $sponsor->id,
            'items' => [['sponsorship_id' => $sp->id, 'billing_year' => 2027, 'billing_month' => 6]],
        ])->assertStatus(422);

        // Cross-sponsor rejection
        $this->actingAs($actor)->postJson('/allocations', [
            'sponsor_id' => $otherSponsor->id,
            'items' => [['sponsorship_id' => $sp->id, 'billing_year' => 2027, 'billing_month' => 5]],
        ])->assertStatus(422);

        // Pending reservation blocks allocating 200.00 (only 100.00 available)
        $this->actingAs($actor)->postJson('/allocations', [
            'sponsor_id' => $sponsor->id,
            'items' => [
                ['sponsorship_id' => $sp->id, 'billing_year' => 2027, 'billing_month' => 4],
                ['sponsorship_id' => $sp->id, 'billing_year' => 2027, 'billing_month' => 5],
            ],
        ])->assertStatus(422);

        // Terminated orphan eligible historical month (2027-05 <= benefit_end_date) succeeds even with inactive sponsor (m-1) and 0.00 association share
        $this->actingAs($actor)->postJson('/allocations', [
            'sponsor_id' => $sponsor->id,
            'items' => [['sponsorship_id' => $sp->id, 'billing_year' => 2027, 'billing_month' => 5]],
        ])->assertCreated();

        // Only 2 treasury internal legs created (0.00 association_general leg omitted)
        $this->assertSame(2, TreasuryTransaction::where('is_internal_transfer', true)->count());
        $this->assertSame(0, TreasuryTransaction::where('fund_bucket', 'association_general')->count());

        // Eligible months endpoint lists only 2027-04 remaining
        $this->actingAs($actor)
            ->getJson("/sponsorships/{$sp->id}/eligible-months")
            ->assertOk()
            ->assertJsonPath('last_covered_month', '2027-05')
            ->assertJsonCount(1, 'uncovered_months')
            ->assertJsonPath('uncovered_months.0.period', '2027-04');
    }

    public function test_authorization_and_allocation_number_collision_retry(): void
    {
        $viewer = $this->userWithPermissions(['allocations.view'], 's3_viewer');
        $actor = $this->userWithPermissions(['receipts.create', 'allocations.view', 'allocations.create'], 's3_retry');
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $this->deposit($sponsor, '200.00', $actor);

        $bracket = AgeBracket::factory()->create(['min_age_years' => 0, 'max_age_years' => 18, 'gender_scope' => 'all', 'is_active' => true]);
        $rate = SponsorshipRate::factory()->approved()->create(['age_bracket_id' => $bracket->id, 'total_amount' => '100.00', 'orphan_share' => '90.00', 'association_share' => '10.00', 'effective_from' => '2027-01-01']);
        $orphan = Orphan::factory()->create(['birth_date' => '2020-01-01', 'benefit_start_date' => '2027-01-01', 'benefit_status' => 'active']);
        $sp = $this->makeSponsorship(['orphan_id' => $orphan->id, 'sponsor_id' => $sponsor->id, 'age_bracket_id' => $bracket->id, 'sponsorship_rate_id' => $rate->id, 'status' => 'active', 'start_date' => '2027-01-01', 'start_billing_year' => 2027, 'start_billing_month' => 1]);

        $this->actingAs($viewer)->postJson('/allocations', [
            'sponsor_id' => $sponsor->id,
            'items' => [['sponsorship_id' => $sp->id, 'billing_year' => 2027, 'billing_month' => 7]],
        ])->assertForbidden();

        // Pre-insert conflicting allocation_number
        SponsorshipAllocation::factory()->create([
            'allocation_number' => 'ALC-2027-000001',
            'sponsor_id' => $sponsor->id,
            'created_by' => $actor->id,
        ]);

        $fakeGenerator = new class extends AllocationNumberGenerator
        {
            public array $attempts = [];

            public function next(?int $year = null, int $attempt = 0): string
            {
                $this->attempts[] = $attempt;

                return $attempt === 0 ? 'ALC-2027-000001' : 'ALC-2027-000002';
            }
        };

        $service = new SponsorshipAllocationService(
            $fakeGenerator,
            app(BillingMonthEligibilityService::class),
            app(SponsorAccountBalance::class),
        );

        $created = $service->allocate([
            'sponsor_id' => $sponsor->id,
            'items' => [['sponsorship_id' => $sp->id, 'billing_year' => 2027, 'billing_month' => 7]],
        ], $actor);

        $this->assertSame([0, 1], $fakeGenerator->attempts);
        $this->assertSame('ALC-2027-000002', $created->allocation_number);
    }
}
