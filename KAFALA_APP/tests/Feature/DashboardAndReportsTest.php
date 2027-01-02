<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\AuditLog;
use App\Models\ExpenseCategory;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\InKindAidDisbursement;
use App\Models\InKindAidType;
use App\Models\Orphan;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Sponsor;
use App\Models\SponsorshipRate;
use App\Models\User;
use App\Services\AssociationExpenseService;
use App\Services\DisbursementService;
use App\Services\ReversalService;
use App\Services\SponsorDepositService;
use App\Services\SponsorDispositionService;
use App\Services\SponsorshipAllocationService;
use App\Services\SponsorshipService;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardAndReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $auditor;

    private User $cashier;

    private PaymentMethod $cash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PaymentMethodSeeder::class, SystemSettingSeeder::class]);

        $this->admin = User::factory()->create([
            'role_id' => Role::where('code', 'system_admin')->firstOrFail()->id,
            'is_active' => true,
        ]);
        $this->auditor = User::factory()->create([
            'role_id' => Role::where('code', 'management_auditor')->firstOrFail()->id,
            'is_active' => true,
        ]);
        $this->cashier = User::factory()->create([
            'role_id' => Role::where('code', 'cashier')->firstOrFail()->id,
            'is_active' => true,
        ]);

        $this->cash = PaymentMethod::firstOrFail();
    }

    public function test_dashboard_reconciles_all_three_buckets_and_all_eight_reports_accurately(): void
    {
        $bracket = AgeBracket::create([
            'name' => '0-12',
            'min_age_years' => 0,
            'max_age_years' => 12,
            'gender_scope' => 'all',
            'is_active' => true,
        ]);

        $rate = SponsorshipRate::create([
            'age_bracket_id' => $bracket->id,
            'total_amount' => '100.00',
            'orphan_share' => '80.00',
            'association_share' => '20.00',
            'effective_from' => '2026-01-01',
            'approved_by' => $this->admin->id,
        ]);

        $family = Family::create([
            'family_code' => 'FAM-R1',
            'family_name' => 'أسرة التقرير',
            'status' => 'active',
            'notes' => 'ملاحظة سرية جداً لا يجب تسريبها',
        ]);

        $orphan1 = Orphan::create([
            'orphan_code' => 'ORP-R1',
            'family_id' => $family->id,
            'current_age_bracket_id' => $bracket->id,
            'full_name' => 'يتيم أول',
            'gender' => 'male',
            'birth_date' => '2020-01-01',
            'benefit_status' => 'active',
            'benefit_start_date' => '2026-01-01',
            'sponsorship_status' => 'unsponsored',
        ]);

        $orphan2 = Orphan::create([
            'orphan_code' => 'ORP-R2',
            'family_id' => $family->id,
            'current_age_bracket_id' => $bracket->id,
            'full_name' => 'يتيم ثاني',
            'gender' => 'female',
            'birth_date' => '2021-01-01',
            'benefit_status' => 'active',
            'benefit_start_date' => '2026-01-01',
            'sponsorship_status' => 'unsponsored',
        ]);

        $guardian = Guardian::create([
            'orphan_id' => $orphan1->id,
            'full_name' => 'والدة اليتيم',
            'relationship' => 'الأم',
            'effective_from' => '2026-01-01',
            'is_current' => true,
        ]);

        $sponsor = Sponsor::create([
            'sponsor_code' => 'SP-R1',
            'full_name' => 'كافل التقارير',
            'sponsor_type' => 'individual',
            'status' => 'active',
        ]);

        $sponsorshipService = app(SponsorshipService::class);
        $sp1 = $sponsorshipService->create([
            'orphan_id' => $orphan1->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2027-01-01',
            'start_billing_year' => 2027,
            'start_billing_month' => 1,
        ], $this->admin);

        // Second active sponsorship starting Jan 2027 (left uncovered for Jan 2027!).
        $sponsorshipService->create([
            'orphan_id' => $orphan2->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'start_date' => '2027-01-01',
            'start_billing_year' => 2027,
            'start_billing_month' => 1,
        ], $this->admin);

        // 1. Deposits: 500 posted + 200 posted then reversed (active deposits = 500).
        $depositService = app(SponsorDepositService::class);
        $depositService->deposit([
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $this->cash->id,
            'payment_date' => '2027-01-01',
            'total_amount' => '500.00',
        ], $this->admin);

        $reversedReceipt = $depositService->deposit([
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $this->cash->id,
            'payment_date' => '2027-01-02',
            'total_amount' => '200.00',
        ], $this->admin);
        app(ReversalService::class)->reverseDeposit($reversedReceipt, 'إيصال مكرر', $this->admin);

        // 2. Allocate Jan 2027 for orphan1 (100 = 80 orphan + 20 association).
        app(SponsorshipAllocationService::class)->allocate([
            'sponsor_id' => $sponsor->id,
            'items' => [
                ['sponsorship_id' => $sp1->id, 'billing_year' => 2027, 'billing_month' => 1],
            ],
        ], $this->admin);

        // 3. Pending disposition of 50.00 on sponsor account (ledger 400, pending 50, available 350).
        app(SponsorDispositionService::class)->create([
            'sponsor_id' => $sponsor->id,
            'disposition_type' => 'pending',
            'amount' => '50.00',
            'decision_date' => '2027-01-02',
            'reason' => 'بانتظار رد الكافل',
        ], $this->admin);

        // 4. Disburse 30.00 to orphan1 (leaving 50.00 restricted).
        app(DisbursementService::class)->disburse([
            'orphan_id' => $orphan1->id,
            'guardian_id' => $guardian->id,
            'payment_method_id' => $this->cash->id,
            'disbursement_date' => '2027-01-02',
            'total_amount' => '30.00',
        ], $this->admin);

        // 5. Association expense 10.00 from association_general (leaving 10.00).
        $cat = ExpenseCategory::create(['code' => 'net', 'name' => 'إنترنت', 'is_active' => true]);
        app(AssociationExpenseService::class)->record([
            'expense_category_id' => $cat->id,
            'payment_method_id' => $this->cash->id,
            'billing_year' => 2027,
            'billing_month' => 1,
            'payment_date' => '2027-01-02',
            'amount' => '10.00',
        ], $this->admin);

        // 6. In-kind aid disbursement.
        $aidType = InKindAidType::create(['name' => 'سلة', 'unit' => 'سلة', 'is_active' => true]);
        InKindAidDisbursement::create([
            'aid_type_id' => $aidType->id,
            'family_id' => $family->id,
            'orphan_id' => $orphan1->id,
            'quantity' => '2.00',
            'disbursement_date' => '2027-01-02',
            'created_by' => $this->admin->id,
        ]);

        // Verify Dashboard summary exact math:
        // sponsor_unallocated = 400.00, orphan_restricted = 50.00, association_general = 10.00
        // actual_cash = 400 + 50 + 10 = 460.00 (500 in + 200 in - 200 rev - 30 disb - 10 exp = 460.00)
        $this->actingAs($this->auditor)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->where('canViewSummary', true)
                ->where('summary.treasury.sponsor_unallocated', '400.00')
                ->where('summary.treasury.orphan_restricted', '50.00')
                ->where('summary.treasury.association_general', '10.00')
                ->where('summary.treasury.actual_cash_balance', '460.00')
                ->where('summary.treasury.unbalanced_transfers_count', 0)
                ->where('summary.sponsor_accounts.ledger_balance', '400.00')
                ->where('summary.sponsor_accounts.pending_reserved', '50.00')
                ->where('summary.sponsor_accounts.available_to_spend', '350.00')
                ->where('summary.orphan_entitlements.allocated_total', '80.00')
                ->where('summary.orphan_entitlements.disbursed_total', '30.00')
                ->where('summary.orphan_entitlements.restricted_balance', '50.00')
                ->where('summary.orphan_entitlements.orphans_with_pending_balance_count', 1)
                ->where('summary.operational.sponsored_orphans_count', 2)
                ->where('summary.operational.uncovered_current_month_count', 1)
                ->where('summary.operational.current_month_expenses', '10.00')
            );

        // Verify all 8 reports & zero families.notes leakage:
        $this->actingAs($this->auditor)
            ->get('/reports/orphans?has_restricted_balance=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reports/Index', shouldExist: false)
                ->where('summary.total_count', 1)
                ->where('summary.total_restricted', '50.00')
                ->where('rows.data.0.orphan_code', 'ORP-R1')
                ->missing('rows.data.0.notes')
            );

        $this->actingAs($this->auditor)
            ->get('/reports/deposits')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reports/Index', shouldExist: false)
                ->where('summary.total_count', 2) // Original posted + original reversed (no reversal row duplicate)
                ->where('summary.active_total', '500.00') // Reversed 200 contributes 0.00!
            );

        $this->actingAs($this->auditor)
            ->get('/reports/sponsor-accounts?has_balance=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reports/Index', shouldExist: false)
                ->where('summary.total_ledger', '400.00')
                ->where('summary.total_pending', '50.00')
                ->where('summary.total_available', '350.00')
            );

        $this->actingAs($this->auditor)
            ->get('/reports/uncovered-months?year=2027&month=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reports/Index', shouldExist: false)
                ->where('summary.total_count', 1)
                ->where('rows.data.0.orphan_code', 'ORP-R2')
            );

        foreach (['sponsors', 'allocations', 'expenses', 'in-kind'] as $key) {
            $this->actingAs($this->auditor)
                ->get("/reports/{$key}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('Reports/Index', shouldExist: false));
        }

        // Unknown report key -> 404.
        $this->actingAs($this->auditor)
            ->get('/reports/unknown-key')
            ->assertNotFound();

        // Rate rise after allocation (AMENDMENT-2027-02): orphan1 was allocated 100 for Jan 2027;
        // if a new approved rate of 120 takes effect for Jan 2027, orphan1 now shows as uncovered!
        $rate->update(['effective_to' => '2026-12-31']);
        SponsorshipRate::create([
            'age_bracket_id' => $bracket->id,
            'total_amount' => '120.00',
            'orphan_share' => '100.00',
            'association_share' => '20.00',
            'effective_from' => '2027-01-01',
            'approved_by' => $this->admin->id,
        ]);

        $this->actingAs($this->auditor)
            ->get('/reports/uncovered-months?year=2027&month=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_count', 2)
            );
    }

    public function test_dashboard_stays_accessible_without_dashboard_view_and_reports_require_permission(): void
    {
        $this->actingAs($this->cashier)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewSummary', false)
                ->where('summary', null)
            );

        $this->actingAs($this->cashier)
            ->get('/reports/orphans')
            ->assertForbidden();

        $this->actingAs($this->cashier)
            ->get('/reports/orphans/export?format=xlsx')
            ->assertForbidden();

        $this->actingAs($this->cashier)
            ->get('/reports/orphans/export?format=pdf')
            ->assertForbidden();
    }

    public function test_exports_valid_xlsx_and_pdf_with_audit_logs_and_rejects_invalid_format(): void
    {
        $family = Family::create([
            'family_code' => 'FAM-EXP-1',
            'family_name' => 'أسرة التصدير',
            'status' => 'active',
            'notes' => 'SECRET_FAMILY_NOTE_NEVER_EXPORT',
        ]);

        Orphan::create([
            'orphan_code' => 'ORP-EXP-1',
            'family_id' => $family->id,
            'full_name' => 'يتيم التصدير',
            'gender' => 'male',
            'birth_date' => '2020-01-01',
            'benefit_status' => 'active',
            'benefit_start_date' => '2026-01-01',
            'sponsorship_status' => 'unsponsored',
        ]);

        // Invalid format rejected with 302 validation error.
        $this->actingAs($this->auditor)
            ->get('/reports/orphans/export?format=csv')
            ->assertSessionHasErrors('format');

        // Valid XLSX download (PK ZIP header) + audit log.
        $xlsxResponse = $this->actingAs($this->auditor)
            ->get('/reports/orphans/export?format=xlsx')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $xlsxPath = $xlsxResponse->getFile()->getPathname();
        $xlsxBytes = file_get_contents($xlsxPath);
        $this->assertNotFalse($xlsxBytes);
        $this->assertStringStartsWith('PK', $xlsxBytes);
        $this->assertStringNotContainsString('SECRET_FAMILY_NOTE_NEVER_EXPORT', $xlsxBytes);

        $this->assertTrue(
            AuditLog::where('action', 'report.exported')
                ->where('user_id', $this->auditor->id)
                ->get()
                ->contains(fn (AuditLog $log) => ($log->new_values['format'] ?? null) === 'xlsx' && ($log->new_values['report_key'] ?? null) === 'orphans')
        );

        // Valid PDF download (%PDF header) + audit log.
        $pdfResponse = $this->actingAs($this->auditor)
            ->get('/reports/orphans/export?format=pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $pdfBytes = $pdfResponse->getContent();
        $this->assertStringStartsWith('%PDF', (string) $pdfBytes);
        $this->assertStringNotContainsString('SECRET_FAMILY_NOTE_NEVER_EXPORT', (string) $pdfBytes);

        $this->assertTrue(
            AuditLog::where('action', 'report.exported')
                ->where('user_id', $this->auditor->id)
                ->get()
                ->contains(fn (AuditLog $log) => ($log->new_values['format'] ?? null) === 'pdf' && ($log->new_values['report_key'] ?? null) === 'orphans')
        );
    }
}
