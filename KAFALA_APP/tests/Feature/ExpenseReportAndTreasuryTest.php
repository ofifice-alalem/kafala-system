<?php

namespace Tests\Feature;

use App\Models\AssociationExpense;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\TreasuryTransaction;
use App\Models\User;
use App\Services\AssociationExpenseService;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExpenseReportAndTreasuryTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    private User $noTreasuryUser;

    private PaymentMethod $cash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PaymentMethodSeeder::class, SystemSettingSeeder::class]);

        $officerRole = Role::where('code', 'expenses_officer')->firstOrFail();
        $this->officer = User::factory()->create(['role_id' => $officerRole->id, 'is_active' => true]);

        $limitedRole = Role::create([
            'code' => 'limited_no_treasury',
            'name' => 'محدود',
            'description' => 'دون صلاحية خزينة',
            'permissions' => ['view'],
            'is_system' => false,
        ]);
        $this->noTreasuryUser = User::factory()->create(['role_id' => $limitedRole->id, 'is_active' => true]);

        $this->cash = PaymentMethod::firstOrFail();
    }

    public function test_monthly_and_annual_report_aggregates_independent_rows_and_excludes_reversals(): void
    {
        $service = app(AssociationExpenseService::class);

        TreasuryTransaction::create([
            'direction' => 'in',
            'fund_bucket' => 'association_general',
            'transaction_type' => 'deposit',
            'is_internal_transfer' => false,
            'reference_type' => 'seed_report',
            'reference_id' => 1,
            'payment_method_id' => $this->cash->id,
            'amount' => '10000.00',
            'transaction_date' => '2027-01-01',
            'billing_year' => 2027,
            'billing_month' => 1,
            'created_by' => $this->officer->id,
        ]);

        $rent = ExpenseCategory::create(['code' => 'rent', 'name' => 'إيجار', 'is_active' => true]);
        $elec = ExpenseCategory::create(['code' => 'elec', 'name' => 'كهرباء', 'is_active' => true]);

        // Jan rent paid Jan 28, recorded Feb 5 -> MUST appear under January.
        Carbon::setTestNow('2027-02-05 12:00:00');
        try {
            $service->record([
                'expense_category_id' => $rent->id,
                'payment_method_id' => $this->cash->id,
                'billing_year' => 2027,
                'billing_month' => 1,
                'payment_date' => '2027-01-28',
                'amount' => '1500.00',
            ], $this->officer);
        } finally {
            Carbon::setTestNow();
        }

        // Feb rent
        $service->record([
            'expense_category_id' => $rent->id,
            'payment_method_id' => $this->cash->id,
            'billing_year' => 2027,
            'billing_month' => 2,
            'payment_date' => '2027-02-10',
            'amount' => '1500.00',
        ], $this->officer);

        // Two independent Electricity expenses in Jan (300 + 200 = 500)
        $service->record([
            'expense_category_id' => $elec->id,
            'payment_method_id' => $this->cash->id,
            'billing_year' => 2027,
            'billing_month' => 1,
            'payment_date' => '2027-01-05',
            'amount' => '300.00',
        ], $this->officer);
        $service->record([
            'expense_category_id' => $elec->id,
            'payment_method_id' => $this->cash->id,
            'billing_year' => 2027,
            'billing_month' => 1,
            'payment_date' => '2027-01-25',
            'amount' => '200.00',
        ], $this->officer);

        // Reversed expense in Jan (400) -> MUST be excluded (both original and reversal row!)
        $mistake = $service->record([
            'expense_category_id' => $elec->id,
            'payment_method_id' => $this->cash->id,
            'billing_year' => 2027,
            'billing_month' => 1,
            'payment_date' => '2027-01-20',
            'amount' => '400.00',
        ], $this->officer);
        $service->reverse($mistake, 'سند بالخطأ', $this->officer);

        // Deactivate rent; it must still appear in historical report.
        $rent->update(['is_active' => false]);

        $this->actingAs($this->officer)
            ->get('/association-expenses/reports?year=2027')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Expenses/Reports', shouldExist: false)
                ->where('year', 2027)
                ->where('grandTotal', '3500.00')
                ->where('grandCount', 4)
                ->where('monthlyTotals.1', '2000.00')
                ->where('monthlyTotals.2', '1500.00')
                ->where('monthlyTotals.3', '0.00')
                ->has('rows', 2)
                ->where('rows', function ($rows) {
                    $byCode = collect($rows)->keyBy('code');

                    return $byCode['rent']['annual_total'] === '3000.00'
                        && $byCode['rent']['annual_count'] === 2
                        && $byCode['rent']['months']['1'] === '1500.00'
                        && $byCode['rent']['months']['2'] === '1500.00'
                        && $byCode['elec']['annual_total'] === '500.00'
                        && $byCode['elec']['annual_count'] === 2
                        && $byCode['elec']['months']['1'] === '500.00';
                })
            );
    }

    public function test_treasury_overview_isolates_buckets_and_excludes_internal_transfers_from_cash(): void
    {
        // Cash deposit 1000 into sponsor_unallocated
        TreasuryTransaction::create([
            'direction' => 'in',
            'fund_bucket' => 'sponsor_unallocated',
            'transaction_type' => 'deposit',
            'is_internal_transfer' => false,
            'reference_type' => 'test_dep',
            'reference_id' => 1,
            'payment_method_id' => $this->cash->id,
            'amount' => '1000.00',
            'transaction_date' => '2027-01-01',
            'created_by' => $this->officer->id,
        ]);

        // Balanced internal allocation transfer: 600 out of sponsor_unallocated -> 450 orphan_restricted + 150 association_general
        $gid = (string) Str::uuid();
        TreasuryTransaction::create([
            'direction' => 'out',
            'fund_bucket' => 'sponsor_unallocated',
            'transaction_type' => 'allocation_transfer',
            'is_internal_transfer' => true,
            'transfer_group_id' => $gid,
            'reference_type' => 'test_alloc',
            'reference_id' => 1,
            'payment_method_id' => null,
            'amount' => '600.00',
            'transaction_date' => '2027-01-02',
            'created_by' => $this->officer->id,
        ]);
        TreasuryTransaction::create([
            'direction' => 'in',
            'fund_bucket' => 'orphan_restricted',
            'transaction_type' => 'allocation_transfer',
            'is_internal_transfer' => true,
            'transfer_group_id' => $gid,
            'reference_type' => 'test_alloc',
            'reference_id' => 1,
            'payment_method_id' => null,
            'amount' => '450.00',
            'transaction_date' => '2027-01-02',
            'created_by' => $this->officer->id,
        ]);
        TreasuryTransaction::create([
            'direction' => 'in',
            'fund_bucket' => 'association_general',
            'transaction_type' => 'allocation_transfer',
            'is_internal_transfer' => true,
            'transfer_group_id' => $gid,
            'reference_type' => 'test_alloc',
            'reference_id' => 1,
            'payment_method_id' => null,
            'amount' => '150.00',
            'transaction_date' => '2027-01-02',
            'created_by' => $this->officer->id,
        ]);

        // Association expense: 50 out of association_general
        $cat = ExpenseCategory::create(['code' => 'net', 'name' => 'إنترنت', 'is_active' => true]);
        app(AssociationExpenseService::class)->record([
            'expense_category_id' => $cat->id,
            'payment_method_id' => $this->cash->id,
            'billing_year' => 2027,
            'billing_month' => 1,
            'payment_date' => '2027-01-05',
            'amount' => '50.00',
        ], $this->officer);

        $this->actingAs($this->officer)
            ->get('/treasury')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Treasury/Index', shouldExist: false)
                ->where('totalCash.in', '1000.00')
                ->where('totalCash.out', '50.00')
                ->where('totalCash.balance', '950.00')
                ->where('associationGeneralBalance', '100.00')
                ->has('unbalancedTransferGroups', 0)
                ->where('buckets', function ($buckets) {
                    $map = collect($buckets)->keyBy('bucket');

                    return $map['sponsor_unallocated']['balance'] === '400.00'
                        && $map['orphan_restricted']['balance'] === '450.00'
                        && $map['association_general']['balance'] === '100.00';
                })
            );

        $this->actingAs($this->officer)
            ->get('/treasury/transactions?fund_bucket=association_general')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Treasury/Transactions', shouldExist: false)
                ->has('transactions.data', 2)
            );
    }

    public function test_treasury_overview_flags_unbalanced_internal_transfer_group(): void
    {
        $badGroupId = (string) Str::uuid();
        TreasuryTransaction::create([
            'direction' => 'out',
            'fund_bucket' => 'sponsor_unallocated',
            'transaction_type' => 'allocation_transfer',
            'is_internal_transfer' => true,
            'transfer_group_id' => $badGroupId,
            'reference_type' => 'test_bad_alloc',
            'reference_id' => 99,
            'payment_method_id' => null,
            'amount' => '200.00',
            'transaction_date' => '2027-01-03',
            'created_by' => $this->officer->id,
        ]);
        TreasuryTransaction::create([
            'direction' => 'in',
            'fund_bucket' => 'orphan_restricted',
            'transaction_type' => 'allocation_transfer',
            'is_internal_transfer' => true,
            'transfer_group_id' => $badGroupId,
            'reference_type' => 'test_bad_alloc',
            'reference_id' => 99,
            'payment_method_id' => null,
            'amount' => '150.00',
            'transaction_date' => '2027-01-03',
            'created_by' => $this->officer->id,
        ]);

        $this->actingAs($this->officer)
            ->get('/treasury')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Treasury/Index', shouldExist: false)
                ->has('unbalancedTransferGroups', 1)
                ->where('unbalancedTransferGroups.0.transfer_group_id', $badGroupId)
                ->where('unbalancedTransferGroups.0.in', '150.00')
                ->where('unbalancedTransferGroups.0.out', '200.00')
                ->where('unbalancedTransferGroups.0.count', 2)
            );
    }

    public function test_rbac_blocks_unauthorized_users_from_reports_and_treasury(): void
    {
        $this->actingAs($this->noTreasuryUser)
            ->get('/association-expenses/reports')
            ->assertForbidden();

        $this->actingAs($this->noTreasuryUser)
            ->get('/treasury')
            ->assertForbidden();

        $this->actingAs($this->noTreasuryUser)
            ->get('/treasury/transactions')
            ->assertForbidden();
    }
}
