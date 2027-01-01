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
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class Phase03SchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function paymentMethod(): PaymentMethod
    {
        return PaymentMethod::first() ?? PaymentMethod::create([
            'name' => 'نقدي',
            'is_active' => true,
        ]);
    }

    public function test_all_phase_03_tables_exist_and_foreign_key_check_is_clean(): void
    {
        foreach ([
            'receipts',
            'receipt_items',
            'treasury_transactions',
            'sponsor_account_transactions',
            'sponsorship_allocations',
            'sponsor_balance_dispositions',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
        }

        if (DB::getDriverName() === 'sqlite') {
            $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        }
    }

    public function test_receipts_constraints_enforce_nullable_shares_positive_amount_and_unique_non_self_reversal(): void
    {
        $sponsor = Sponsor::factory()->create();
        $user = User::factory()->create();
        $method = $this->paymentMethod();

        // Deposit receipt with NULL shares succeeds
        $original = Receipt::factory()->create([
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $method->id,
            'total_amount' => '520.00',
            'orphan_share_total' => null,
            'association_share_total' => null,
            'created_by' => $user->id,
        ]);
        $this->assertNull($original->orphan_share_total);

        // Zero amount rejected
        $this->expectException(QueryException::class);
        Receipt::factory()->create([
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $method->id,
            'total_amount' => '0.00',
            'created_by' => $user->id,
        ]);
    }

    public function test_receipts_reject_self_reversal_and_duplicate_reversal(): void
    {
        $sponsor = Sponsor::factory()->create();
        $user = User::factory()->create();
        $method = $this->paymentMethod();

        $original = Receipt::factory()->create([
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $method->id,
            'created_by' => $user->id,
        ]);

        // Self-reversal rejected
        try {
            DB::table('receipts')->where('id', $original->id)->update(['reversed_receipt_id' => $original->id]);
            $this->fail('Expected self-reversal on receipts to fail.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // First reversal succeeds
        Receipt::factory()->create([
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $method->id,
            'reversed_receipt_id' => $original->id,
            'reversal_reason' => 'خطأ إدخال',
            'created_by' => $user->id,
        ]);

        // Duplicate reversal rejected by UNIQUE (reversed_receipt_id)
        $this->expectException(QueryException::class);
        Receipt::factory()->create([
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $method->id,
            'reversed_receipt_id' => $original->id,
            'reversal_reason' => 'تكرار',
            'created_by' => $user->id,
        ]);
    }

    public function test_sponsor_account_transactions_enforce_direction_amount_uniqueness_and_append_only(): void
    {
        $sponsor = Sponsor::factory()->create();
        $user = User::factory()->create();

        $tx = SponsorAccountTransaction::factory()->create([
            'sponsor_id' => $sponsor->id,
            'transaction_type' => 'deposit',
            'direction' => 'credit',
            'amount' => '150.00',
            'reference_type' => 'receipt',
            'reference_id' => 101,
            'created_by' => $user->id,
        ]);

        // Append-only Eloquent guards
        try {
            $tx->update(['amount' => '200.00']);
            $this->fail('Expected LogicException on SponsorAccountTransaction update.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        try {
            $tx->delete();
            $this->fail('Expected LogicException on SponsorAccountTransaction delete.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        // Wrong direction for deposit (debit instead of credit)
        try {
            SponsorAccountTransaction::factory()->create([
                'sponsor_id' => $sponsor->id,
                'transaction_type' => 'deposit',
                'direction' => 'debit',
                'amount' => '50.00',
                'reference_type' => 'receipt',
                'reference_id' => 102,
                'created_by' => $user->id,
            ]);
            $this->fail('Expected direction mismatch to fail.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // Zero amount rejected
        try {
            SponsorAccountTransaction::factory()->create([
                'sponsor_id' => $sponsor->id,
                'transaction_type' => 'allocation',
                'direction' => 'debit',
                'amount' => '0.00',
                'reference_type' => 'sponsorship_allocation',
                'reference_id' => 201,
                'created_by' => $user->id,
            ]);
            $this->fail('Expected zero amount to fail.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // Duplicate (transaction_type, reference_type, reference_id) rejected
        $this->expectException(QueryException::class);
        SponsorAccountTransaction::factory()->create([
            'sponsor_id' => $sponsor->id,
            'transaction_type' => 'deposit',
            'direction' => 'credit',
            'amount' => '150.00',
            'reference_type' => 'receipt',
            'reference_id' => 101,
            'created_by' => $user->id,
        ]);
    }

    public function test_sponsorship_allocations_and_receipt_items_constraints_and_phase_04_fk(): void
    {
        $sponsor = Sponsor::factory()->create();
        $orphan = Orphan::factory()->create();
        $guardian = Guardian::factory()->create(['orphan_id' => $orphan->id, 'is_current' => true]);
        $bracket = AgeBracket::factory()->create();
        $rate = SponsorshipRate::factory()->approved()->create(['age_bracket_id' => $bracket->id]);
        $user = User::factory()->create();
        $method = $this->paymentMethod();

        $sponsorship = Sponsorship::factory()->create([
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'start_billing_year' => 2027,
            'start_billing_month' => 1,
        ]);

        // Mismatched allocation sum rejected
        try {
            SponsorshipAllocation::factory()->create([
                'sponsor_id' => $sponsor->id,
                'total_amount' => '100.00',
                'orphan_share_total' => '80.00',
                'association_share_total' => '10.00',
                'created_by' => $user->id,
            ]);
            $this->fail('Expected mismatched allocation sum to fail.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $allocation = SponsorshipAllocation::factory()->create([
            'sponsor_id' => $sponsor->id,
            'total_amount' => '100.00',
            'orphan_share_total' => '90.00',
            'association_share_total' => '10.00',
            'created_by' => $user->id,
        ]);

        // XOR violation: neither parent set
        try {
            ReceiptItem::factory()->create([
                'allocation_id' => null,
                'sponsor_id' => null,
                'receipt_id' => null,
                'sponsorship_id' => $sponsorship->id,
                'orphan_id' => $orphan->id,
                'sponsorship_rate_id' => $rate->id,
            ]);
            $this->fail('Expected neither-parent receipt_item to fail.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // XOR violation: both parents set
        $receipt = Receipt::factory()->create([
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $method->id,
            'created_by' => $user->id,
        ]);
        try {
            ReceiptItem::factory()->create([
                'allocation_id' => $allocation->id,
                'sponsor_id' => $sponsor->id,
                'receipt_id' => $receipt->id,
                'sponsorship_id' => $sponsorship->id,
                'orphan_id' => $orphan->id,
                'sponsorship_rate_id' => $rate->id,
            ]);
            $this->fail('Expected both-parents receipt_item to fail.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // Allocation-owned row missing sponsor_id rejected
        try {
            ReceiptItem::factory()->create([
                'allocation_id' => $allocation->id,
                'sponsor_id' => null,
                'receipt_id' => null,
                'sponsorship_id' => $sponsorship->id,
                'orphan_id' => $orphan->id,
                'sponsorship_rate_id' => $rate->id,
            ]);
            $this->fail('Expected allocation-owned receipt_item without sponsor_id to fail.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // Valid allocation-owned receipt_item succeeds
        $item = ReceiptItem::factory()->create([
            'allocation_id' => $allocation->id,
            'sponsor_id' => $sponsor->id,
            'receipt_id' => null,
            'sponsorship_id' => $sponsorship->id,
            'orphan_id' => $orphan->id,
            'sponsorship_rate_id' => $rate->id,
            'billing_year' => 2027,
            'billing_month' => 1,
            'total_amount' => '100.00',
            'orphan_share' => '90.00',
            'association_share' => '10.00',
            'is_active' => true,
        ]);

        // Duplicate active (orphan_id, year, month) rejected by preserved unique index
        try {
            ReceiptItem::factory()->create([
                'allocation_id' => $allocation->id,
                'sponsor_id' => $sponsor->id,
                'receipt_id' => null,
                'sponsorship_id' => $sponsorship->id,
                'orphan_id' => $orphan->id,
                'sponsorship_rate_id' => $rate->id,
                'billing_year' => 2027,
                'billing_month' => 1,
                'is_active' => true,
            ]);
            $this->fail('Expected duplicate active orphan-month to fail.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // Phase 04 compatibility: disbursement_items.receipt_item_id FK remains fully intact
        $disbursementId = DB::table('disbursements')->insertGetId([
            'disbursement_number' => 'DSB-2027-0001',
            'orphan_id' => $orphan->id,
            'guardian_id' => $guardian->id,
            'payment_method_id' => $method->id,
            'disbursement_date' => '2027-01-15',
            'total_amount' => '90.00',
            'status' => 'posted',
            'created_by' => $user->id,
            'created_at' => now(),
        ]);

        DB::table('disbursement_items')->insert([
            'disbursement_id' => $disbursementId,
            'receipt_item_id' => $item->id,
            'billing_year' => 2027,
            'billing_month' => 1,
            'amount' => '90.00',
            'is_active' => 1,
            'created_at' => now(),
        ]);

        $this->assertDatabaseHas('disbursement_items', ['receipt_item_id' => $item->id]);
    }

    public function test_treasury_transactions_enforce_buckets_transfer_group_payment_method_uniqueness_and_append_only(): void
    {
        $user = User::factory()->create();
        $method = $this->paymentMethod();
        $groupId = (string) Str::uuid();

        // Physical cash deposit (is_internal_transfer = false, transfer_group_id = null, payment_method_id required)
        $cashIn = TreasuryTransaction::factory()->create([
            'direction' => 'in',
            'fund_bucket' => 'sponsor_unallocated',
            'transaction_type' => 'deposit',
            'is_internal_transfer' => false,
            'transfer_group_id' => null,
            'reference_type' => 'receipt',
            'reference_id' => 500,
            'payment_method_id' => $method->id,
            'amount' => '520.00',
            'created_by' => $user->id,
        ]);

        // Append-only Eloquent guards
        try {
            $cashIn->update(['amount' => '999.00']);
            $this->fail('Expected LogicException on TreasuryTransaction update.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        try {
            $cashIn->delete();
            $this->fail('Expected LogicException on TreasuryTransaction delete.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        // Internal transfer missing transfer_group_id rejected
        try {
            TreasuryTransaction::factory()->create([
                'direction' => 'out',
                'fund_bucket' => 'sponsor_unallocated',
                'transaction_type' => 'allocation_transfer',
                'is_internal_transfer' => true,
                'transfer_group_id' => null,
                'payment_method_id' => null,
                'reference_type' => 'sponsorship_allocation',
                'reference_id' => 600,
                'created_by' => $user->id,
            ]);
            $this->fail('Expected internal transfer without transfer_group_id to fail.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // M-3: Internal transfer with non-null payment_method_id rejected
        try {
            TreasuryTransaction::factory()->create([
                'direction' => 'out',
                'fund_bucket' => 'sponsor_unallocated',
                'transaction_type' => 'allocation_transfer',
                'is_internal_transfer' => true,
                'transfer_group_id' => $groupId,
                'payment_method_id' => $method->id,
                'reference_type' => 'sponsorship_allocation',
                'reference_id' => 601,
                'created_by' => $user->id,
            ]);
            $this->fail('Expected internal transfer with payment_method_id to fail.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // M-3: Physical cash movement with NULL payment_method_id rejected
        try {
            TreasuryTransaction::factory()->create([
                'direction' => 'in',
                'fund_bucket' => 'sponsor_unallocated',
                'transaction_type' => 'deposit',
                'is_internal_transfer' => false,
                'transfer_group_id' => null,
                'payment_method_id' => null,
                'reference_type' => 'receipt',
                'reference_id' => 602,
                'created_by' => $user->id,
            ]);
            $this->fail('Expected physical cash movement without payment_method_id to fail.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // Valid multi-leg internal transfer succeeds
        TreasuryTransaction::factory()->create([
            'direction' => 'out',
            'fund_bucket' => 'sponsor_unallocated',
            'transaction_type' => 'allocation_transfer',
            'is_internal_transfer' => true,
            'transfer_group_id' => $groupId,
            'payment_method_id' => null,
            'reference_type' => 'sponsorship_allocation',
            'reference_id' => 700,
            'amount' => '100.00',
            'created_by' => $user->id,
        ]);

        // Duplicate leg rejected by treasury_unique_leg_per_event
        $this->expectException(QueryException::class);
        TreasuryTransaction::factory()->create([
            'direction' => 'out',
            'fund_bucket' => 'sponsor_unallocated',
            'transaction_type' => 'allocation_transfer',
            'is_internal_transfer' => true,
            'transfer_group_id' => $groupId,
            'payment_method_id' => null,
            'reference_type' => 'sponsorship_allocation',
            'reference_id' => 700,
            'amount' => '100.00',
            'created_by' => $user->id,
        ]);
    }

    public function test_sponsor_account_balance_returns_exact_bcmath_contract(): void
    {
        $balanceService = app(SponsorAccountBalance::class);
        $sponsor = Sponsor::factory()->create();
        $user = User::factory()->create();

        // Empty account returns '0.00' for all three fields
        $this->assertSame([
            'ledger_balance' => '0.00',
            'pending_reserved' => '0.00',
            'available_to_spend' => '0.00',
        ], $balanceService->forSponsor($sponsor));

        SponsorAccountTransaction::factory()->create([
            'sponsor_id' => $sponsor->id,
            'transaction_type' => 'deposit',
            'direction' => 'credit',
            'amount' => '520.15',
            'reference_type' => 'receipt',
            'reference_id' => 1,
            'created_by' => $user->id,
        ]);

        SponsorAccountTransaction::factory()->create([
            'sponsor_id' => $sponsor->id,
            'transaction_type' => 'allocation',
            'direction' => 'debit',
            'amount' => '320.05',
            'reference_type' => 'sponsorship_allocation',
            'reference_id' => 1,
            'created_by' => $user->id,
        ]);

        // Pending disposition reserves 50.05; cancelled & executed do NOT reserve
        SponsorBalanceDisposition::factory()->create([
            'sponsor_id' => $sponsor->id,
            'disposition_type' => 'pending',
            'status' => 'pending',
            'amount' => '50.05',
            'created_by' => $user->id,
        ]);
        SponsorBalanceDisposition::factory()->create([
            'sponsor_id' => $sponsor->id,
            'disposition_type' => 'pending',
            'status' => 'cancelled',
            'amount' => '99.99',
            'created_by' => $user->id,
        ]);
        SponsorBalanceDisposition::factory()->create([
            'sponsor_id' => $sponsor->id,
            'disposition_type' => 'donation',
            'status' => 'executed',
            'amount' => '10.00',
            'created_by' => $user->id,
        ]);

        $this->assertSame([
            'ledger_balance' => '200.10',
            'pending_reserved' => '50.05',
            'available_to_spend' => '150.05',
        ], $balanceService->forSponsor($sponsor->id));
    }

    public function test_phase_03_permissions_are_allowlisted_and_policies_enforce_all_11_keys(): void
    {
        $admin = User::factory()->create([
            'role_id' => Role::where('code', 'system_admin')->firstOrFail()->id,
        ]);

        $allPhase03Permissions = [
            'receipts.view',
            'receipts.create',
            'receipts.reverse',
            'receipts.print',
            'allocations.view',
            'allocations.create',
            'allocations.reverse',
            'sponsor_accounts.view',
            'sponsor_accounts.dispose_pending',
            'sponsor_accounts.refund',
            'sponsor_accounts.donate',
        ];

        $this->actingAs($admin)->post('/roles', [
            'code' => 'phase3_full',
            'name' => 'صلاحيات المرحلة الثالثة',
            'permissions' => $allPhase03Permissions,
        ])->assertRedirect();

        $role = Role::where('code', 'phase3_full')->firstOrFail();
        $user = User::factory()->create(['role_id' => $role->id, 'is_active' => true]);

        $receipt = Receipt::factory()->create();
        $allocation = SponsorshipAllocation::factory()->create();
        $disposition = SponsorBalanceDisposition::factory()->create();
        $ledgerRow = SponsorAccountTransaction::factory()->create();

        $this->assertTrue(Gate::forUser($user)->allows('viewAny', Receipt::class));
        $this->assertTrue(Gate::forUser($user)->allows('create', Receipt::class));
        $this->assertTrue(Gate::forUser($user)->allows('reverse', $receipt));
        $this->assertTrue(Gate::forUser($user)->allows('print', $receipt));
        $this->assertFalse(Gate::forUser($user)->allows('delete', $receipt));

        $this->assertTrue(Gate::forUser($user)->allows('viewAny', SponsorshipAllocation::class));
        $this->assertTrue(Gate::forUser($user)->allows('create', SponsorshipAllocation::class));
        $this->assertTrue(Gate::forUser($user)->allows('reverse', $allocation));
        $this->assertFalse(Gate::forUser($user)->allows('delete', $allocation));

        $this->assertTrue(Gate::forUser($user)->allows('viewAny', SponsorBalanceDisposition::class));
        $this->assertTrue(Gate::forUser($user)->allows('view', $disposition));
        $this->assertTrue(Gate::forUser($user)->allows('view', $ledgerRow));
        $this->assertTrue(Gate::forUser($user)->allows('disposePending', SponsorBalanceDisposition::class));
        $this->assertTrue(Gate::forUser($user)->allows('refund', SponsorBalanceDisposition::class));
        $this->assertTrue(Gate::forUser($user)->allows('donate', SponsorBalanceDisposition::class));
        $this->assertFalse(Gate::forUser($user)->allows('delete', $disposition));
    }

    public function test_down_migrations_abort_on_populated_financial_data_and_rollback_cleanly_when_empty(): void
    {
        $conn = DB::connection();
        while ($conn->transactionLevel() > 0) {
            $conn->rollBack();
        }

        try {
            // Seed populated rows and verify each migration's down() aborts safely
            $sponsor = Sponsor::factory()->create();
            $user = User::factory()->create();
            $method = $this->paymentMethod();

            Receipt::factory()->create([
                'sponsor_id' => $sponsor->id,
                'payment_method_id' => $method->id,
                'orphan_share_total' => null,
                'association_share_total' => null,
                'created_by' => $user->id,
            ]);

            $m1 = require database_path('migrations/2027_01_02_000001_amend_receipts_for_deposits.php');
            try {
                $m1->down();
                $this->fail('Expected receipts down() to abort on NULL share deposit.');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }

            SponsorAccountTransaction::factory()->create([
                'sponsor_id' => $sponsor->id,
                'created_by' => $user->id,
            ]);

            $m2 = require database_path('migrations/2027_01_02_000002_create_sponsor_account_and_allocation_tables.php');
            try {
                $m2->down();
                $this->fail('Expected sponsor account tables down() to abort on populated ledger.');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }

            $orphan = Orphan::factory()->create();
            $bracket = AgeBracket::factory()->create();
            $rate = SponsorshipRate::factory()->approved()->create(['age_bracket_id' => $bracket->id]);
            $sponsorship = Sponsorship::factory()->create([
                'orphan_id' => $orphan->id,
                'sponsor_id' => $sponsor->id,
                'age_bracket_id' => $bracket->id,
                'sponsorship_rate_id' => $rate->id,
                'start_billing_year' => 2027,
                'start_billing_month' => 1,
            ]);
            $allocation = SponsorshipAllocation::factory()->create([
                'sponsor_id' => $sponsor->id,
                'created_by' => $user->id,
            ]);
            ReceiptItem::factory()->create([
                'allocation_id' => $allocation->id,
                'sponsor_id' => $sponsor->id,
                'receipt_id' => null,
                'sponsorship_id' => $sponsorship->id,
                'orphan_id' => $orphan->id,
                'sponsorship_rate_id' => $rate->id,
            ]);

            $m3 = require database_path('migrations/2027_01_02_000003_amend_receipt_items_for_allocations.php');
            try {
                $m3->down();
                $this->fail('Expected receipt_items down() to abort on allocation-owned rows.');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }

            TreasuryTransaction::factory()->create([
                'direction' => 'in',
                'fund_bucket' => 'sponsor_unallocated',
                'transaction_type' => 'deposit',
                'is_internal_transfer' => false,
                'transfer_group_id' => null,
                'payment_method_id' => $method->id,
                'created_by' => $user->id,
            ]);

            $m4 = require database_path('migrations/2027_01_02_000004_amend_treasury_transactions_three_buckets.php');
            try {
                $m4->down();
                $this->fail('Expected treasury_transactions down() to abort on Phase 03 rows.');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }

            // Clear all rows and verify clean rollback + re-migrate with PRAGMA foreign_key_check empty
            DB::table('treasury_transactions')->delete();
            DB::table('receipt_items')->delete();
            DB::table('sponsorship_allocations')->delete();
            DB::table('sponsor_account_transactions')->delete();
            DB::table('receipts')->delete();

            $m4->down();
            $m3->down();
            $m2->down();
            $m1->down();

            $m1->up();
            $m2->up();
            $m3->up();
            $m4->up();

            if ($conn->getDriverName() === 'sqlite') {
                $this->assertSame([], $conn->select('PRAGMA foreign_key_check'));
            }
        } finally {
            Artisan::call('migrate:fresh');
        }
    }
}
