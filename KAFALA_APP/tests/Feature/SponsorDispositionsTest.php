<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\Orphan;
use App\Models\PaymentMethod;
use App\Models\ReceiptItem;
use App\Models\Role;
use App\Models\Sponsor;
use App\Models\SponsorBalanceDisposition;
use App\Models\Sponsorship;
use App\Models\SponsorshipRate;
use App\Models\TreasuryTransaction;
use App\Models\User;
use App\Services\SponsorAccountBalance;
use App\Services\SponsorDepositService;
use App\Services\SponsorDispositionService;
use App\Services\SponsorshipAllocationService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SponsorDispositionsTest extends TestCase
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

    private function activePaymentMethod(): PaymentMethod
    {
        return PaymentMethod::first() ?? PaymentMethod::create(['name' => 'نقدي', 'is_active' => true]);
    }

    private function deposit(Sponsor $sponsor, string $amount, User $actor): void
    {
        app(SponsorDepositService::class)->deposit([
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $this->activePaymentMethod()->id,
            'payment_date' => '2027-07-01',
            'total_amount' => $amount,
        ], $actor);
    }

    public function test_multiple_pending_reservations_execute_as_refund_and_donation_and_cancel_once(): void
    {
        $actor = $this->userWithPermissions([
            'receipts.create',
            'sponsor_accounts.view',
            'sponsor_accounts.dispose_pending',
            'sponsor_accounts.refund',
            'sponsor_accounts.donate',
        ], 's5_full');
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $method = $this->activePaymentMethod();
        $this->deposit($sponsor, '300.00', $actor);

        // m-1: Create two pending dispositions P1 (120.00) and P2 (100.00); leaves available_to_spend = 80.00
        $p1Resp = $this->actingAs($actor)->postJson("/sponsors/{$sponsor->id}/dispositions", [
            'disposition_type' => 'pending',
            'decision_date' => '2027-07-10',
            'amount' => '120.00',
            'reason' => 'بانتظار رد الكفيل للجزء الأول',
        ]);
        $p1Resp->assertCreated()
            ->assertJsonPath('disposition.disposition_type', 'pending')
            ->assertJsonPath('disposition.status', 'pending');
        $p1Id = $p1Resp->json('disposition.id');

        $p2Resp = $this->actingAs($actor)->postJson("/sponsors/{$sponsor->id}/dispositions", [
            'disposition_type' => 'pending',
            'decision_date' => '2027-07-10',
            'amount' => '100.00',
            'reason' => 'بانتظار رد الكفيل للجزء الثاني',
        ]);
        $p2Resp->assertCreated();
        $p2Id = $p2Resp->json('disposition.id');

        // Zero ledger/treasury movement on pending creation.
        $this->assertSame(1, TreasuryTransaction::count());
        $this->assertSame([
            'ledger_balance' => '300.00',
            'pending_reserved' => '220.00',
            'available_to_spend' => '80.00',
        ], app(SponsorAccountBalance::class)->forSponsor($sponsor));

        // Third pending of 90.00 fails because only 80.00 is available.
        $this->actingAs($actor)->postJson("/sponsors/{$sponsor->id}/dispositions", [
            'disposition_type' => 'pending',
            'decision_date' => '2027-07-10',
            'amount' => '90.00',
            'reason' => 'يتجاوز المتاح',
        ])->assertStatus(422);

        // Execute P1 as refund (NM-1: transitions disposition_type 'pending' -> 'refund').
        // Missing payment_method_id -> 422 and P1 reservation remains intact!
        $this->actingAs($actor)->postJson("/dispositions/{$p1Id}/execute", [
            'disposition_type' => 'refund',
            'reason' => 'طلب استرداد نقدي',
        ])->assertStatus(422);
        $this->assertSame('pending', SponsorBalanceDisposition::findOrFail($p1Id)->status);

        $this->actingAs($actor)->postJson("/dispositions/{$p1Id}/execute", [
            'disposition_type' => 'refund',
            'payment_method_id' => $method->id,
            'transaction_reference' => 'BANK-7788',
            'reason' => 'استرداد مؤكد للكفيل',
        ])->assertOk()
            ->assertJsonPath('disposition.disposition_type', 'refund')
            ->assertJsonPath('disposition.status', 'executed');

        // P2 reservation MUST still be fully covered (ledger = 180.00, pending = 100.00, available = 80.00).
        $this->assertSame([
            'ledger_balance' => '180.00',
            'pending_reserved' => '100.00',
            'available_to_spend' => '80.00',
        ], app(SponsorAccountBalance::class)->forSponsor($sponsor));

        // Duplicate execute or cancel on P1 rejected with 409.
        $this->actingAs($actor)->postJson("/dispositions/{$p1Id}/execute", [
            'disposition_type' => 'refund',
            'payment_method_id' => $method->id,
        ])->assertStatus(409);
        $this->actingAs($actor)->postJson("/dispositions/{$p1Id}/cancel", [
            'reason' => 'لا يمكن إلغاء منفّذ',
        ])->assertStatus(409);

        // Execute P2 as donation (NM-1: transitions disposition_type 'pending' -> 'donation').
        // Missing evidence_note -> 422 and P2 stays pending!
        $this->actingAs($actor)->postJson("/dispositions/{$p2Id}/execute", [
            'disposition_type' => 'donation',
            'reason' => 'تبرع مؤكد',
        ])->assertStatus(422);
        $this->assertSame('pending', SponsorBalanceDisposition::findOrFail($p2Id)->status);

        $this->actingAs($actor)->postJson("/dispositions/{$p2Id}/execute", [
            'disposition_type' => 'donation',
            'evidence_note' => 'موافقة خطية رقم 44/2027',
            'reason' => 'تبرع للجمعية بموافقة صريحة',
        ])->assertOk()
            ->assertJsonPath('disposition.disposition_type', 'donation')
            ->assertJsonPath('disposition.status', 'executed');

        // Final sponsor balance = 80.00 (ledger=80, pending=0, available=80).
        $this->assertSame([
            'ledger_balance' => '80.00',
            'pending_reserved' => '0.00',
            'available_to_spend' => '80.00',
        ], app(SponsorAccountBalance::class)->forSponsor($sponsor));

        // Treasury donation legs are balanced internal transfers sharing one transfer_group_id.
        $donationLegs = TreasuryTransaction::where('transaction_type', 'sponsor_donation')->get();
        $this->assertCount(2, $donationLegs);
        $this->assertSame(1, $donationLegs->pluck('transfer_group_id')->unique()->count());
        $this->assertTrue($donationLegs->every(fn ($l) => $l->is_internal_transfer && $l->payment_method_id === null));

        // Physical cash = 300.00 in - 120.00 refund out = 180.00 (donation did not change total cash).
        $cashIn = TreasuryTransaction::where('is_internal_transfer', false)->where('direction', 'in')->get()->reduce(fn ($c, $l) => bcadd($c, (string) $l->amount, 2), '0.00');
        $cashOut = TreasuryTransaction::where('is_internal_transfer', false)->where('direction', 'out')->get()->reduce(fn ($c, $l) => bcadd($c, (string) $l->amount, 2), '0.00');
        $this->assertSame('300.00', $cashIn);
        $this->assertSame('120.00', $cashOut);

        // Create and cancel a pending disposition P3 (80.00) -> releases reservation once, zero financial movement.
        $p3Id = $this->actingAs($actor)->postJson("/sponsors/{$sponsor->id}/dispositions", [
            'disposition_type' => 'pending',
            'decision_date' => '2027-07-11',
            'amount' => '80.00',
            'reason' => 'حجز مؤقت',
        ])->assertCreated()->json('disposition.id');

        $this->actingAs($actor)->postJson("/dispositions/{$p3Id}/cancel", [
            'reason' => 'إلغاء الحجز بناء على طلب الكفيل',
        ])->assertOk()->assertJsonPath('disposition.status', 'cancelled');

        // Duplicate cancel -> 409
        $this->actingAs($actor)->postJson("/dispositions/{$p3Id}/cancel", [
            'reason' => 'تكرار الإلغاء',
        ])->assertStatus(409);

        $this->assertSame('80.00', app(SponsorAccountBalance::class)->forSponsor($sponsor)['available_to_spend']);

        $this->assertDatabaseHas('audit_logs', ['action' => 'sponsor_disposition.pending_recorded', 'entity_id' => $p1Id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sponsor_disposition.refund_executed', 'entity_id' => $p1Id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sponsor_disposition.donation_executed', 'entity_id' => $p2Id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sponsor_disposition.pending_cancelled', 'entity_id' => $p3Id]);
    }

    public function test_orphan_restricted_allocations_remain_preserved_after_sponsor_disposition(): void
    {
        $actor = $this->userWithPermissions([
            'receipts.create',
            'allocations.create',
            'sponsor_accounts.refund',
            'sponsor_accounts.donate',
        ], 's5_orphan_safe');
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $this->deposit($sponsor, '200.00', $actor);

        $bracket = AgeBracket::factory()->create(['min_age_years' => 0, 'max_age_years' => 18, 'gender_scope' => 'all', 'is_active' => true]);
        $rate = SponsorshipRate::factory()->approved()->create([
            'age_bracket_id' => $bracket->id,
            'total_amount' => '100.00',
            'orphan_share' => '90.00',
            'association_share' => '10.00',
            'effective_from' => '2027-01-01',
        ]);
        $orphan = Orphan::factory()->create(['birth_date' => '2020-01-01', 'benefit_start_date' => '2027-01-01', 'benefit_status' => 'active']);
        $sp = Sponsorship::create([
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

        app(SponsorshipAllocationService::class)->allocate([
            'sponsor_id' => $sponsor->id,
            'items' => [['sponsorship_id' => $sp->id, 'billing_year' => 2027, 'billing_month' => 7]],
        ], $actor);

        // Dispose remaining 100.00 directly as donation.
        $this->actingAs($actor)->postJson("/sponsors/{$sponsor->id}/dispositions", [
            'disposition_type' => 'donation',
            'sponsorship_id' => $sp->id,
            'decision_date' => '2027-07-12',
            'amount' => '100.00',
            'reason' => 'تبرع بالرصيد المتبقي',
            'evidence_note' => 'خطاب موقع',
        ])->assertCreated()->assertJsonPath('disposition.status', 'executed');

        // Allocated orphan entitlement and orphan_restricted bucket are completely untouched.
        $this->assertSame(1, ReceiptItem::where('orphan_id', $orphan->id)->where('is_active', true)->count());
        $this->assertSame(1, TreasuryTransaction::where('fund_bucket', 'orphan_restricted')->where('direction', 'in')->count());
        $this->assertSame('0.00', app(SponsorAccountBalance::class)->forSponsor($sponsor)['ledger_balance']);
    }

    public function test_dynamic_authorization_handles_missing_and_invalid_disposition_type_correctly(): void
    {
        $viewer = $this->userWithPermissions(['sponsor_accounts.view'], 's5_viewer');
        $refunder = $this->userWithPermissions(['sponsor_accounts.refund'], 's5_refunder');
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $method = $this->activePaymentMethod();

        // m-2: Unauthorized caller with missing/invalid disposition_type -> 403
        $this->actingAs($viewer)->postJson("/sponsors/{$sponsor->id}/dispositions", [
            'decision_date' => '2027-07-12',
            'amount' => '50.00',
            'reason' => 'بلا صلاحية',
        ])->assertForbidden();

        // m-2: Authorized caller with missing/invalid disposition_type -> 422
        $this->actingAs($refunder)->postJson("/sponsors/{$sponsor->id}/dispositions", [
            'disposition_type' => 'invalid_type',
            'decision_date' => '2027-07-12',
            'amount' => '50.00',
            'reason' => 'نوع خاطئ',
        ])->assertStatus(422)->assertJsonValidationErrors(['disposition_type']);

        // Refunder CANNOT create donation or pending
        $this->actingAs($refunder)->postJson("/sponsors/{$sponsor->id}/dispositions", [
            'disposition_type' => 'donation',
            'decision_date' => '2027-07-12',
            'amount' => '50.00',
            'reason' => 'غير مصرح',
            'evidence_note' => 'ملاحظة',
        ])->assertForbidden();

        $this->actingAs($refunder)->postJson("/sponsors/{$sponsor->id}/dispositions", [
            'disposition_type' => 'pending',
            'decision_date' => '2027-07-12',
            'amount' => '50.00',
            'reason' => 'غير مصرح',
        ])->assertForbidden();

        // Non-destructive: no DELETE route exists
        $this->actingAs($refunder)->deleteJson('/dispositions/1')->assertStatus(404);
    }
}
