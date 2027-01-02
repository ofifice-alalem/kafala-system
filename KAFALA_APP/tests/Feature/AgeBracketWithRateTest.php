<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\ExpenseCategory;
use App\Models\Role;
use App\Models\SponsorshipRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AgeBracketWithRateTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(array $permissions): User
    {
        $role = Role::factory()->create([
            'permissions' => $permissions,
        ]);

        return User::factory()->create([
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }

    public function test_creating_age_bracket_with_rate_computes_shares_from_active_deductions(): void
    {
        ExpenseCategory::create([
            'code' => 'rent',
            'name' => 'إيجار',
            'is_active' => true,
            'deduct_from_sponsorship' => true,
            'sponsorship_deduction_amount' => '15.00',
        ]);
        ExpenseCategory::create([
            'code' => 'salaries',
            'name' => 'رواتب',
            'is_active' => true,
            'deduct_from_sponsorship' => true,
            'sponsorship_deduction_amount' => '25.00',
        ]);
        // Inactive category must be ignored
        ExpenseCategory::create([
            'code' => 'old_fee',
            'name' => 'رسم قديم',
            'is_active' => false,
            'deduct_from_sponsorship' => true,
            'sponsorship_deduction_amount' => '50.00',
        ]);

        $actor = $this->userWithPermissions(['age_brackets.view', 'age_brackets.manage', 'rates.manage']);

        $this->actingAs($actor)
            ->post('/age-brackets', [
                'name' => 'الفئة المتوسطة',
                'min_age_years' => 7,
                'max_age_years' => 12,
                'gender_scope' => 'all',
                'alert_months_before' => 3,
                'rate_total_amount' => '200.00',
                'rate_effective_from' => '2027-02-01',
            ])
            ->assertRedirect();

        $bracket = AgeBracket::where('name', 'الفئة المتوسطة')->firstOrFail();
        $rate = SponsorshipRate::where('age_bracket_id', $bracket->id)->firstOrFail();

        $this->assertSame('200.00', $rate->total_amount);
        $this->assertSame('40.00', $rate->association_share);
        $this->assertSame('160.00', $rate->orphan_share);
        $this->assertNull($rate->approved_by);
        $this->assertSame($actor->id, $rate->created_by);
    }

    public function test_updating_age_bracket_rate_creates_new_draft_without_altering_approved_rate(): void
    {
        ExpenseCategory::create([
            'code' => 'admin',
            'name' => 'إدارية',
            'is_active' => true,
            'deduct_from_sponsorship' => true,
            'sponsorship_deduction_amount' => '20.00',
        ]);

        $approver = $this->userWithPermissions(['rates.approve']);
        $actor = $this->userWithPermissions(['age_brackets.view', 'age_brackets.manage', 'rates.manage']);

        $bracket = AgeBracket::factory()->create(['name' => 'الصغرى']);
        $approved = SponsorshipRate::factory()->create([
            'age_bracket_id' => $bracket->id,
            'total_amount' => '150.00',
            'orphan_share' => '130.00',
            'association_share' => '20.00',
            'effective_from' => '2027-01-01',
            'created_by' => $approver->id,
            'approved_by' => $approver->id,
            'approved_at' => now(),
        ]);

        $this->actingAs($actor)
            ->patch("/age-brackets/{$bracket->id}", [
                'name' => 'الصغرى المعدلة',
                'min_age_years' => $bracket->min_age_years,
                'max_age_years' => $bracket->max_age_years,
                'gender_scope' => $bracket->gender_scope,
                'alert_months_before' => $bracket->alert_months_before,
                'rate_total_amount' => '180.00',
                'rate_effective_from' => '2027-03-01',
            ])
            ->assertRedirect();

        $this->assertSame('150.00', $approved->fresh()->total_amount);
        $this->assertNotNull($approved->fresh()->approved_by);

        $draft = SponsorshipRate::where('age_bracket_id', $bracket->id)->whereNull('approved_by')->firstOrFail();
        $this->assertSame('180.00', $draft->total_amount);
        $this->assertSame('20.00', $draft->association_share);
        $this->assertSame('160.00', $draft->orphan_share);

        $this->actingAs($actor)
            ->get('/age-brackets')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('AgeBrackets/Index')
                ->where('activeDeductionTotal', '20.00')
                ->where('brackets.data.0.current_rate.total_amount', '150.00')
                ->where('brackets.data.0.pending_rate.total_amount', '180.00')
            );
    }

    public function test_rate_below_active_deductions_is_rejected_and_missing_rates_permission_is_forbidden(): void
    {
        ExpenseCategory::create([
            'code' => 'ops',
            'name' => 'تشغيلية',
            'is_active' => true,
            'deduct_from_sponsorship' => true,
            'sponsorship_deduction_amount' => '50.00',
        ]);

        $both = $this->userWithPermissions(['age_brackets.manage', 'rates.manage']);
        $onlyBrackets = $this->userWithPermissions(['age_brackets.manage']);

        $this->actingAs($both)
            ->post('/age-brackets', [
                'name' => 'اختبار رفض',
                'min_age_years' => 0,
                'max_age_years' => 5,
                'gender_scope' => 'all',
                'alert_months_before' => 2,
                'rate_total_amount' => '30.00',
                'rate_effective_from' => '2027-02-01',
            ])
            ->assertSessionHasErrors('rate_total_amount');

        $this->assertDatabaseMissing('age_brackets', ['name' => 'اختبار رفض']);

        $this->actingAs($onlyBrackets)
            ->post('/age-brackets', [
                'name' => 'بدون صلاحية تسعير',
                'min_age_years' => 0,
                'max_age_years' => 5,
                'gender_scope' => 'all',
                'alert_months_before' => 2,
                'rate_total_amount' => '100.00',
                'rate_effective_from' => '2027-02-01',
            ])
            ->assertForbidden();
    }
}
