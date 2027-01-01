<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Orphan;
use App\Models\PaymentMethod;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\Role;
use App\Models\Sponsor;
use App\Models\SponsorBalanceDisposition;
use App\Models\Sponsorship;
use App\Models\SponsorshipAllocation;
use App\Models\SponsorshipRate;
use App\Models\TreasuryTransaction;
use App\Models\User;
use App\Services\SponsorAccountBalance;
use App\Support\BusinessTimezone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Phase03IntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function makeUserWithPermissions(array $permissions, string $roleCode): User
    {
        $role = Role::create([
            'code' => $roleCode,
            'name' => $roleCode,
            'description' => 'Test role',
            'permissions' => $permissions,
            'is_system' => false,
        ]);

        return User::factory()->create([
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }

    /**
     * @return array{
     *   bracket: AgeBracket,
     *   rate100: SponsorshipRate,
     *   rate120: SponsorshipRate,
     *   method: PaymentMethod,
     *   sponsor: Sponsor,
     *   orphanA: Orphan,
     *   orphanB: Orphan,
     *   orphanC: Orphan,
     *   spA: Sponsorship,
     *   spB: Sponsorship,
     *   spC: Sponsorship,
     *   billingYear: int,
     *   billingMonth: int,
     *   today: string
     * }
     */
    private function setupFinancialWorld(): array
    {
        $now = BusinessTimezone::now();
        $billingYear = $now->year;
        $billingMonth = $now->month;
        $today = $now->toDateString();

        $creator = User::factory()->create(['is_active' => true]);

        $bracket = AgeBracket::create([
            'name' => 'Int 0-18',
            'min_age_years' => 0,
            'max_age_years' => 18,
            'gender' => 'all',
            'is_active' => true,
        ]);

        $rate100 = SponsorshipRate::create([
            'age_bracket_id' => $bracket->id,
            'total_amount' => '100.00',
            'orphan_share' => '80.00',
            'association_share' => '20.00',
            'effective_from' => sprintf('%04d-01-01', $billingYear - 1),
            'effective_to' => null,
            'status' => 'approved',
            'approved_by' => $creator->id,
            'approved_at' => now(),
            'created_by' => $creator->id,
        ]);

        $bracketHigh = AgeBracket::create([
            'name' => 'Int 19-25',
            'min_age_years' => 19,
            'max_age_years' => 25,
            'gender' => 'all',
            'is_active' => true,
        ]);

        $rate120 = SponsorshipRate::create([
            'age_bracket_id' => $bracketHigh->id,
            'total_amount' => '120.00',
            'orphan_share' => '95.00',
            'association_share' => '25.00',
            'effective_from' => sprintf('%04d-01-01', $billingYear - 1),
            'effective_to' => null,
            'status' => 'approved',
            'approved_by' => $creator->id,
            'approved_at' => now(),
            'created_by' => $creator->id,
        ]);

        $method = PaymentMethod::query()->where('is_active', true)->first()
            ?? PaymentMethod::create(['name' => 'نقداً', 'is_active' => true]);

        $family = Family::factory()->create();
        $sponsor = Sponsor::factory()->create(['status' => 'active']);

        $birthYoung = sprintf('%04d-01-01', $billingYear - 10);
        $birthOlder = sprintf('%04d-01-01', $billingYear - 20);
        $benefitStart = sprintf('%04d-01-01', $billingYear);

        $orphanA = Orphan::factory()->create([
            'family_id' => $family->id,
            'birth_date' => $birthYoung,
            'benefit_status' => 'active',
            'benefit_start_date' => $benefitStart,
            'sponsorship_status' => 'sponsored',
        ]);
        $orphanB = Orphan::factory()->create([
            'family_id' => $family->id,
            'birth_date' => $birthYoung,
            'benefit_status' => 'active',
            'benefit_start_date' => $benefitStart,
            'sponsorship_status' => 'sponsored',
        ]);
        $orphanC = Orphan::factory()->create([
            'family_id' => $family->id,
            'birth_date' => $birthOlder,
            'benefit_status' => 'active',
            'benefit_start_date' => $benefitStart,
            'sponsorship_status' => 'sponsored',
        ]);

        $spA = Sponsorship::create([
            'orphan_id' => $orphanA->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate100->id,
            'sponsorship_type' => 'general',
            'start_date' => $benefitStart,
            'start_billing_year' => $billingYear,
            'start_billing_month' => $billingMonth,
            'status' => 'active',
            'created_by' => $creator->id,
        ]);
        $spB = Sponsorship::create([
            'orphan_id' => $orphanB->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate100->id,
            'sponsorship_type' => 'general',
            'start_date' => $benefitStart,
            'start_billing_year' => $billingYear,
            'start_billing_month' => $billingMonth,
            'status' => 'active',
            'created_by' => $creator->id,
        ]);
        $spC = Sponsorship::create([
            'orphan_id' => $orphanC->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracketHigh->id,
            'sponsorship_rate_id' => $rate120->id,
            'sponsorship_type' => 'general',
            'start_date' => $benefitStart,
            'start_billing_year' => $billingYear,
            'start_billing_month' => $billingMonth,
            'status' => 'active',
            'created_by' => $creator->id,
        ]);

        return compact(
            'bracket',
            'rate100',
            'rate120',
            'method',
            'sponsor',
            'orphanA',
            'orphanB',
            'orphanC',
            'spA',
            'spB',
            'spC',
            'billingYear',
            'billingMonth',
            'today',
        );
    }

    public function test_scenario_a_full_lifecycle_print_timelines_phase04_fk_and_residual_dispositions(): void
    {
        $world = $this->setupFinancialWorld();
        $user = $this->makeUserWithPermissions([
            'sponsors.view',
            'orphans.view',
            'sponsorships.view',
            'receipts.view',
            'receipts.create',
            'receipts.print',
            'allocations.view',
            'allocations.create',
            'allocations.reverse',
            'sponsor_accounts.view',
            'sponsor_accounts.dispose_pending',
            'sponsor_accounts.refund',
            'sponsor_accounts.donate',
        ], 'p03_scenario_a');

        $balanceService = app(SponsorAccountBalance::class);

        // 1. Deposit 520.00
        $depositRes = $this->actingAs($user)->postJson('/receipts', [
            'sponsor_id' => $world['sponsor']->id,
            'payment_method_id' => $world['method']->id,
            'payment_date' => $world['today'],
            'total_amount' => '520.00',
        ]);
        $depositRes->assertCreated();
        $receiptId = $depositRes->json('receipt.id');

        $this->assertSame('520.00', $balanceService->forSponsor($world['sponsor'])['ledger_balance']);

        // 2. Allocate 320.00 (100 + 100 + 120)
        $allocRes = $this->actingAs($user)->postJson('/allocations', [
            'sponsor_id' => $world['sponsor']->id,
            'items' => [
                ['sponsorship_id' => $world['spA']->id, 'billing_year' => $world['billingYear'], 'billing_month' => $world['billingMonth']],
                ['sponsorship_id' => $world['spB']->id, 'billing_year' => $world['billingYear'], 'billing_month' => $world['billingMonth']],
                ['sponsorship_id' => $world['spC']->id, 'billing_year' => $world['billingYear'], 'billing_month' => $world['billingMonth']],
            ],
        ]);
        $allocRes->assertCreated();
        $allocationId = $allocRes->json('allocation.id');

        $bal = $balanceService->forSponsor($world['sponsor']);
        $this->assertSame('200.00', $bal['ledger_balance']);
        $this->assertSame('200.00', $bal['available_to_spend']);

        // Internal transfer balanced & physical cash still 520.00
        $transferLegs = TreasuryTransaction::query()->where('is_internal_transfer', true)->get();
        $this->assertNotEmpty($transferLegs);
        $inSum = $transferLegs->where('direction', 'in')->reduce(fn ($c, $t) => bcadd($c, $t->amount, 2), '0.00');
        $outSum = $transferLegs->where('direction', 'out')->reduce(fn ($c, $t) => bcadd($c, $t->amount, 2), '0.00');
        $this->assertSame($inSum, $outSum);
        $this->assertSame('520.00', TreasuryTransaction::query()->where('is_internal_transfer', false)->where('direction', 'in')->value('amount'));

        // 3. Printable receipt, /allocations/create route resolution & live Inertia timelines
        $this->actingAs($user)->get("/receipts/{$receiptId}/print")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Receipts/Print')
                ->where('receipt.total_amount', '520.00'));

        $this->actingAs($user)->get('/allocations/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Allocations/Create'));

        $this->actingAs($user)->get("/sponsors/{$world['sponsor']->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sponsors/Show')
                ->where('canViewSponsorAccount', true)
                ->where('canViewCoverageTimeline', true)
                ->where('account.available_to_spend', '200.00')
                ->has('coverageTimelines', 3));

        $this->actingAs($user)->get("/orphans/{$world['orphanA']->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orphans/Show')
                ->where('canViewCoverageTimeline', true)
                ->has('coverageTimelines', 1)
                ->has('coverageTimelines.0.covered_months', 1));

        // 4. Phase 04 FK compatibility & rejected allocation reversal when disbursed
        $activeReceiptItem = ReceiptItem::query()
            ->where('allocation_id', $allocationId)
            ->where('orphan_id', $world['orphanA']->id)
            ->where('is_active', true)
            ->firstOrFail();

        $guardian = Guardian::create([
            'orphan_id' => $world['orphanA']->id,
            'full_name' => 'وصي الاختبار',
            'relationship' => 'mother',
            'phone' => '0910000001',
            'effective_from' => $world['today'],
            'is_current' => true,
        ]);

        $disbursementId = DB::table('disbursements')->insertGetId([
            'disbursement_number' => 'DISB-INT-0001',
            'orphan_id' => $world['orphanA']->id,
            'guardian_id' => $guardian->id,
            'payment_method_id' => $world['method']->id,
            'disbursement_date' => $world['today'],
            'total_amount' => $activeReceiptItem->orphan_share,
            'status' => 'posted',
            'created_by' => $user->id,
            'created_at' => now(),
        ]);

        DB::table('disbursement_items')->insert([
            'disbursement_id' => $disbursementId,
            'receipt_item_id' => $activeReceiptItem->id,
            'billing_year' => $world['billingYear'],
            'billing_month' => $world['billingMonth'],
            'amount' => $activeReceiptItem->orphan_share,
            'is_active' => true,
            'created_at' => now(),
        ]);

        // Reversing an allocation that has an active disbursement_items reference must fail with 409
        $this->actingAs($user)->postJson("/allocations/{$allocationId}/reverse", [
            'reversal_reason' => 'محاولة عكس تخصيص مصروف',
        ])->assertStatus(409);

        // 5. Residual 200.00: pending -> cancel -> refund 100.00 -> donation 100.00
        $pendingRes = $this->actingAs($user)->postJson("/sponsors/{$world['sponsor']->id}/dispositions", [
            'disposition_type' => 'pending',
            'decision_date' => $world['today'],
            'amount' => '200.00',
            'reason' => 'قيد انتظار قرار الكفيل',
        ]);
        $pendingRes->assertCreated();
        $pendingId = $pendingRes->json('disposition.id');

        $balAfterPending = $balanceService->forSponsor($world['sponsor']);
        $this->assertSame('200.00', $balAfterPending['pending_reserved']);
        $this->assertSame('0.00', $balAfterPending['available_to_spend']);

        $this->actingAs($user)->postJson("/dispositions/{$pendingId}/cancel", [
            'reason' => 'تراجع عن الحجز المعلق',
        ])->assertOk();

        $balAfterCancel = $balanceService->forSponsor($world['sponsor']);
        $this->assertSame('0.00', $balAfterCancel['pending_reserved']);
        $this->assertSame('200.00', $balAfterCancel['available_to_spend']);

        $this->actingAs($user)->postJson("/sponsors/{$world['sponsor']->id}/dispositions", [
            'disposition_type' => 'refund',
            'decision_date' => $world['today'],
            'amount' => '100.00',
            'payment_method_id' => $world['method']->id,
            'reason' => 'استرداد جزئي للرصيد المتبقي',
        ])->assertCreated();

        $this->assertSame('100.00', $balanceService->forSponsor($world['sponsor'])['ledger_balance']);

        $this->actingAs($user)->postJson("/sponsors/{$world['sponsor']->id}/dispositions", [
            'disposition_type' => 'donation',
            'decision_date' => $world['today'],
            'amount' => '100.00',
            'reason' => 'تبرع صريح من الكفيل',
            'evidence_note' => 'إقرار خطي بتاريخ اليوم',
        ])->assertCreated();

        $finalBal = $balanceService->forSponsor($world['sponsor']);
        $this->assertSame('0.00', $finalBal['ledger_balance']);
        $this->assertSame('0.00', $finalBal['available_to_spend']);

        // Active orphan entitlements and Phase 04 disbursement_items remain completely intact
        $this->assertDatabaseHas('receipt_items', [
            'id' => $activeReceiptItem->id,
            'is_active' => 1,
        ]);
        $this->assertDatabaseHas('disbursement_items', [
            'disbursement_id' => $disbursementId,
            'receipt_item_id' => $activeReceiptItem->id,
            'is_active' => 1,
        ]);
    }

    public function test_scenario_b_unallocate_first_reversal_and_month_release(): void
    {
        $world = $this->setupFinancialWorld();
        $user = $this->makeUserWithPermissions([
            'receipts.create',
            'receipts.reverse',
            'allocations.create',
            'allocations.reverse',
        ], 'p03_scenario_b');

        $balanceService = app(SponsorAccountBalance::class);

        $depositId = $this->actingAs($user)->postJson('/receipts', [
            'sponsor_id' => $world['sponsor']->id,
            'payment_method_id' => $world['method']->id,
            'payment_date' => $world['today'],
            'total_amount' => '200.00',
        ])->assertCreated()->json('receipt.id');

        $allocationId = $this->actingAs($user)->postJson('/allocations', [
            'sponsor_id' => $world['sponsor']->id,
            'items' => [
                ['sponsorship_id' => $world['spA']->id, 'billing_year' => $world['billingYear'], 'billing_month' => $world['billingMonth']],
            ],
        ])->assertCreated()->json('allocation.id');

        // Direct deposit reversal must fail with 409 (Unallocate-First)
        $this->actingAs($user)->postJson("/receipts/{$depositId}/reverse", [
            'reversal_reason' => 'محاولة عكس مباشر قبل فك التخصيص',
        ])->assertStatus(409);

        // Reverse allocation first
        $originalGroupId = TreasuryTransaction::query()
            ->where('reference_type', 'sponsorship_allocation')
            ->where('reference_id', $allocationId)
            ->value('transfer_group_id');
        $this->assertNotNull($originalGroupId);

        $reversalAllocationId = $this->actingAs($user)->postJson("/allocations/{$allocationId}/reverse", [
            'reversal_reason' => 'فك التخصيص أولاً',
        ])->assertCreated()->json('reversal.id');

        $this->assertDatabaseHas('treasury_transactions', [
            'reference_type' => 'sponsorship_allocation',
            'reference_id' => $reversalAllocationId,
            'reversed_transfer_group_id' => $originalGroupId,
        ]);
        $this->assertSame('200.00', $balanceService->forSponsor($world['sponsor'])['available_to_spend']);

        // Now deposit reversal succeeds
        $this->actingAs($user)->postJson("/receipts/{$depositId}/reverse", [
            'reversal_reason' => 'عكس الإيداع بعد فك التخصيص',
        ])->assertCreated();

        $this->assertSame('0.00', $balanceService->forSponsor($world['sponsor'])['ledger_balance']);

        $physicalIn = TreasuryTransaction::query()->where('is_internal_transfer', false)->where('direction', 'in')
            ->get()->reduce(fn ($c, $t) => bcadd($c, $t->amount, 2), '0.00');
        $physicalOut = TreasuryTransaction::query()->where('is_internal_transfer', false)->where('direction', 'out')
            ->get()->reduce(fn ($c, $t) => bcadd($c, $t->amount, 2), '0.00');
        $this->assertSame('0.00', bcsub($physicalIn, $physicalOut, 2));
    }

    public function test_scenario_c_11_permissions_inertia_prop_gating_route_guards_and_no_phase03_delete_routes(): void
    {
        $world = $this->setupFinancialWorld();
        $admin = User::factory()->create([
            'role_id' => Role::query()->where('code', 'system_admin')->value('id'),
            'is_active' => true,
        ]);

        // Seed base records
        $receiptId = $this->actingAs($admin)->postJson('/receipts', [
            'sponsor_id' => $world['sponsor']->id,
            'payment_method_id' => $world['method']->id,
            'payment_date' => $world['today'],
            'total_amount' => '300.00',
        ])->assertCreated()->json('receipt.id');

        $allocationId = $this->actingAs($admin)->postJson('/allocations', [
            'sponsor_id' => $world['sponsor']->id,
            'items' => [
                ['sponsorship_id' => $world['spA']->id, 'billing_year' => $world['billingYear'], 'billing_month' => $world['billingMonth']],
            ],
        ])->assertCreated()->json('allocation.id');

        $pendingId = $this->actingAs($admin)->postJson("/sponsors/{$world['sponsor']->id}/dispositions", [
            'disposition_type' => 'pending',
            'decision_date' => $world['today'],
            'amount' => '50.00',
            'reason' => 'حجز لاختبار الصلاحيات',
        ])->assertCreated()->json('disposition.id');

        // Route shadowing & numeric constraint checks
        $this->actingAs($admin)->get('/allocations/create')->assertOk();
        $this->actingAs($admin)->get('/allocations/invalid')->assertNotFound();
        $this->actingAs($admin)->get('/receipts/invalid')->assertNotFound();

        // M-3: Negative Inertia prop-gating checks
        $sponsorViewer = $this->makeUserWithPermissions(['sponsors.view', 'sponsorships.view'], 'p03_sp_view');
        $this->actingAs($sponsorViewer)->get("/sponsors/{$world['sponsor']->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sponsors/Show')
                ->where('canViewSponsorAccount', false)
                ->where('account', null)
                ->where('transactions', [])
                ->where('dispositions', [])
                ->where('canViewReceipts', false)
                ->where('receipts', [])
                ->where('canViewCoverageTimeline', false)
                ->where('coverageTimelines', []));

        $orphanViewer = $this->makeUserWithPermissions(['orphans.view', 'sponsorships.view'], 'p03_or_view');
        $this->actingAs($orphanViewer)->get("/orphans/{$world['orphanA']->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orphans/Show')
                ->where('canViewCoverageTimeline', false)
                ->where('coverageTimelines', []));

        // Zero-permission user denied across all 11 Phase 03 permissions
        $noPermUser = $this->makeUserWithPermissions(['sponsors.view'], 'p03_none');
        $this->actingAs($noPermUser)->getJson('/receipts')->assertForbidden(); // receipts.view
        $this->actingAs($noPermUser)->postJson('/receipts', [])->assertForbidden(); // receipts.create
        $this->actingAs($noPermUser)->postJson("/receipts/{$receiptId}/reverse", ['reversal_reason' => 'test'])->assertForbidden(); // receipts.reverse
        $this->actingAs($noPermUser)->get("/receipts/{$receiptId}/print")->assertForbidden(); // receipts.print
        $this->actingAs($noPermUser)->getJson('/allocations')->assertForbidden(); // allocations.view
        $this->actingAs($noPermUser)->get('/allocations/create')->assertForbidden(); // allocations.create
        $this->actingAs($noPermUser)->postJson('/allocations', [])->assertForbidden(); // allocations.create
        $this->actingAs($noPermUser)->postJson("/allocations/{$allocationId}/reverse", ['reversal_reason' => 'test'])->assertForbidden(); // allocations.reverse
        $this->actingAs($noPermUser)->getJson("/sponsors/{$world['sponsor']->id}/account")->assertForbidden(); // sponsor_accounts.view
        $this->actingAs($noPermUser)->postJson("/sponsors/{$world['sponsor']->id}/dispositions", ['disposition_type' => 'pending'])->assertForbidden(); // sponsor_accounts.dispose_pending
        $this->actingAs($noPermUser)->postJson("/dispositions/{$pendingId}/cancel", ['reason' => 'test'])->assertForbidden(); // sponsor_accounts.dispose_pending
        $this->actingAs($noPermUser)->postJson("/dispositions/{$pendingId}/execute", ['disposition_type' => 'refund'])->assertForbidden(); // sponsor_accounts.refund
        $this->actingAs($noPermUser)->postJson("/dispositions/{$pendingId}/execute", ['disposition_type' => 'donation'])->assertForbidden(); // sponsor_accounts.donate

        // Explicit positive checks for each of the 11 permissions
        $this->actingAs($this->makeUserWithPermissions(['receipts.view'], 'p_rv'))->getJson('/receipts')->assertOk();
        $this->actingAs($this->makeUserWithPermissions(['receipts.print'], 'p_rp'))->get("/receipts/{$receiptId}/print")->assertOk();
        $this->actingAs($this->makeUserWithPermissions(['allocations.view'], 'p_av'))->getJson('/allocations')->assertOk();
        $this->actingAs($this->makeUserWithPermissions(['allocations.create'], 'p_ac'))->get('/allocations/create')->assertOk();
        $this->actingAs($this->makeUserWithPermissions(['sponsor_accounts.view'], 'p_sav'))->getJson("/sponsors/{$world['sponsor']->id}/account")->assertOk();

        $this->actingAs($this->makeUserWithPermissions(['receipts.create'], 'p_rc'))
            ->postJson('/receipts', [
                'sponsor_id' => $world['sponsor']->id,
                'payment_method_id' => $world['method']->id,
                'payment_date' => $world['today'],
                'total_amount' => '100.00',
            ])->assertCreated();

        $this->actingAs($this->makeUserWithPermissions(['sponsor_accounts.dispose_pending'], 'p_dp'))
            ->postJson("/dispositions/{$pendingId}/cancel", ['reason' => 'إلغاء مصرح'])
            ->assertOk();

        $this->actingAs($this->makeUserWithPermissions(['sponsor_accounts.refund'], 'p_rf'))
            ->postJson("/sponsors/{$world['sponsor']->id}/dispositions", [
                'disposition_type' => 'refund',
                'decision_date' => $world['today'],
                'amount' => '50.00',
                'payment_method_id' => $world['method']->id,
                'reason' => 'استرداد مصرح',
            ])->assertCreated();

        $this->actingAs($this->makeUserWithPermissions(['sponsor_accounts.donate'], 'p_dn'))
            ->postJson("/sponsors/{$world['sponsor']->id}/dispositions", [
                'disposition_type' => 'donation',
                'decision_date' => $world['today'],
                'amount' => '50.00',
                'reason' => 'تبرع مصرح',
                'evidence_note' => 'موافقة خطية',
            ])->assertCreated();

        $this->actingAs($this->makeUserWithPermissions(['allocations.reverse'], 'p_ar'))
            ->postJson("/allocations/{$allocationId}/reverse", ['reversal_reason' => 'عكس تخصيص مصرح'])
            ->assertCreated();

        $this->actingAs($this->makeUserWithPermissions(['receipts.reverse'], 'p_rr'))
            ->postJson("/receipts/{$receiptId}/reverse", ['reversal_reason' => 'عكس إيصال مصرح'])
            ->assertCreated();

        // Phase 03-specific DELETE route check
        $phase03Patterns = [
            '#^receipts#',
            '#^allocations#',
            '#^sponsors/\{sponsor\}/(account|dispositions)#',
            '#^dispositions#',
            '#^sponsorships/\{sponsorship\}/eligible-months#',
        ];

        $phase03DeleteRoutes = [];
        foreach (Route::getRoutes() as $route) {
            if (! in_array('DELETE', $route->methods(), true)) {
                continue;
            }
            foreach ($phase03Patterns as $pattern) {
                if (preg_match($pattern, $route->uri()) === 1) {
                    $phase03DeleteRoutes[] = $route->uri();
                }
            }
        }

        $this->assertSame([], $phase03DeleteRoutes, 'Phase 03 must not register any DELETE routes.');
    }
}
