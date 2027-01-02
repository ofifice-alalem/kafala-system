<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\PaymentMethodController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SystemSettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AgeBracketController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\AllocationController;
use App\Http\Controllers\AssociationExpenseController;
use App\Http\Controllers\AssociationExpenseReportController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DisbursementController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\GuardianController;
use App\Http\Controllers\InKindAidDisbursementController;
use App\Http\Controllers\InKindAidTypeController;
use App\Http\Controllers\OrphanController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SponsorController;
use App\Http\Controllers\SponsorDispositionController;
use App\Http\Controllers\SponsorshipController;
use App\Http\Controllers\SponsorshipRateController;
use App\Http\Controllers\TreasuryController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Families (Phase 01 S3 — non-destructive, no DELETE route)
    Route::get('/families', [FamilyController::class, 'index'])
        ->middleware('permission:families.view')
        ->name('families.index');
    Route::get('/families/create', [FamilyController::class, 'create'])
        ->middleware('permission:families.create')
        ->name('families.create');
    Route::post('/families', [FamilyController::class, 'store'])
        ->middleware('permission:families.create')
        ->name('families.store');
    Route::get('/families/{family}', [FamilyController::class, 'show'])
        ->middleware('permission:families.view')
        ->name('families.show');
    Route::patch('/families/{family}', [FamilyController::class, 'update'])
        ->middleware('permission:families.update')
        ->name('families.update');

    // Orphans (Phase 01 S4 — non-destructive, no DELETE route)
    Route::get('/orphans', [OrphanController::class, 'index'])
        ->middleware('permission:orphans.view')
        ->name('orphans.index');
    Route::post('/orphans', [OrphanController::class, 'store'])
        ->middleware('permission:orphans.create')
        ->name('orphans.store');
    Route::get('/orphans/{orphan}', [OrphanController::class, 'show'])
        ->middleware('permission:orphans.view')
        ->name('orphans.show');
    Route::patch('/orphans/{orphan}', [OrphanController::class, 'update'])
        ->middleware('permission:orphans.update')
        ->name('orphans.update');
    Route::post('/orphans/{orphan}/terminate-benefit', [OrphanController::class, 'terminateBenefit'])
        ->middleware('permission:orphans.terminate_benefit')
        ->name('orphans.terminate-benefit');

    // Historical Guardians (Phase 01 S5 — non-destructive, no DELETE or standalone close route)
    Route::get('/orphans/{orphan}/guardians', [GuardianController::class, 'index'])
        ->middleware('permission:guardians.view')
        ->name('orphans.guardians.index');
    Route::post('/orphans/{orphan}/guardians', [GuardianController::class, 'store'])
        ->middleware('permission:guardians.create')
        ->name('orphans.guardians.store');
    Route::patch('/orphans/{orphan}/guardians/{guardian}', [GuardianController::class, 'update'])
        ->middleware('permission:guardians.update')
        ->scopeBindings()
        ->name('orphans.guardians.update');

    // Age Brackets & Sponsorship Rates (Phase 02 S1 — non-destructive, no DELETE route)
    Route::get('/age-brackets', [AgeBracketController::class, 'index'])
        ->middleware('permission:age_brackets.view')
        ->name('age-brackets.index');
    Route::post('/age-brackets', [AgeBracketController::class, 'store'])
        ->middleware('permission:age_brackets.manage')
        ->name('age-brackets.store');
    Route::post('/age-brackets/tracks/{gender}', [AgeBracketController::class, 'saveTrack'])
        ->middleware('permission:age_brackets.manage')
        ->whereIn('gender', ['male', 'female'])
        ->name('age-brackets.tracks.save');
    Route::patch('/age-brackets/{ageBracket}', [AgeBracketController::class, 'update'])
        ->middleware('permission:age_brackets.manage')
        ->name('age-brackets.update');

    Route::get('/sponsorship-rates', [SponsorshipRateController::class, 'index'])
        ->middleware('permission:rates.view')
        ->name('sponsorship-rates.index');
    Route::post('/sponsorship-rates', [SponsorshipRateController::class, 'store'])
        ->middleware('permission:rates.manage')
        ->name('sponsorship-rates.store');
    Route::patch('/sponsorship-rates/{rate}', [SponsorshipRateController::class, 'update'])
        ->middleware('permission:rates.manage')
        ->name('sponsorship-rates.update');
    Route::post('/sponsorship-rates/{rate}/approve', [SponsorshipRateController::class, 'approve'])
        ->middleware('permission:rates.approve')
        ->name('sponsorship-rates.approve');
    Route::post('/sponsorship-rates/{rate}/cancel', [SponsorshipRateController::class, 'cancel'])
        ->name('sponsorship-rates.cancel');

    // Sponsors (Phase 02 S2 — non-destructive, no DELETE route)
    Route::get('/sponsors', [SponsorController::class, 'index'])
        ->middleware('permission:sponsors.view')
        ->name('sponsors.index');
    Route::post('/sponsors', [SponsorController::class, 'store'])
        ->middleware('permission:sponsors.create')
        ->name('sponsors.store');
    Route::get('/sponsors/{sponsor}', [SponsorController::class, 'show'])
        ->middleware('permission:sponsors.view')
        ->name('sponsors.show');
    Route::patch('/sponsors/{sponsor}', [SponsorController::class, 'update'])
        ->middleware('permission:sponsors.update')
        ->name('sponsors.update');

    // Sponsorships (Phase 02 S3 — non-destructive, no DELETE route)
    Route::get('/sponsorships', [SponsorshipController::class, 'index'])
        ->middleware('permission:sponsorships.view')
        ->name('sponsorships.index');
    Route::post('/sponsorships', [SponsorshipController::class, 'store'])
        ->middleware('permission:sponsorships.create')
        ->name('sponsorships.store');
    Route::patch('/sponsorships/{sponsorship}/first-billing-month', [SponsorshipController::class, 'completeFirstBillingMonth'])
        ->middleware('permission:sponsorships.update')
        ->name('sponsorships.complete-first-billing-month');
    Route::post('/sponsorships/{sponsorship}/end', [SponsorshipController::class, 'end'])
        ->middleware('permission:sponsorships.update')
        ->name('sponsorships.end');

    // Alerts (Phase 02 S4 — non-destructive, no DELETE route)
    Route::get('/alerts', [AlertController::class, 'index'])
        ->middleware('permission:alerts.view')
        ->name('alerts.index');
    Route::post('/alerts/generate', [AlertController::class, 'generate'])
        ->middleware('permission:alerts.manage')
        ->name('alerts.generate');
    Route::patch('/alerts/{alert}/status', [AlertController::class, 'updateStatus'])
        ->middleware('permission:alerts.manage')
        ->name('alerts.update-status');

    // Sponsor Deposits & Accounts (Phase 03 S2 / S6 — non-destructive, no DELETE route)
    Route::get('/receipts', [ReceiptController::class, 'index'])
        ->middleware('permission:receipts.view')
        ->name('receipts.index');
    Route::post('/receipts', [ReceiptController::class, 'store'])
        ->middleware('permission:receipts.create')
        ->name('receipts.store');
    Route::get('/receipts/{receipt}/print', [ReceiptController::class, 'print'])
        ->middleware('permission:receipts.print')
        ->whereNumber('receipt')
        ->name('receipts.print');
    Route::get('/receipts/{receipt}', [ReceiptController::class, 'show'])
        ->middleware('permission:receipts.view')
        ->whereNumber('receipt')
        ->name('receipts.show');
    Route::post('/receipts/{receipt}/reverse', [ReceiptController::class, 'reverse'])
        ->middleware('permission:receipts.reverse')
        ->whereNumber('receipt')
        ->name('receipts.reverse');
    Route::get('/sponsors/{sponsor}/account', [ReceiptController::class, 'sponsorAccount'])
        ->middleware('permission:sponsor_accounts.view')
        ->whereNumber('sponsor')
        ->name('sponsors.account');

    // Sponsorship Allocations (Phase 03 S3 / S6 — non-destructive, no DELETE route)
    Route::get('/allocations', [AllocationController::class, 'index'])
        ->middleware('permission:allocations.view')
        ->name('allocations.index');
    Route::get('/allocations/create', [AllocationController::class, 'create'])
        ->middleware('permission:allocations.create')
        ->name('allocations.create');
    Route::post('/allocations', [AllocationController::class, 'store'])
        ->middleware('permission:allocations.create')
        ->name('allocations.store');
    Route::post('/allocations/batch', [AllocationController::class, 'batch'])
        ->middleware('permission:allocations.create')
        ->name('allocations.batch');
    Route::post('/allocations/top-up', [AllocationController::class, 'topUp'])
        ->middleware('permission:allocations.create')
        ->name('allocations.top-up');
    Route::get('/allocations/{allocation}', [AllocationController::class, 'show'])
        ->middleware('permission:allocations.view')
        ->whereNumber('allocation')
        ->name('allocations.show');
    Route::post('/allocations/{allocation}/reverse', [AllocationController::class, 'reverse'])
        ->middleware('permission:allocations.reverse')
        ->whereNumber('allocation')
        ->name('allocations.reverse');
    Route::get('/sponsorships/{sponsorship}/eligible-months', [AllocationController::class, 'eligibleMonths'])
        ->middleware('permission:allocations.view')
        ->whereNumber('sponsorship')
        ->name('sponsorships.eligible-months');

    // Sponsor Balance Dispositions (Phase 03 S5 — non-destructive, no DELETE route)
    Route::get('/sponsors/{sponsor}/dispositions', [SponsorDispositionController::class, 'index'])
        ->middleware('permission:sponsor_accounts.view')
        ->name('sponsors.dispositions.index');
    Route::post('/sponsors/{sponsor}/dispositions', [SponsorDispositionController::class, 'store'])
        ->name('sponsors.dispositions.store');
    Route::post('/dispositions/{disposition}/execute', [SponsorDispositionController::class, 'execute'])
        ->name('dispositions.execute');
    Route::post('/dispositions/{disposition}/cancel', [SponsorDispositionController::class, 'cancel'])
        ->middleware('permission:sponsor_accounts.dispose_pending')
        ->name('dispositions.cancel');

    // Orphan Entitlements & Disbursements (Phase 04 S2 / S3 — non-destructive, no DELETE route)
    Route::get('/orphans/{orphan}/entitlements', [DisbursementController::class, 'orphanEntitlements'])
        ->middleware('permission:disbursements.view')
        ->whereNumber('orphan')
        ->name('orphans.entitlements');
    Route::get('/disbursements', [DisbursementController::class, 'index'])
        ->middleware('permission:disbursements.view')
        ->name('disbursements.index');
    Route::post('/disbursements', [DisbursementController::class, 'store'])
        ->middleware('permission:disbursements.create')
        ->name('disbursements.store');
    Route::get('/disbursements/{disbursement}/print', [DisbursementController::class, 'print'])
        ->middleware('permission:disbursements.print')
        ->whereNumber('disbursement')
        ->name('disbursements.print');
    Route::get('/disbursements/{disbursement}', [DisbursementController::class, 'show'])
        ->middleware('permission:disbursements.view')
        ->whereNumber('disbursement')
        ->name('disbursements.show');
    Route::post('/disbursements/{disbursement}/reverse', [DisbursementController::class, 'reverse'])
        ->middleware('permission:disbursements.reverse')
        ->whereNumber('disbursement')
        ->name('disbursements.reverse');

    // Association Expense Categories & Actual Expenses (Phase 05 S1 — non-destructive, no DELETE route)
    Route::get('/expense-categories', [ExpenseCategoryController::class, 'index'])
        ->middleware('permission:expense_categories.view')
        ->name('expense-categories.index');
    Route::post('/expense-categories', [ExpenseCategoryController::class, 'store'])
        ->middleware('permission:expense_categories.manage')
        ->name('expense-categories.store');
    Route::patch('/expense-categories/{expenseCategory}', [ExpenseCategoryController::class, 'update'])
        ->middleware('permission:expense_categories.manage')
        ->whereNumber('expenseCategory')
        ->name('expense-categories.update');

    Route::get('/association-expenses', [AssociationExpenseController::class, 'index'])
        ->middleware('permission:expenses.view')
        ->name('association-expenses.index');
    Route::post('/association-expenses', [AssociationExpenseController::class, 'store'])
        ->middleware('permission:expenses.create')
        ->name('association-expenses.store');
    Route::post('/association-expenses/{expense}/reverse', [AssociationExpenseController::class, 'reverse'])
        ->middleware('permission:expenses.reverse')
        ->whereNumber('expense')
        ->name('association-expenses.reverse');
    Route::get('/association-expenses/reports', [AssociationExpenseReportController::class, 'index'])
        ->middleware('permission:expenses.view')
        ->name('association-expenses.reports');

    // Treasury Overview & Read-Only Ledger (Phase 05 S2)
    Route::get('/treasury', [TreasuryController::class, 'index'])
        ->middleware('permission:treasury.view')
        ->name('treasury.index');
    Route::get('/treasury/transactions', [TreasuryController::class, 'transactions'])
        ->middleware('permission:treasury.view')
        ->name('treasury.transactions');

    // In-Kind Aid Types & Disbursements (Phase 06 S1 — editable with audit log, no DELETE route)
    Route::get('/in-kind-aid-types', [InKindAidTypeController::class, 'index'])
        ->middleware('permission:aid.view')
        ->name('in-kind-aid-types.index');
    Route::post('/in-kind-aid-types', [InKindAidTypeController::class, 'store'])
        ->middleware('permission:aid.manage')
        ->name('in-kind-aid-types.store');
    Route::patch('/in-kind-aid-types/{inKindAidType}', [InKindAidTypeController::class, 'update'])
        ->middleware('permission:aid.manage')
        ->whereNumber('inKindAidType')
        ->name('in-kind-aid-types.update');

    Route::get('/in-kind-aid', [InKindAidDisbursementController::class, 'index'])
        ->middleware('permission:aid.view')
        ->name('in-kind-aid.index');
    Route::post('/in-kind-aid', [InKindAidDisbursementController::class, 'store'])
        ->middleware('permission:aid.create')
        ->name('in-kind-aid.store');
    Route::patch('/in-kind-aid/{inKindAidDisbursement}', [InKindAidDisbursementController::class, 'update'])
        ->middleware('permission:aid.update')
        ->whereNumber('inKindAidDisbursement')
        ->name('in-kind-aid.update');

    // Reports Hub & Exports (Phase 07 S1/S3 — read-only; printing is done via exported PDF)
    Route::get('/reports', [ReportController::class, 'index'])
        ->middleware('permission:reports.view')
        ->name('reports.index');
    Route::get('/reports/{reportKey}/export', [ReportController::class, 'export'])
        ->middleware('permission:reports.export')
        ->name('reports.export');
    Route::get('/reports/{reportKey}', [ReportController::class, 'show'])
        ->middleware('permission:reports.view')
        ->name('reports.show');

    Route::middleware('role:system_admin')->group(function () {
        // Users
        Route::get('/users', [UserController::class, 'index'])
            ->middleware('permission:view')
            ->name('users.index');
        Route::post('/users', [UserController::class, 'store'])
            ->middleware('permission:create')
            ->name('users.store');
        Route::patch('/users/{user}', [UserController::class, 'update'])
            ->middleware('permission:update')
            ->name('users.update');

        // Roles
        Route::get('/roles', [RoleController::class, 'index'])
            ->middleware('permission:view')
            ->name('roles.index');
        Route::post('/roles', [RoleController::class, 'store'])
            ->middleware('permission:create')
            ->name('roles.store');
        Route::patch('/roles/{role}', [RoleController::class, 'update'])
            ->middleware('permission:update')
            ->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])
            ->middleware('permission:update')
            ->name('roles.destroy');

        // Settings & Payment Methods
        Route::get('/settings', [SystemSettingController::class, 'index'])
            ->middleware('permission:view')
            ->name('settings.index');
        Route::patch('/settings/{setting}', [SystemSettingController::class, 'update'])
            ->middleware('permission:update')
            ->name('settings.update');
        Route::post('/payment-methods', [PaymentMethodController::class, 'store'])
            ->middleware('permission:create')
            ->name('payment-methods.store');
        Route::patch('/payment-methods/{paymentMethod}', [PaymentMethodController::class, 'update'])
            ->middleware('permission:update')
            ->name('payment-methods.update');

        // Audit Logs (read-only)
        Route::get('/audit-logs', [AuditLogController::class, 'index'])
            ->middleware('permission:view')
            ->name('audit-logs.index');
    });
});
