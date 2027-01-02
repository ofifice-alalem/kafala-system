<?php

namespace Tests\Feature;

use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class DatabaseFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_25_domain_tables_exist(): void
    {
        $expectedTables = [
            'roles',
            'users',
            'payment_methods',
            'age_brackets',
            'sponsorship_rates',
            'expense_categories',
            'sponsorship_rate_items',
            'expense_category_allocations',
            'in_kind_aid_types',
            'families',
            'orphans',
            'guardians',
            'sponsors',
            'sponsorships',
            'receipts',
            'receipt_items',
            'disbursements',
            'disbursement_items',
            'association_expenses',
            'treasury_transactions',
            'in_kind_aid_disbursements',
            'alerts',
            'attachments',
            'audit_logs',
            'system_settings',
        ];

        foreach ($expectedTables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected table [{$table}] to exist.");
        }
    }

    public function test_user_model_and_factory_align_with_database_schema(): void
    {
        $this->assertFalse(Schema::hasColumn('users', 'email_verified_at'));
        $this->assertTrue(Schema::hasColumns('users', [
            'id',
            'role_id',
            'name',
            'username',
            'email',
            'password',
            'phone',
            'is_active',
            'last_login_at',
            'remember_token',
        ]));

        $user = User::factory()->create();

        $this->assertNotNull($user->role);
        $this->assertInstanceOf(Role::class, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('password', $user->password));
    }

    public function test_restrict_and_cascade_foreign_keys_are_enforced(): void
    {
        $user = User::factory()->create();
        $role = $user->role;

        $this->expectException(QueryException::class);
        DB::table('roles')->where('id', $role->id)->delete();
    }

    public function test_sponsorship_rate_items_cascade_on_rate_delete(): void
    {
        $user = User::factory()->create();
        $bracketId = DB::table('age_brackets')->insertGetId([
            'name' => '6-12',
            'min_age_years' => 6,
            'max_age_years' => 12,
            'gender_scope' => 'all',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $categoryId = DB::table('expense_categories')->insertGetId([
            'code' => 'rent',
            'name' => 'الإيجار',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $rateId = DB::table('sponsorship_rates')->insertGetId([
            'age_bracket_id' => $bracketId,
            'total_amount' => 165.00,
            'orphan_share' => 145.00,
            'association_share' => 20.00,
            'effective_from' => '2026-01-01',
            'approved_by' => $user->id,
            'created_at' => now(),
        ]);
        DB::table('sponsorship_rate_items')->insert([
            'sponsorship_rate_id' => $rateId,
            'expense_category_id' => $categoryId,
            'amount' => 20.00,
            'created_at' => now(),
        ]);

        DB::table('sponsorship_rates')->where('id', $rateId)->delete();

        $this->assertDatabaseCount('sponsorship_rate_items', 0);
    }

    public function test_guardians_unique_active_guardian_key_allows_history_but_blocks_duplicate_active(): void
    {
        $familyId = DB::table('families')->insertGetId([
            'family_code' => 'FAM-001',
            'family_name' => 'أسرة اختبار',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orphanId = DB::table('orphans')->insertGetId([
            'orphan_code' => 'ORP-001',
            'family_id' => $familyId,
            'full_name' => 'يتيم اختبار',
            'gender' => 'male',
            'birth_date' => '2018-01-01',
            'benefit_start_date' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Two historical inactive guardians are allowed
        DB::table('guardians')->insert([
            [
                'orphan_id' => $orphanId,
                'full_name' => 'مسؤول سابق 1',
                'relationship' => 'uncle',
                'effective_from' => '2024-01-01',
                'effective_to' => '2024-12-31',
                'is_current' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'orphan_id' => $orphanId,
                'full_name' => 'مسؤول سابق 2',
                'relationship' => 'grandparent',
                'effective_from' => '2025-01-01',
                'effective_to' => '2025-12-31',
                'is_current' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'orphan_id' => $orphanId,
                'full_name' => 'مسؤول حالي',
                'relationship' => 'mother',
                'effective_from' => '2026-01-01',
                'effective_to' => null,
                'is_current' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->assertDatabaseCount('guardians', 3);

        $this->expectException(QueryException::class);
        DB::table('guardians')->insert([
            'orphan_id' => $orphanId,
            'full_name' => 'مسؤول حالي مكرر',
            'relationship' => 'uncle',
            'effective_from' => '2026-02-01',
            'effective_to' => null,
            'is_current' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_receipt_items_prevent_double_collection_but_allow_recollection_after_reversal(): void
    {
        $user = User::factory()->create();
        $methodId = DB::table('payment_methods')->insertGetId([
            'name' => 'نقداً',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $bracketId = DB::table('age_brackets')->insertGetId([
            'name' => '6-12',
            'min_age_years' => 6,
            'max_age_years' => 12,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $rateId = DB::table('sponsorship_rates')->insertGetId([
            'age_bracket_id' => $bracketId,
            'total_amount' => 165.00,
            'orphan_share' => 145.00,
            'association_share' => 20.00,
            'effective_from' => '2026-01-01',
            'approved_by' => $user->id,
            'created_at' => now(),
        ]);
        $familyId = DB::table('families')->insertGetId([
            'family_code' => 'FAM-002',
            'family_name' => 'أسرة كفالة',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orphanId = DB::table('orphans')->insertGetId([
            'orphan_code' => 'ORP-002',
            'family_id' => $familyId,
            'full_name' => 'يتيم كفالة',
            'gender' => 'female',
            'birth_date' => '2017-05-01',
            'benefit_start_date' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $sponsorId = DB::table('sponsors')->insertGetId([
            'sponsor_code' => 'SPN-001',
            'full_name' => 'كافل اختبار',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $sponsorshipId = DB::table('sponsorships')->insertGetId([
            'orphan_id' => $orphanId,
            'sponsor_id' => $sponsorId,
            'age_bracket_id' => $bracketId,
            'sponsorship_rate_id' => $rateId,
            'start_date' => '2026-01-01',
            'created_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $receiptId = DB::table('receipts')->insertGetId([
            'receipt_number' => 'REC-0001',
            'sponsor_id' => $sponsorId,
            'payment_method_id' => $methodId,
            'payment_date' => '2026-01-10',
            'total_amount' => 165.00,
            'orphan_share_total' => 145.00,
            'association_share_total' => 20.00,
            'created_by' => $user->id,
            'created_at' => now(),
        ]);

        // Reversed (inactive) item + new active item for the same month must succeed
        DB::table('receipt_items')->insert([
            [
                'receipt_id' => $receiptId,
                'sponsorship_id' => $sponsorshipId,
                'orphan_id' => $orphanId,
                'sponsorship_rate_id' => $rateId,
                'billing_year' => 2026,
                'billing_month' => 1,
                'total_amount' => 165.00,
                'orphan_share' => 145.00,
                'association_share' => 20.00,
                'is_active' => false,
                'created_at' => now(),
            ],
            [
                'receipt_id' => $receiptId,
                'sponsorship_id' => $sponsorshipId,
                'orphan_id' => $orphanId,
                'sponsorship_rate_id' => $rateId,
                'billing_year' => 2026,
                'billing_month' => 1,
                'total_amount' => 165.00,
                'orphan_share' => 145.00,
                'association_share' => 20.00,
                'is_active' => true,
                'created_at' => now(),
            ],
        ]);

        $this->assertDatabaseCount('receipt_items', 2);

        $this->expectException(QueryException::class);
        DB::table('receipt_items')->insert([
            'receipt_id' => $receiptId,
            'sponsorship_id' => $sponsorshipId,
            'orphan_id' => $orphanId,
            'sponsorship_rate_id' => $rateId,
            'billing_year' => 2026,
            'billing_month' => 1,
            'total_amount' => 165.00,
            'orphan_share' => 145.00,
            'association_share' => 20.00,
            'is_active' => true,
            'created_at' => now(),
        ]);
    }

    public function test_billing_month_check_constraint_rejects_invalid_month(): void
    {
        $methodId = DB::table('payment_methods')->insertGetId([
            'name' => 'تحويل بنكي',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $categoryId = DB::table('expense_categories')->insertGetId([
            'code' => 'utilities',
            'name' => 'مرافق',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = User::factory()->create();

        $this->expectException(QueryException::class);
        DB::table('association_expenses')->insert([
            'voucher_number' => 'VCH-0001',
            'expense_category_id' => $categoryId,
            'payment_method_id' => $methodId,
            'billing_year' => 2026,
            'billing_month' => 13,
            'payment_date' => '2026-01-15',
            'amount' => 500.00,
            'created_by' => $user->id,
            'created_at' => now(),
        ]);
    }

    public function test_core_seeders_are_idempotent(): void
    {
        putenv('ADMIN_PASSWORD=test-secure-password');
        $_ENV['ADMIN_PASSWORD'] = 'test-secure-password';
        $_SERVER['ADMIN_PASSWORD'] = 'test-secure-password';

        try {
            $this->seed(DatabaseSeeder::class);
            $this->seed(DatabaseSeeder::class);

            $this->assertSame(8, Role::count());
            $this->assertSame(1, User::count());
            $this->assertSame(3, PaymentMethod::count());
            $this->assertSame(6, SystemSetting::count());

            $admin = User::with('role')->firstOrFail();
            $this->assertSame('system_admin', $admin->role->code);
            $this->assertTrue($admin->is_active);
        } finally {
            putenv('ADMIN_PASSWORD');
            unset($_ENV['ADMIN_PASSWORD'], $_SERVER['ADMIN_PASSWORD']);
        }
    }

    public function test_user_seeder_fails_safely_in_production_without_admin_password(): void
    {
        putenv('ADMIN_PASSWORD');
        unset($_ENV['ADMIN_PASSWORD'], $_SERVER['ADMIN_PASSWORD']);
        config()->set('app.env', 'production');
        app()->instance('env', 'production');

        $this->seed(RoleSeeder::class);

        $this->expectException(RuntimeException::class);
        app(UserSeeder::class)->run();
    }
}
