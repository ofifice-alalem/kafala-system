<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\Guardian;
use App\Models\Orphan;
use App\Models\PaymentMethod;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\Role;
use App\Models\Sponsor;
use App\Models\SponsorAccountTransaction;
use App\Models\SponsorBalanceDisposition;
use App\Models\Sponsorship;
use App\Models\SponsorshipAllocation;
use App\Models\SponsorshipRate;
use App\Models\TreasuryTransaction;
use App\Models\User;
use App\Services\SponsorAccountBalance;
use App\Services\SponsorDepositService;
use App\Services\SponsorshipAllocationService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FinancialReversalsTest extends TestCase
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

    private function setupDepositAndAllocation(User $actor, string $depositAmount = '300.00'): array
    {
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $method = PaymentMethod::first() ?? PaymentMethod::create(['name' => 'نقدي', 'is_active' => true]);

        $receipt = app(SponsorDepositService::class)->deposit([
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $method->id,
            'payment_date' => '2027-07-01',
            'total_amount' => $depositAmount,
        ], $actor);

        $bracket = AgeBracket::factory()->create(['min_age_years' => 0, 'max_age_years' => 18, 'gender_scope' => 'all', 'is_active' => true]);
        $rate = SponsorshipRate::factory()->approved()->create([
            'age_bracket_id' => $bracket->id,
            'total_amount' => '100.00',
            'orphan_share' => '90.00',
            'association_share' => '10.00',
            'effective_from' => '2027-01-01',
        ]);
        $orphan = Orphan::factory()->create([
            'birth_date' => '2020-01-01',
            'benefit_start_date' => '2027-01-01',
            'benefit_status' => 'active',
        ]);
        $sponsorship = Sponsorship::create([
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'duration_label' => null,
            'legacy_serial' => null,
            'start_date' => '2027-01-01',
            'end_date' => null,
            'start_billing_year' => 2027,
            'start_billing_month' => 1,
            'status' => 'active',
            'end_reason' => null,
            'created_by' => $actor->id,
            'notes' => null,
        ]);

        $allocation = app(SponsorshipAllocationService::class)->allocate([
            'sponsor_id' => $sponsor->id,
            'items' => [
                ['sponsorship_id' => $sponsorship->id, 'billing_year' => 2027, 'billing_month' => 7],
            ],
        ], $actor);

        return [$sponsor, $method, $receipt, $orphan, $sponsorship, $allocation];
    }

    public function test_unallocate_first_then_deposit_reversal_restores_zero_balance_and_cash_and_frees_month(): void
    {
        // Creator holds both reversal permissions -> allowed without second-user approval.
        $actor = $this->userWithPermissions(
            ['receipts.create', 'receipts.reverse', 'allocations.create', 'allocations.reverse', 'sponsor_accounts.view'],
            's4_full',
        );

        [$sponsor, $method, $receipt, $orphan, $sponsorship, $allocation] = $this->setupDepositAndAllocation($actor, '100.00');

        // 1. Direct deposit reversal while allocated MUST fail with HTTP 409 (Unallocate-First).
        $this->actingAs($actor)->postJson("/receipts/{$receipt->id}/reverse", [
            'reversal_reason' => 'محاولة عكس مباشر قبل فك التخصيص',
        ])->assertStatus(409);

        $originalGroupId = TreasuryTransaction::where('transaction_type', 'allocation_transfer')
            ->where('reference_id', $allocation->id)
            ->value('transfer_group_id');

        // 2. Full allocation reversal succeeds.
        $allocRevResp = $this->actingAs($actor)->postJson("/allocations/{$allocation->id}/reverse", [
            'reversal_reason' => 'خطأ في اختيار الشهر',
        ]);

        $allocRevResp->assertCreated()
            ->assertJsonPath('reversal.reversed_allocation_id', $allocation->id)
            ->assertJsonPath('reversal.total_amount', '100.00')
            ->assertJsonPath('reversal.status', 'posted');

        $reversalAllocationId = $allocRevResp->json('reversal.id');

        $this->assertSame('reversed', $allocation->fresh()->status);
        $this->assertSame(0, ReceiptItem::where('allocation_id', $allocation->id)->where('is_active', true)->count());

        // Ledger credit references reversal allocation row ID.
        $this->assertDatabaseHas('sponsor_account_transactions', [
            'sponsor_id' => $sponsor->id,
            'transaction_type' => 'allocation_reversal',
            'direction' => 'credit',
            'amount' => '100.00',
            'reference_type' => 'sponsorship_allocation',
            'reference_id' => $reversalAllocationId,
        ]);

        // Reversal internal treasury transfer legs link to original transfer_group_id and balance to 0.
        $reversalLegs = TreasuryTransaction::where('transaction_type', 'allocation_reversal')
            ->where('reference_id', $reversalAllocationId)
            ->get();
        $this->assertCount(3, $reversalLegs);
        $this->assertTrue($reversalLegs->every(fn ($l) => $l->reversed_transfer_group_id === $originalGroupId && $l->transfer_group_id !== $originalGroupId));
        $this->assertSame('100.00', $reversalLegs->where('direction', 'in')->reduce(fn ($c, $l) => bcadd($c, (string) $l->amount, 2), '0.00'));
        $this->assertSame('100.00', $reversalLegs->where('direction', 'out')->reduce(fn ($c, $l) => bcadd($c, (string) $l->amount, 2), '0.00'));

        // Reversing already-reversed allocation or reversing the reversal row fails with 409.
        $this->actingAs($actor)->postJson("/allocations/{$allocation->id}/reverse", [
            'reversal_reason' => 'تكرار عكس الأصلي',
        ])->assertStatus(409);
        $this->actingAs($actor)->postJson("/allocations/{$reversalAllocationId}/reverse", [
            'reversal_reason' => 'محاولة عكس سجل عكس',
        ])->assertStatus(409);

        // 3. Reversed deposit is now blocked if pending_reserved consumes part of available_to_spend.
        $pending = SponsorBalanceDisposition::factory()->create([
            'sponsor_id' => $sponsor->id,
            'disposition_type' => 'pending',
            'status' => 'pending',
            'amount' => '20.00',
            'created_by' => $actor->id,
        ]);
        $this->actingAs($actor)->postJson("/receipts/{$receipt->id}/reverse", [
            'reversal_reason' => 'محجوز جزئياً',
        ])->assertStatus(409);
        $pending->update(['status' => 'cancelled']);

        // 4. Now full deposit reversal succeeds and restores balance & net physical cash to 0.00.
        $recRevResp = $this->actingAs($actor)->postJson("/receipts/{$receipt->id}/reverse", [
            'reversal_reason' => 'إعادة المبلغ للكفيل',
        ]);

        $recRevResp->assertCreated()
            ->assertJsonPath('reversal.reversed_receipt_id', $receipt->id)
            ->assertJsonPath('reversal.total_amount', '100.00')
            ->assertJsonPath('reversal.status', 'posted');

        $reversalReceiptId = $recRevResp->json('reversal.id');

        $this->assertSame('reversed', $receipt->fresh()->status);
        $this->assertSame([
            'ledger_balance' => '0.00',
            'pending_reserved' => '0.00',
            'available_to_spend' => '0.00',
        ], app(SponsorAccountBalance::class)->forSponsor($sponsor));

        $cashIn = TreasuryTransaction::where('is_internal_transfer', false)->where('direction', 'in')->get()->reduce(fn ($c, $l) => bcadd($c, (string) $l->amount, 2), '0.00');
        $cashOut = TreasuryTransaction::where('is_internal_transfer', false)->where('direction', 'out')->get()->reduce(fn ($c, $l) => bcadd($c, (string) $l->amount, 2), '0.00');
        $this->assertSame('100.00', $cashIn);
        $this->assertSame('100.00', $cashOut);

        $this->assertDatabaseHas('sponsor_account_transactions', [
            'sponsor_id' => $sponsor->id,
            'transaction_type' => 'deposit_reversal',
            'direction' => 'debit',
            'reference_type' => 'receipt',
            'reference_id' => $reversalReceiptId,
        ]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'allocation.reversed', 'entity_id' => $allocation->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'receipt.reversed', 'entity_id' => $receipt->id]);

        // Reversing already-reversed receipt or reversal row fails with 409.
        $this->actingAs($actor)->postJson("/receipts/{$receipt->id}/reverse", ['reversal_reason' => 'تكرار'])->assertStatus(409);
        $this->actingAs($actor)->postJson("/receipts/{$reversalReceiptId}/reverse", ['reversal_reason' => 'عكس العكس'])->assertStatus(409);

        // 5. Freed month (2027-07) can now be re-allocated cleanly after a new deposit.
        app(SponsorDepositService::class)->deposit([
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $method->id,
            'payment_date' => '2027-07-05',
            'total_amount' => '100.00',
        ], $actor);

        $this->actingAs($actor)->postJson('/allocations', [
            'sponsor_id' => $sponsor->id,
            'items' => [['sponsorship_id' => $sponsorship->id, 'billing_year' => 2027, 'billing_month' => 7]],
        ])->assertCreated();
    }

    public function test_allocation_reversal_is_blocked_when_any_line_is_disbursed_in_phase_04(): void
    {
        $actor = $this->userWithPermissions(
            ['receipts.create', 'allocations.create', 'allocations.reverse'],
            's4_disb',
        );
        [$sponsor, $method, $receipt, $orphan, $sponsorship, $allocation] = $this->setupDepositAndAllocation($actor, '100.00');
        $item = ReceiptItem::where('allocation_id', $allocation->id)->firstOrFail();
        $guardian = Guardian::factory()->create(['orphan_id' => $orphan->id, 'is_current' => true]);

        $disbursementId = DB::table('disbursements')->insertGetId([
            'disbursement_number' => 'DSB-2027-9001',
            'orphan_id' => $orphan->id,
            'guardian_id' => $guardian->id,
            'payment_method_id' => $method->id,
            'disbursement_date' => '2027-07-10',
            'total_amount' => '90.00',
            'status' => 'posted',
            'created_by' => $actor->id,
            'created_at' => now(),
        ]);
        DB::table('disbursement_items')->insert([
            'disbursement_id' => $disbursementId,
            'receipt_item_id' => $item->id,
            'billing_year' => 2027,
            'billing_month' => 7,
            'amount' => '90.00',
            'is_active' => 1,
            'created_at' => now(),
        ]);

        $this->actingAs($actor)->postJson("/allocations/{$allocation->id}/reverse", [
            'reversal_reason' => 'محاولة عكس تخصيص مصروف',
        ])->assertStatus(409);

        $this->assertSame('posted', $allocation->fresh()->status);
        $this->assertTrue($item->fresh()->is_active);
    }

    public function test_reversal_permissions_are_independent_and_reason_is_mandatory(): void
    {
        $creator = $this->userWithPermissions(['receipts.create', 'allocations.create'], 's4_creator');
        $onlyReceiptRev = $this->userWithPermissions(['receipts.reverse'], 's4_rec_rev');
        $onlyAllocRev = $this->userWithPermissions(['allocations.reverse'], 's4_alloc_rev');

        [$sponsor, $method, $receipt, $orphan, $sponsorship, $allocation] = $this->setupDepositAndAllocation($creator, '200.00');

        // receipts.reverse cannot reverse allocations
        $this->actingAs($onlyReceiptRev)->postJson("/allocations/{$allocation->id}/reverse", [
            'reversal_reason' => 'غير مصرح',
        ])->assertForbidden();

        // allocations.reverse cannot reverse receipts
        $this->actingAs($onlyAllocRev)->postJson("/receipts/{$receipt->id}/reverse", [
            'reversal_reason' => 'غير مصرح',
        ])->assertForbidden();

        // Missing reason -> 422
        $this->actingAs($onlyAllocRev)->postJson("/allocations/{$allocation->id}/reverse", [
            'reversal_reason' => '',
        ])->assertStatus(422)->assertJsonValidationErrors(['reversal_reason']);
        $this->actingAs($onlyReceiptRev)->postJson("/receipts/{$receipt->id}/reverse", [
            'reversal_reason' => '',
        ])->assertStatus(422)->assertJsonValidationErrors(['reversal_reason']);
    }
}
