<?php

namespace Tests\Feature;

use App\Models\AssociationExpense;
use App\Models\AuditLog;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\TreasuryTransaction;
use App\Models\User;
use App\Services\AssociationExpenseService;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AssociationExpenseTest extends TestCase
{
    use RefreshDatabase;

    private User $expensesOfficer;

    private User $readOnlyUser;

    private PaymentMethod $cash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PaymentMethodSeeder::class, SystemSettingSeeder::class]);

        $officerRole = Role::where('code', 'expenses_officer')->firstOrFail();
        $this->expensesOfficer = User::factory()->create(['role_id' => $officerRole->id, 'is_active' => true]);

        $readOnlyRole = Role::create([
            'code' => 'expense_viewer',
            'name' => 'مشاهد مصروفات',
            'description' => 'عرض فقط',
            'permissions' => ['view', 'expense_categories.view', 'expenses.view'],
            'is_system' => false,
        ]);
        $this->readOnlyUser = User::factory()->create(['role_id' => $readOnlyRole->id, 'is_active' => true]);

        $this->cash = PaymentMethod::firstOrFail();
    }

    private function seedAssociationGeneralInflow(string $amount, int $refId = 1, string $date = '2027-01-01'): void
    {
        TreasuryTransaction::create([
            'direction' => 'in',
            'fund_bucket' => 'association_general',
            'transaction_type' => 'deposit',
            'is_internal_transfer' => false,
            'transfer_group_id' => null,
            'reversed_transfer_group_id' => null,
            'reference_type' => 'seed_test',
            'reference_id' => $refId,
            'payment_method_id' => $this->cash->id,
            'amount' => $amount,
            'transaction_date' => $date,
            'billing_year' => 2027,
            'billing_month' => 1,
            'created_by' => $this->expensesOfficer->id,
            'notes' => 'Seeded association funds',
        ]);
    }

    private function seedRestrictedBucket(string $bucket, string $amount, int $refId): void
    {
        TreasuryTransaction::create([
            'direction' => 'in',
            'fund_bucket' => $bucket,
            'transaction_type' => 'deposit',
            'is_internal_transfer' => false,
            'transfer_group_id' => null,
            'reversed_transfer_group_id' => null,
            'reference_type' => 'seed_restricted',
            'reference_id' => $refId,
            'payment_method_id' => $this->cash->id,
            'amount' => $amount,
            'transaction_date' => '2027-01-01',
            'billing_year' => 2027,
            'billing_month' => 1,
            'created_by' => $this->expensesOfficer->id,
            'notes' => 'Restricted funds',
        ]);
    }

    public function test_category_crud_and_deactivation_write_audit_logs(): void
    {
        $this->actingAs($this->expensesOfficer)
            ->post('/expense-categories', [
                'code' => 'electricity',
                'name' => 'الكهرباء والماء',
                'description' => 'فواتير المرافق',
                'is_aggregate_salary' => false,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $category = ExpenseCategory::where('code', 'electricity')->firstOrFail();
        $this->assertTrue($category->is_active);
        $this->assertTrue(AuditLog::where('action', 'expense_category.created')->where('entity_id', $category->id)->exists());

        // Duplicate code rejected.
        $this->actingAs($this->expensesOfficer)
            ->post('/expense-categories', [
                'code' => 'electricity',
                'name' => 'مكرر',
            ])
            ->assertSessionHasErrors('code');

        // Update & deactivate.
        $this->actingAs($this->expensesOfficer)
            ->patch("/expense-categories/{$category->id}", [
                'name' => 'الكهرباء',
                'is_active' => false,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $category->refresh();
        $this->assertSame('الكهرباء', $category->name);
        $this->assertFalse($category->is_active);
        $this->assertTrue(AuditLog::where('action', 'expense_category.updated')->where('entity_id', $category->id)->exists());
    }

    public function test_repeated_independent_expenses_in_same_category_and_month_succeed(): void
    {
        $this->seedAssociationGeneralInflow('1000.00');
        $category = ExpenseCategory::create(['code' => 'electricity', 'name' => 'كهرباء', 'is_active' => true]);

        $this->actingAs($this->expensesOfficer)
            ->post('/association-expenses', [
                'expense_category_id' => $category->id,
                'payment_method_id' => $this->cash->id,
                'billing_year' => 2027,
                'billing_month' => 1,
                'payment_date' => '2027-01-05',
                'amount' => '300.00',
                'notes' => 'فاتورة أولى',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($this->expensesOfficer)
            ->post('/association-expenses', [
                'expense_category_id' => $category->id,
                'payment_method_id' => $this->cash->id,
                'billing_year' => 2027,
                'billing_month' => 1,
                'payment_date' => '2027-01-25',
                'amount' => '200.00',
                'notes' => 'فاتورة ثانية',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $expenses = AssociationExpense::orderBy('id')->get();
        $this->assertCount(2, $expenses);
        $this->assertNotSame($expenses[0]->voucher_number, $expenses[1]->voucher_number);
        $this->assertMatchesRegularExpression('/^EXP-\d{6}-001$/', $expenses[0]->voucher_number);
        $this->assertMatchesRegularExpression('/^EXP-\d{6}-002$/', $expenses[1]->voucher_number);
        $this->assertNull($expenses[0]->reversed_expense_id);
        $this->assertNull($expenses[1]->reversed_expense_id);
        $this->assertSame('posted', $expenses[0]->status);
        $this->assertSame('posted', $expenses[1]->status);

        $service = app(AssociationExpenseService::class);
        $this->assertSame('500.00', $service->availableAssociationGeneralBalance());

        $this->assertSame(2, TreasuryTransaction::where('transaction_type', 'expense')->where('fund_bucket', 'association_general')->count());
        $this->assertSame(2, AuditLog::where('action', 'expense.recorded')->count());
    }

    public function test_preserves_three_distinct_dates(): void
    {
        $this->seedAssociationGeneralInflow('2000.00');
        $category = ExpenseCategory::create(['code' => 'rent', 'name' => 'إيجار', 'is_active' => true]);

        Carbon::setTestNow('2027-02-05 10:30:00');
        try {
            $this->actingAs($this->expensesOfficer)
                ->post('/association-expenses', [
                    'expense_category_id' => $category->id,
                    'payment_method_id' => $this->cash->id,
                    'billing_year' => 2027,
                    'billing_month' => 1,
                    'payment_date' => '2027-01-28',
                    'amount' => '1500.00',
                    'notes' => 'إيجار يناير',
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        } finally {
            Carbon::setTestNow();
        }

        $expense = AssociationExpense::firstOrFail();
        $this->assertSame(2027, $expense->billing_year);
        $this->assertSame(1, $expense->billing_month);
        $this->assertSame('2027-01-28', $expense->payment_date->format('Y-m-d'));
        $this->assertSame('2027-02-05', $expense->created_at->format('Y-m-d'));
    }

    public function test_rejects_expense_exceeding_available_association_general_balance(): void
    {
        // Only association_general counts; restricted buckets must NEVER be consumed.
        $this->seedAssociationGeneralInflow('400.00');
        $this->seedRestrictedBucket('sponsor_unallocated', '5000.00', 10);
        $this->seedRestrictedBucket('orphan_restricted', '5000.00', 11);

        $category = ExpenseCategory::create(['code' => 'salaries', 'name' => 'رواتب إجمالية', 'is_aggregate_salary' => true, 'is_active' => true]);

        $this->actingAs($this->expensesOfficer)
            ->post('/association-expenses', [
                'expense_category_id' => $category->id,
                'payment_method_id' => $this->cash->id,
                'billing_year' => 2027,
                'billing_month' => 1,
                'payment_date' => '2027-01-10',
                'amount' => '400.01',
            ])
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, AssociationExpense::count());
        $this->assertSame(0, TreasuryTransaction::where('transaction_type', 'expense')->count());
        $this->assertSame('400.00', app(AssociationExpenseService::class)->availableAssociationGeneralBalance());
    }

    public function test_rejects_inactive_category_and_inactive_payment_method(): void
    {
        $this->seedAssociationGeneralInflow('1000.00');
        $inactiveCategory = ExpenseCategory::create(['code' => 'old', 'name' => 'قديم', 'is_active' => false]);
        $activeCategory = ExpenseCategory::create(['code' => 'active', 'name' => 'نشط', 'is_active' => true]);
        $inactiveMethod = PaymentMethod::create(['name' => 'شيك موقوف', 'is_active' => false]);

        $this->actingAs($this->expensesOfficer)
            ->post('/association-expenses', [
                'expense_category_id' => $inactiveCategory->id,
                'payment_method_id' => $this->cash->id,
                'billing_year' => 2027,
                'billing_month' => 1,
                'payment_date' => '2027-01-10',
                'amount' => '100.00',
            ])
            ->assertSessionHasErrors('expense_category_id');

        $this->actingAs($this->expensesOfficer)
            ->post('/association-expenses', [
                'expense_category_id' => $activeCategory->id,
                'payment_method_id' => $inactiveMethod->id,
                'billing_year' => 2027,
                'billing_month' => 1,
                'payment_date' => '2027-01-10',
                'amount' => '100.00',
            ])
            ->assertSessionHasErrors('payment_method_id');

        $this->assertSame(0, AssociationExpense::count());
    }

    public function test_auto_creates_lock_anchor_when_missing_from_settings(): void
    {
        DB::table('system_settings')->where('key', AssociationExpenseService::LOCK_SETTING_KEY)->delete();
        $this->seedAssociationGeneralInflow('500.00');
        $category = ExpenseCategory::create(['code' => 'supplies', 'name' => 'قرطاسية', 'is_active' => true]);

        $this->actingAs($this->expensesOfficer)
            ->post('/association-expenses', [
                'expense_category_id' => $category->id,
                'payment_method_id' => $this->cash->id,
                'billing_year' => 2027,
                'billing_month' => 1,
                'payment_date' => '2027-01-10',
                'amount' => '100.00',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertTrue(DB::table('system_settings')->where('key', AssociationExpenseService::LOCK_SETTING_KEY)->exists());
        $this->assertSame('400.00', app(AssociationExpenseService::class)->availableAssociationGeneralBalance());
    }

    public function test_single_user_non_destructive_reversal_and_duplicate_guard(): void
    {
        $this->seedAssociationGeneralInflow('1000.00');
        $category = ExpenseCategory::create(['code' => 'maintenance', 'name' => 'صيانة', 'is_active' => true]);

        $this->actingAs($this->expensesOfficer)
            ->post('/association-expenses', [
                'expense_category_id' => $category->id,
                'payment_method_id' => $this->cash->id,
                'billing_year' => 2027,
                'billing_month' => 1,
                'payment_date' => '2027-01-12',
                'amount' => '350.00',
            ])
            ->assertRedirect();

        $original = AssociationExpense::firstOrFail();

        // Creator holding expenses.reverse can reverse without a second user.
        $this->actingAs($this->expensesOfficer)
            ->post("/association-expenses/{$original->id}/reverse", [
                'reversal_reason' => 'إدخال مبلغ بالخطأ',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $original->refresh();
        $this->assertSame('reversed', $original->status);
        $this->assertSame('إدخال مبلغ بالخطأ', $original->reversal_reason);

        $reversal = AssociationExpense::where('reversed_expense_id', $original->id)->firstOrFail();
        $this->assertSame('posted', $reversal->status);
        $this->assertNotSame($original->voucher_number, $reversal->voucher_number);
        $this->assertSame('350.00', $reversal->amount);

        $revTreasury = TreasuryTransaction::where('transaction_type', 'expense_reversal')->firstOrFail();
        $this->assertSame('in', $revTreasury->direction);
        $this->assertSame('association_general', $revTreasury->fund_bucket);
        $this->assertSame($reversal->id, $revTreasury->reference_id);

        // Balance restored.
        $this->assertSame('1000.00', app(AssociationExpenseService::class)->availableAssociationGeneralBalance());
        $this->assertTrue(AuditLog::where('action', 'expense.reversed')->where('entity_id', $reversal->id)->exists());

        // Duplicate reversal rejected with 409.
        $this->actingAs($this->expensesOfficer)
            ->post("/association-expenses/{$original->id}/reverse", [
                'reversal_reason' => 'محاولة عكس مكررة',
            ])
            ->assertStatus(409);

        // Reversal-of-reversal rejected with 409.
        $this->actingAs($this->expensesOfficer)
            ->post("/association-expenses/{$reversal->id}/reverse", [
                'reversal_reason' => 'محاولة عكس سجل العكس',
            ])
            ->assertStatus(409);
    }

    public function test_rbac_enforcement_and_no_delete_routes(): void
    {
        $category = ExpenseCategory::create(['code' => 'net', 'name' => 'إنترنت', 'is_active' => true]);

        $this->actingAs($this->readOnlyUser)
            ->post('/expense-categories', ['code' => 'x', 'name' => 'X'])
            ->assertForbidden();

        $this->actingAs($this->readOnlyUser)
            ->post('/association-expenses', [
                'expense_category_id' => $category->id,
                'payment_method_id' => $this->cash->id,
                'billing_year' => 2027,
                'billing_month' => 1,
                'payment_date' => '2027-01-10',
                'amount' => '10.00',
            ])
            ->assertForbidden();

        $deleteRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('DELETE', $route->methods(), true))
            ->filter(fn ($route) => str_contains($route->uri(), 'expense-categories') || str_contains($route->uri(), 'association-expenses'));

        $this->assertSame(0, $deleteRoutes->count());
    }

    public function test_database_constraints_reject_non_positive_amount_and_duplicate_reversal(): void
    {
        $category = ExpenseCategory::create(['code' => 'dbtest', 'name' => 'اختبار', 'is_active' => true]);

        try {
            DB::table('association_expenses')->insert([
                'voucher_number' => 'EXP-TEST-ZERO',
                'expense_category_id' => $category->id,
                'payment_method_id' => $this->cash->id,
                'billing_year' => 2027,
                'billing_month' => 1,
                'payment_date' => '2027-01-01',
                'amount' => '0.00',
                'status' => 'posted',
                'created_by' => $this->expensesOfficer->id,
            ]);
            $this->fail('Expected QueryException for zero amount.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        $origId = DB::table('association_expenses')->insertGetId([
            'voucher_number' => 'EXP-TEST-ORIG',
            'expense_category_id' => $category->id,
            'payment_method_id' => $this->cash->id,
            'billing_year' => 2027,
            'billing_month' => 1,
            'payment_date' => '2027-01-01',
            'amount' => '100.00',
            'status' => 'reversed',
            'created_by' => $this->expensesOfficer->id,
        ]);

        DB::table('association_expenses')->insert([
            'voucher_number' => 'EXP-TEST-REV-1',
            'expense_category_id' => $category->id,
            'payment_method_id' => $this->cash->id,
            'billing_year' => 2027,
            'billing_month' => 1,
            'payment_date' => '2027-01-01',
            'amount' => '100.00',
            'status' => 'posted',
            'reversed_expense_id' => $origId,
            'created_by' => $this->expensesOfficer->id,
        ]);

        $this->expectException(QueryException::class);
        DB::table('association_expenses')->insert([
            'voucher_number' => 'EXP-TEST-REV-2',
            'expense_category_id' => $category->id,
            'payment_method_id' => $this->cash->id,
            'billing_year' => 2027,
            'billing_month' => 1,
            'payment_date' => '2027-01-01',
            'amount' => '100.00',
            'status' => 'posted',
            'reversed_expense_id' => $origId,
            'created_by' => $this->expensesOfficer->id,
        ]);
    }
}
