<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\Family;
use App\Models\Orphan;
use App\Models\PaymentMethod;
use App\Models\ReceiptItem;
use App\Models\Role;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\SponsorshipRate;
use App\Models\TreasuryTransaction;
use App\Models\User;
use App\Services\SponsorAccountBalance;
use App\Support\CoverageTimelineBuilder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Amendment202702Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow(Carbon::parse('2027-01-15 10:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array{actor: User, sponsor: Sponsor, orphan: Orphan, sponsorship: Sponsorship, bracket: AgeBracket, rate100: SponsorshipRate, method: PaymentMethod}
     */
    private function makeWorld(): array
    {
        $role = Role::create([
            'code' => 'am2_tester',
            'name' => 'AM2 Tester',
            'description' => 'Test role for AMENDMENT-2027-02',
            'permissions' => [
                'receipts.create',
                'allocations.view',
                'allocations.create',
                'allocations.reverse',
                'sponsor_accounts.view',
            ],
            'is_system' => false,
        ]);

        $actor = User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
        $approver = User::factory()->create(['is_active' => true]);

        $bracket = AgeBracket::create([
            'name' => 'AM2 0-18',
            'min_age_years' => 0,
            'max_age_years' => 18,
            'gender_scope' => 'all',
            'is_active' => true,
        ]);

        $rate100 = SponsorshipRate::create([
            'age_bracket_id' => $bracket->id,
            'total_amount' => '100.00',
            'orphan_share' => '80.00',
            'association_share' => '20.00',
            'effective_from' => '2026-01-01',
            'effective_to' => null,
            'status' => 'approved',
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'created_by' => $actor->id,
        ]);

        $method = PaymentMethod::query()->where('is_active', true)->first()
            ?? PaymentMethod::create(['name' => 'نقداً', 'is_active' => true]);

        $family = Family::factory()->create();
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $orphan = Orphan::factory()->create([
            'family_id' => $family->id,
            'birth_date' => '2020-01-01',
            'benefit_status' => 'active',
            'benefit_start_date' => '2026-01-01',
            'sponsorship_status' => 'sponsored',
        ]);

        $sponsorship = Sponsorship::create([
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate100->id,
            'sponsorship_type' => 'general',
            'start_date' => '2026-01-01',
            'start_billing_year' => 2026,
            'start_billing_month' => 1,
            'status' => 'active',
            'created_by' => $actor->id,
        ]);

        return compact('actor', 'sponsor', 'orphan', 'sponsorship', 'bracket', 'rate100', 'method');
    }

    public function test_future_allocation_shortfall_top_up_surplus_frozen_past_and_reversal_order(): void
    {
        $w = $this->makeWorld();
        $balanceService = app(SponsorAccountBalance::class);

        // Deposit 1000.00
        $this->actingAs($w['actor'])->postJson('/receipts', [
            'sponsor_id' => $w['sponsor']->id,
            'payment_method_id' => $w['method']->id,
            'payment_date' => '2027-01-15',
            'total_amount' => '1000.00',
        ])->assertCreated();

        // AM2-AC1: Allocate past month (2026-12), current month (2027-01), and future months (2027-02..2027-05 & 2028-02)
        $baseAllocId = $this->actingAs($w['actor'])->postJson('/allocations', [
            'sponsor_id' => $w['sponsor']->id,
            'items' => [
                ['sponsorship_id' => $w['sponsorship']->id, 'billing_year' => 2026, 'billing_month' => 12],
                ['sponsorship_id' => $w['sponsorship']->id, 'billing_year' => 2027, 'billing_month' => 2],
                ['sponsorship_id' => $w['sponsorship']->id, 'billing_year' => 2027, 'billing_month' => 3],
                ['sponsorship_id' => $w['sponsorship']->id, 'billing_year' => 2027, 'billing_month' => 4],
                ['sponsorship_id' => $w['sponsorship']->id, 'billing_year' => 2027, 'billing_month' => 5],
                ['sponsorship_id' => $w['sponsorship']->id, 'billing_year' => 2028, 'billing_month' => 2],
            ],
        ])->assertCreated()->json('allocation.id');

        // Confirm annual timeline returns exact paid amount after save
        $annual2027 = $this->actingAs($w['actor'])
            ->getJson("/sponsorships/{$w['sponsorship']->id}/eligible-months?year=2027")
            ->assertOk()
            ->json('annual_months');

        $apr = collect($annual2027)->firstWhere('billing_month', 4);
        $this->assertSame('covered', $apr['state']);
        $this->assertSame('100.00', $apr['paid_amount']);
        $this->assertTrue($apr['is_future']);

        // AM2-AC2: Raise approved rate from 100.00 to 130.00 effective 2027-04-01
        $w['rate100']->update(['effective_to' => '2027-03-31']);
        $approver = User::factory()->create(['is_active' => true]);
        $rate130 = SponsorshipRate::create([
            'age_bracket_id' => $w['bracket']->id,
            'total_amount' => '130.00',
            'orphan_share' => '100.00',
            'association_share' => '30.00',
            'effective_from' => '2027-04-01',
            'effective_to' => null,
            'status' => 'approved',
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'created_by' => $w['actor']->id,
        ]);

        // Balance is untouched by rate rise (no debt)
        $this->assertSame('400.00', $balanceService->forSponsor($w['sponsor'])['ledger_balance']);

        $annual2027AfterRise = $this->actingAs($w['actor'])
            ->getJson("/sponsorships/{$w['sponsorship']->id}/eligible-months?year=2027")
            ->assertOk()
            ->json('annual_months');

        $aprRise = collect($annual2027AfterRise)->firstWhere('billing_month', 4);
        $mayRise = collect($annual2027AfterRise)->firstWhere('billing_month', 5);
        $this->assertSame('shortfall', $aprRise['state']);
        $this->assertSame('30.00', $aprRise['remaining']);
        $this->assertSame('shortfall', $mayRise['state']);
        $this->assertSame('30.00', $mayRise['remaining']);

        // AM2-AC5: Past month (2026-12) stays frozen at stored snapshot
        $annual2026 = $this->actingAs($w['actor'])
            ->getJson("/sponsorships/{$w['sponsorship']->id}/eligible-months?year=2026")
            ->assertOk()
            ->json('annual_months');
        $dec2026 = collect($annual2026)->firstWhere('billing_month', 12);
        $this->assertSame('covered', $dec2026['state']);
        $this->assertSame('0.00', $dec2026['remaining']);

        // AM2-AC3: Over-top-up rejected 422
        $aprBaseId = $aprRise['base_item_id'];
        $this->actingAs($w['actor'])->postJson('/allocations/top-up', [
            'base_item_id' => $aprBaseId,
            'amount' => '35.00',
        ])->assertStatus(422);

        // Partial top-ups: 10.00 then 20.00 complete April
        $topUp1Id = $this->actingAs($w['actor'])->postJson('/allocations/top-up', [
            'base_item_id' => $aprBaseId,
            'amount' => '10.00',
        ])->assertCreated()->json('allocation.id');

        $topUp2Id = $this->actingAs($w['actor'])->postJson('/allocations/top-up', [
            'base_item_id' => $aprBaseId,
            'amount' => '20.00',
        ])->assertCreated()->json('allocation.id');

        // Confirm balanced internal transfer on top-up
        $legs = TreasuryTransaction::query()
            ->where('reference_type', 'sponsorship_allocation')
            ->where('reference_id', $topUp2Id)
            ->get();
        $this->assertSame(
            $legs->where('direction', 'in')->reduce(fn ($c, $t) => bcadd($c, $t->amount, 2), '0.00'),
            $legs->where('direction', 'out')->reduce(fn ($c, $t) => bcadd($c, $t->amount, 2), '0.00'),
        );

        // Top-up on now-covered month rejected 422
        $this->actingAs($w['actor'])->postJson('/allocations/top-up', [
            'base_item_id' => $aprBaseId,
            'amount' => '1.00',
        ])->assertStatus(422);

        // Confirm CoverageTimelineBuilder aggregates base (100.00) + top_up (30.00) = 130.00 (never 30.00)
        // and exposes shortfall, surplus, and future-paid states accurately.
        $timelines = app(CoverageTimelineBuilder::class)->forSponsorships(collect([$w['sponsorship']->fresh()]));
        $aprAgg = collect($timelines[0]['covered_months'])->firstWhere('period', '2027-04');
        $mayAgg = collect($timelines[0]['covered_months'])->firstWhere('period', '2027-05');
        $this->assertSame('130.00', $aprAgg['total_amount']);
        $this->assertSame('covered', $aprAgg['state']);
        $this->assertTrue($aprAgg['is_future']);
        $this->assertSame('100.00', $mayAgg['total_amount']);
        $this->assertSame('shortfall', $mayAgg['state']);
        $this->assertSame('30.00', $mayAgg['remaining']);

        // AM2-AC6: Cannot reverse base allocation while external active top-ups exist (409)
        $this->actingAs($w['actor'])->postJson("/allocations/{$baseAllocId}/reverse", [
            'reversal_reason' => 'محاولة عكس الأساسي قبل التكميلي',
        ])->assertStatus(409);

        // Reversing both top-ups first allows reversing the base allocation
        $this->actingAs($w['actor'])->postJson("/allocations/{$topUp1Id}/reverse", [
            'reversal_reason' => 'عكس التكميلي الأول',
        ])->assertCreated();
        $this->actingAs($w['actor'])->postJson("/allocations/{$topUp2Id}/reverse", [
            'reversal_reason' => 'عكس التكميلي الثاني',
        ])->assertCreated();

        // AM2-AC4: Price drop (100 -> 80) on March keeps month covered with surplus 20.00
        $w['rate100']->update(['effective_to' => '2027-02-28']);
        SponsorshipRate::create([
            'age_bracket_id' => $w['bracket']->id,
            'total_amount' => '80.00',
            'orphan_share' => '65.00',
            'association_share' => '15.00',
            'effective_from' => '2027-03-01',
            'effective_to' => '2027-03-31',
            'status' => 'approved',
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'created_by' => $w['actor']->id,
        ]);

        $annualAfterDrop = $this->actingAs($w['actor'])
            ->getJson("/sponsorships/{$w['sponsorship']->id}/eligible-months?year=2027")
            ->assertOk()
            ->json('annual_months');
        $marDrop = collect($annualAfterDrop)->firstWhere('billing_month', 3);
        $this->assertSame('covered', $marDrop['state']);
        $this->assertSame('20.00', $marDrop['surplus']);

        // Now base allocation can be reversed cleanly
        $this->actingAs($w['actor'])->postJson("/allocations/{$baseAllocId}/reverse", [
            'reversal_reason' => 'عكس الأساسي بعد عكس التكميلي',
        ])->assertCreated();

        $this->assertSame(0, ReceiptItem::query()->where('allocation_id', $baseAllocId)->where('is_active', true)->count());
    }

    public function test_am2_s1_migration_down_guard_blocks_rollback_when_top_up_rows_exist(): void
    {
        $w = $this->makeWorld();

        $this->actingAs($w['actor'])->postJson('/receipts', [
            'sponsor_id' => $w['sponsor']->id,
            'payment_method_id' => $w['method']->id,
            'payment_date' => '2027-01-15',
            'total_amount' => '300.00',
        ])->assertCreated();

        $this->actingAs($w['actor'])->postJson('/allocations', [
            'sponsor_id' => $w['sponsor']->id,
            'items' => [
                ['sponsorship_id' => $w['sponsorship']->id, 'billing_year' => 2027, 'billing_month' => 4],
            ],
        ])->assertCreated();

        $baseItem = ReceiptItem::query()
            ->where('orphan_id', $w['orphan']->id)
            ->where('billing_year', 2027)
            ->where('billing_month', 4)
            ->where('line_kind', 'base')
            ->firstOrFail();

        $w['rate100']->update(['effective_to' => '2027-03-31']);
        $approver = User::factory()->create(['is_active' => true]);
        SponsorshipRate::create([
            'age_bracket_id' => $w['bracket']->id,
            'total_amount' => '130.00',
            'orphan_share' => '100.00',
            'association_share' => '30.00',
            'effective_from' => '2027-04-01',
            'effective_to' => null,
            'status' => 'approved',
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'created_by' => $w['actor']->id,
        ]);

        $this->actingAs($w['actor'])->postJson('/allocations/top-up', [
            'base_item_id' => $baseItem->id,
            'amount' => '30.00',
        ])->assertCreated();

        $topUpCountBefore = ReceiptItem::query()->where('line_kind', 'top_up')->count();
        $this->assertSame(1, $topUpCountBefore);

        $migration = require database_path('migrations/2027_01_03_000001_amend_receipt_items_for_top_up.php');

        try {
            $migration->down();
            $this->fail('Expected RuntimeException when rolling back AM2-S1 with existing top_up rows.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('top_up rows exist', $e->getMessage());
        }

        $this->assertSame($topUpCountBefore, ReceiptItem::query()->where('line_kind', 'top_up')->count());
        $this->assertDatabaseHas('receipt_items', [
            'id' => $baseItem->id,
            'line_kind' => 'base',
            'is_active' => 1,
        ]);
    }
}
