<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\PaymentMethod;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Sponsor;
use App\Models\SponsorAccountTransaction;
use App\Models\TreasuryTransaction;
use App\Models\User;
use App\Services\SponsorAccountBalance;
use App\Services\SponsorDepositService;
use App\Support\ReceiptNumberGenerator;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PDOException;
use Tests\TestCase;

class SponsorDepositsTest extends TestCase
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

    private function activePaymentMethod(): PaymentMethod
    {
        return PaymentMethod::first() ?? PaymentMethod::create([
            'name' => 'نقدي',
            'is_active' => true,
        ]);
    }

    public function test_deposit_520_creates_receipt_ledger_credit_treasury_cash_in_and_audit_with_zero_receipt_items(): void
    {
        $cashier = $this->userWithPermissions(
            ['receipts.view', 'receipts.create', 'sponsor_accounts.view'],
            's2_cashier',
        );
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $method = $this->activePaymentMethod();

        $response = $this->actingAs($cashier)->postJson('/receipts', [
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $method->id,
            'payment_date' => '2027-01-10',
            'total_amount' => '520.00',
            'notes' => 'إيداع نقدي بواسطة مندوب الكفيل',
        ]);

        $response->assertCreated()
            ->assertJsonPath('receipt.total_amount', '520.00')
            ->assertJsonPath('receipt.orphan_share_total', null)
            ->assertJsonPath('receipt.association_share_total', null)
            ->assertJsonPath('receipt.status', 'posted');

        $receiptNumber = $response->json('receipt.receipt_number');
        $this->assertMatchesRegularExpression('/^RCP-2027-\d{6}$/', $receiptNumber);

        $receipt = Receipt::firstOrFail();
        $this->assertNull($receipt->orphan_share_total);
        $this->assertNull($receipt->association_share_total);
        $this->assertDatabaseCount('receipt_items', 0);

        $ledger = SponsorAccountTransaction::firstOrFail();
        $this->assertSame($sponsor->id, $ledger->sponsor_id);
        $this->assertSame('deposit', $ledger->transaction_type);
        $this->assertSame('credit', $ledger->direction);
        $this->assertSame('520.00', $ledger->amount);
        $this->assertSame('receipt', $ledger->reference_type);
        $this->assertSame($receipt->id, $ledger->reference_id);

        $treasury = TreasuryTransaction::firstOrFail();
        $this->assertSame('in', $treasury->direction);
        $this->assertSame('sponsor_unallocated', $treasury->fund_bucket);
        $this->assertSame('deposit', $treasury->transaction_type);
        $this->assertFalse($treasury->is_internal_transfer);
        $this->assertNull($treasury->transfer_group_id);
        $this->assertSame($method->id, $treasury->payment_method_id);
        $this->assertSame('receipt', $treasury->reference_type);
        $this->assertSame($receipt->id, $treasury->reference_id);
        $this->assertSame('520.00', $treasury->amount);

        $audit = AuditLog::where('action', 'receipt.deposited')
            ->where('entity_id', $receipt->id)
            ->firstOrFail();
        $this->assertSame($receiptNumber, $audit->new_values['receipt_number']);
        $this->assertSame('520.00', $audit->new_values['total_amount']);

        $this->assertSame([
            'ledger_balance' => '520.00',
            'pending_reserved' => '0.00',
            'available_to_spend' => '520.00',
        ], app(SponsorAccountBalance::class)->forSponsor($sponsor));

        $this->actingAs($cashier)
            ->getJson("/sponsors/{$sponsor->id}/account")
            ->assertOk()
            ->assertJsonPath('balance.ledger_balance', '520.00')
            ->assertJsonPath('balance.pending_reserved', '0.00')
            ->assertJsonPath('balance.available_to_spend', '520.00')
            ->assertJsonCount(1, 'transactions.data');

        $this->actingAs($cashier)
            ->getJson('/receipts')
            ->assertOk()
            ->assertJsonCount(1, 'receipts.data');

        $this->actingAs($cashier)
            ->getJson("/receipts/{$receipt->id}")
            ->assertOk()
            ->assertJsonPath('receipt.receipt_number', $receiptNumber);

        // Non-destructive: no DELETE route exists
        $this->actingAs($cashier)->deleteJson("/receipts/{$receipt->id}")->assertStatus(405);
    }

    public function test_deposit_validates_bounds_protected_fields_inactive_entities_and_authorization(): void
    {
        $viewer = $this->userWithPermissions(['receipts.view'], 's2_viewer');
        $cashier = $this->userWithPermissions(['receipts.view', 'receipts.create'], 's2_cashier_2');
        $activeSponsor = Sponsor::factory()->create(['status' => 'active']);
        $inactiveSponsor = Sponsor::factory()->create(['status' => 'inactive']);
        $activeMethod = $this->activePaymentMethod();
        $inactiveMethod = PaymentMethod::create(['name' => 'شيك معطل', 'is_active' => false]);

        // Unauthorized create -> 403
        $this->actingAs($viewer)->postJson('/receipts', [
            'sponsor_id' => $activeSponsor->id,
            'payment_method_id' => $activeMethod->id,
            'payment_date' => '2027-01-10',
            'total_amount' => '100.00',
        ])->assertForbidden();

        // Unauthorized sponsor account view -> 403
        $this->actingAs($viewer)->getJson("/sponsors/{$activeSponsor->id}/account")->assertForbidden();

        // Protected fields rejected
        $this->actingAs($cashier)->postJson('/receipts', [
            'sponsor_id' => $activeSponsor->id,
            'payment_method_id' => $activeMethod->id,
            'payment_date' => '2027-01-10',
            'total_amount' => '100.00',
            'receipt_number' => 'FORGED-1',
            'status' => 'reversed',
            'orphan_share_total' => '90.00',
            'association_share_total' => '10.00',
            'reversed_receipt_id' => 1,
            'reversal_reason' => 'forged',
            'created_by' => $cashier->id,
        ])->assertStatus(422)->assertJsonValidationErrors([
            'receipt_number',
            'status',
            'orphan_share_total',
            'association_share_total',
            'reversed_receipt_id',
            'reversal_reason',
            'created_by',
        ]);

        // Zero, negative, >2 decimals, and exceeding DECIMAL(12,2) max (m-2) rejected
        foreach (['0.00', '-10.00', '10.123', '10000000000.00'] as $invalidAmount) {
            $this->actingAs($cashier)->postJson('/receipts', [
                'sponsor_id' => $activeSponsor->id,
                'payment_method_id' => $activeMethod->id,
                'payment_date' => '2027-01-10',
                'total_amount' => $invalidAmount,
            ])->assertStatus(422)->assertJsonValidationErrors(['total_amount']);
        }

        // Inactive sponsor rejected
        $this->actingAs($cashier)->postJson('/receipts', [
            'sponsor_id' => $inactiveSponsor->id,
            'payment_method_id' => $activeMethod->id,
            'payment_date' => '2027-01-10',
            'total_amount' => '100.00',
        ])->assertStatus(422)->assertJsonValidationErrors(['sponsor_id']);

        // Inactive payment method rejected
        $this->actingAs($cashier)->postJson('/receipts', [
            'sponsor_id' => $activeSponsor->id,
            'payment_method_id' => $inactiveMethod->id,
            'payment_date' => '2027-01-10',
            'total_amount' => '100.00',
        ])->assertStatus(422)->assertJsonValidationErrors(['payment_method_id']);

        $this->assertDatabaseCount('receipts', 0);
        $this->assertDatabaseCount('sponsor_account_transactions', 0);
        $this->assertDatabaseCount('treasury_transactions', 0);
    }

    public function test_receipt_number_generator_retries_only_on_unique_number_collision_and_rethrows_unrelated_errors(): void
    {
        $cashier = $this->userWithPermissions(['receipts.create'], 's2_retry');
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $method = $this->activePaymentMethod();

        // Pre-insert a conflicting receipt number
        Receipt::factory()->create([
            'receipt_number' => 'RCP-2027-000001',
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $method->id,
            'created_by' => $cashier->id,
        ]);

        // Fake generator returns the colliding number on attempt 0, then a valid number on attempt 1
        $fakeGenerator = new class extends ReceiptNumberGenerator
        {
            public array $attempts = [];

            public function next(?int $year = null, int $attempt = 0): string
            {
                $this->attempts[] = $attempt;

                return $attempt === 0 ? 'RCP-2027-000001' : 'RCP-2027-000002';
            }
        };

        $service = new SponsorDepositService($fakeGenerator);
        $created = $service->deposit([
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $method->id,
            'payment_date' => '2027-01-10',
            'total_amount' => '250.00',
        ], $cashier);

        $this->assertSame([0, 1], $fakeGenerator->attempts);
        $this->assertSame('RCP-2027-000002', $created->receipt_number);
        $this->assertDatabaseCount('receipts', 2);
        $this->assertDatabaseCount('sponsor_account_transactions', 1);
        $this->assertDatabaseCount('treasury_transactions', 1);

        // Unrelated QueryException MUST NOT be retried
        $unrelatedGenerator = new class extends ReceiptNumberGenerator
        {
            public int $calls = 0;

            public function next(?int $year = null, int $attempt = 0): string
            {
                $this->calls++;
                $pdo = new PDOException('FOREIGN KEY constraint failed');
                $pdo->errorInfo = ['23000', 19, 'FOREIGN KEY constraint failed'];

                throw new QueryException('sqlite', 'insert into receipts ...', [], $pdo);
            }
        };

        $unrelatedService = new SponsorDepositService($unrelatedGenerator);
        try {
            $unrelatedService->deposit([
                'sponsor_id' => $sponsor->id,
                'payment_method_id' => $method->id,
                'payment_date' => '2027-01-10',
                'total_amount' => '50.00',
            ], $cashier);
            $this->fail('Expected unrelated QueryException to be rethrown without retry.');
        } catch (QueryException) {
            $this->assertSame(1, $unrelatedGenerator->calls);
        }
    }
}
