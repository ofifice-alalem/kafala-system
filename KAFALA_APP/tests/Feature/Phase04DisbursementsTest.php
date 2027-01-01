<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\Disbursement;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Orphan;
use App\Models\PaymentMethod;
use App\Models\ReceiptItem;
use App\Models\Role;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\SponsorshipRate;
use App\Models\TreasuryTransaction;
use App\Models\User;
use App\Support\BusinessTimezone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Phase04DisbursementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function makeUser(array $permissions, string $code): User
    {
        $role = Role::create([
            'code' => $code,
            'name' => $code,
            'permissions' => $permissions,
            'is_system' => false,
        ]);

        return User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
    }

    public function test_partial_fifo_disbursement_across_base_and_top_up_lines_with_reversal_and_phase03_blocking(): void
    {
        $now = BusinessTimezone::now();
        $year = (int) $now->year;
        $today = $now->toDateString();

        $actor = $this->makeUser([
            'receipts.create',
            'allocations.create',
            'allocations.reverse',
            'disbursements.view',
            'disbursements.create',
            'disbursements.reverse',
            'disbursements.print',
        ], 'p04_int_fifo_'.uniqid());

        $approver = User::factory()->create(['is_active' => true]);
        $bracket = AgeBracket::create([
            'name' => 'P04 FIFO 0-18',
            'min_age_years' => 0,
            'max_age_years' => 18,
            'gender_scope' => 'all',
            'is_active' => true,
        ]);

        // Initial rate: 100.00 total (80.00 orphan, 20.00 association)
        $rate1 = SponsorshipRate::create([
            'age_bracket_id' => $bracket->id,
            'total_amount' => '100.00',
            'orphan_share' => '80.00',
            'association_share' => '20.00',
            'effective_from' => sprintf('%04d-01-01', $year - 1),
            'effective_to' => null,
            'status' => 'approved',
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'created_by' => $actor->id,
        ]);

        $method = PaymentMethod::query()->where('is_active', true)->first()
            ?? PaymentMethod::create(['name' => 'نقداً', 'is_active' => true]);

        $family = Family::factory()->create();
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $orphan = Orphan::factory()->create([
            'family_id' => $family->id,
            'birth_date' => sprintf('%04d-01-01', $year - 8),
            'benefit_status' => 'active',
            'benefit_start_date' => sprintf('%04d-01-01', $year),
            'sponsorship_status' => 'sponsored',
        ]);
        $guardian = Guardian::create([
            'orphan_id' => $orphan->id,
            'full_name' => 'والدة اليتيم',
            'relationship' => 'mother',
            'phone' => '0911112233',
            'effective_from' => sprintf('%04d-01-01', $year),
            'is_current' => true,
        ]);
        $sponsorship = Sponsorship::create([
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate1->id,
            'sponsorship_type' => 'general',
            'start_date' => sprintf('%04d-01-01', $year),
            'start_billing_year' => $year,
            'start_billing_month' => 1,
            'status' => 'active',
            'created_by' => $actor->id,
        ]);

        // Sponsor deposits 500.00
        $this->actingAs($actor)->postJson('/receipts', [
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $method->id,
            'payment_date' => $today,
            'total_amount' => '500.00',
        ])->assertCreated();

        // Allocate month 2 under rate1 (base orphan_share = 80.00)
        $this->actingAs($actor)->postJson('/allocations', [
            'sponsor_id' => $sponsor->id,
            'items' => [
                ['sponsorship_id' => $sponsorship->id, 'billing_year' => $year, 'billing_month' => 2],
            ],
        ])->assertCreated();

        $month2BaseItem = ReceiptItem::query()
            ->where('orphan_id', $orphan->id)
            ->where('billing_year', $year)
            ->where('billing_month', 2)
            ->where('line_kind', 'base')
            ->firstOrFail();

        // Approve rate increase effective Y-02-01: 150.00 total (120.00 orphan, 30.00 association — exact 80%/20% ratio)
        $rate1->update(['effective_to' => sprintf('%04d-01-31', $year)]);
        SponsorshipRate::create([
            'age_bracket_id' => $bracket->id,
            'total_amount' => '150.00',
            'orphan_share' => '120.00',
            'association_share' => '30.00',
            'effective_from' => sprintf('%04d-02-01', $year),
            'effective_to' => null,
            'status' => 'approved',
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'created_by' => $actor->id,
        ]);

        // Top-up month 2 by 50.00 (adds top_up orphan_share = 40.00)
        $topUpAllocationId = (int) $this->actingAs($actor)->postJson('/allocations/top-up', [
            'base_item_id' => $month2BaseItem->id,
            'amount' => '50.00',
        ])->assertCreated()->json('allocation.id');

        $month2TopUpItem = ReceiptItem::query()
            ->where('orphan_id', $orphan->id)
            ->where('billing_year', $year)
            ->where('billing_month', 2)
            ->where('line_kind', 'top_up')
            ->firstOrFail();

        // Allocate month 3 under new rate (base orphan_share = 120.00)
        $this->actingAs($actor)->postJson('/allocations', [
            'sponsor_id' => $sponsor->id,
            'items' => [
                ['sponsorship_id' => $sponsorship->id, 'billing_year' => $year, 'billing_month' => 3],
            ],
        ])->assertCreated();

        $month3BaseItem = ReceiptItem::query()
            ->where('orphan_id', $orphan->id)
            ->where('billing_year', $year)
            ->where('billing_month', 3)
            ->where('line_kind', 'base')
            ->firstOrFail();

        // Total allocated = 80.00 + 40.00 + 120.00 = 240.00
        $this->actingAs($actor)->getJson("/orphans/{$orphan->id}/entitlements")
            ->assertOk()
            ->assertJsonPath('entitlements.allocated_total', '240.00')
            ->assertJsonPath('entitlements.disbursed_total', '0.00')
            ->assertJsonPath('entitlements.available_restricted_balance', '240.00');

        // Partial FIFO Disbursement #1 = 95.00 -> consumes month2 base (80.00) + partial month2 top_up (15.00)
        $d1 = $this->actingAs($actor)->postJson('/disbursements', [
            'orphan_id' => $orphan->id,
            'guardian_id' => $guardian->id,
            'payment_method_id' => $method->id,
            'disbursement_date' => $today,
            'total_amount' => '95.00',
        ])->assertCreated();

        $d1Id = (int) $d1->json('disbursement.id');
        $d1Items = $d1->json('disbursement.items');
        $this->assertCount(2, $d1Items);
        $this->assertSame($month2BaseItem->id, $d1Items[0]['receipt_item_id']);
        $this->assertSame('80.00', $d1Items[0]['amount']);
        $this->assertSame($month2TopUpItem->id, $d1Items[1]['receipt_item_id']);
        $this->assertSame('15.00', $d1Items[1]['amount']);

        // Partial FIFO Disbursement #2 = 55.00 -> consumes remaining month2 top_up (25.00) + partial month3 base (30.00)
        $d2 = $this->actingAs($actor)->postJson('/disbursements', [
            'orphan_id' => $orphan->id,
            'guardian_id' => $guardian->id,
            'payment_method_id' => $method->id,
            'disbursement_date' => $today,
            'total_amount' => '55.00',
        ])->assertCreated();

        $d2Id = (int) $d2->json('disbursement.id');
        $d2Items = $d2->json('disbursement.items');
        $this->assertCount(2, $d2Items);
        $this->assertSame($month2TopUpItem->id, $d2Items[0]['receipt_item_id']);
        $this->assertSame('25.00', $d2Items[0]['amount']);
        $this->assertSame($month3BaseItem->id, $d2Items[1]['receipt_item_id']);
        $this->assertSame('30.00', $d2Items[1]['amount']);

        // Remaining balance = 240.00 - 150.00 = 90.00
        $this->actingAs($actor)->getJson("/orphans/{$orphan->id}/entitlements")
            ->assertOk()
            ->assertJsonPath('entitlements.disbursed_total', '150.00')
            ->assertJsonPath('entitlements.available_restricted_balance', '90.00');

        // Reversing top_up allocation blocked with 409 while active disbursement_items reference it
        $this->actingAs($actor)->postJson("/allocations/{$topUpAllocationId}/reverse", [
            'reversal_reason' => 'محاولة عكس تكميل مصروف',
        ])->assertStatus(409);

        // Reverse both disbursements -> restores full 240.00 and unblocks top_up reversal
        $this->actingAs($actor)->postJson("/disbursements/{$d2Id}/reverse", [
            'reversal_reason' => 'عكس الصرف الثاني',
        ])->assertCreated();
        $this->actingAs($actor)->postJson("/disbursements/{$d1Id}/reverse", [
            'reversal_reason' => 'عكس الصرف الأول',
        ])->assertCreated();

        $this->actingAs($actor)->getJson("/orphans/{$orphan->id}/entitlements")
            ->assertOk()
            ->assertJsonPath('entitlements.disbursed_total', '0.00')
            ->assertJsonPath('entitlements.available_restricted_balance', '240.00');

        $this->actingAs($actor)->postJson("/allocations/{$topUpAllocationId}/reverse", [
            'reversal_reason' => 'عكس التكميل بعد عكس الصرف',
        ])->assertCreated();

        // Treasury entries remained strictly in orphan_restricted
        $this->assertSame(
            0,
            TreasuryTransaction::query()
                ->where('reference_type', 'disbursement')
                ->where('fund_bucket', '!=', 'orphan_restricted')
                ->count(),
        );
    }

    public function test_inertia_pages_and_permission_gated_props_for_disbursements_and_orphan_show(): void
    {
        $now = BusinessTimezone::now();
        $family = Family::factory()->create();
        $orphan = Orphan::factory()->create(['family_id' => $family->id]);
        $guardian = Guardian::create([
            'orphan_id' => $orphan->id,
            'full_name' => 'الأم',
            'relationship' => 'mother',
            'effective_from' => sprintf('%04d-01-01', $now->year),
            'is_current' => true,
        ]);
        $method = PaymentMethod::query()->where('is_active', true)->first()
            ?? PaymentMethod::create(['name' => 'نقداً', 'is_active' => true]);

        $creator = $this->makeUser([
            'orphans.view',
            'disbursements.view',
            'disbursements.create',
            'disbursements.reverse',
            'disbursements.print',
        ], 'p04_ui_full_'.uniqid());
        $viewOnly = $this->makeUser(['orphans.view', 'disbursements.view'], 'p04_ui_view_'.uniqid());
        $orphanOnly = $this->makeUser(['orphans.view'], 'p04_ui_orphan_only_'.uniqid());

        $disbursement = Disbursement::factory()->create([
            'orphan_id' => $orphan->id,
            'guardian_id' => $guardian->id,
            'payment_method_id' => $method->id,
            'created_by' => $creator->id,
            'total_amount' => '145.00',
            'status' => 'posted',
        ]);

        // Orphan without disbursements.view receives no entitlements, disbursements, or paymentMethods
        $this->actingAs($orphanOnly)->get("/orphans/{$orphan->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orphans/Show')
                ->where('canViewDisbursements', false)
                ->where('canCreateDisbursement', false)
                ->where('entitlements', null)
                ->has('disbursements', 0)
                ->has('paymentMethods', 0)
            );

        // User with disbursements.view (no create) gets entitlements & disbursements, but no paymentMethods
        $this->actingAs($viewOnly)->get("/orphans/{$orphan->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orphans/Show')
                ->where('canViewDisbursements', true)
                ->where('canCreateDisbursement', false)
                ->has('disbursements', 1)
                ->has('paymentMethods', 0)
            );

        // Full user receives paymentMethods on Orphans/Show and can view Disbursements/Index & Show
        $this->actingAs($creator)->get("/orphans/{$orphan->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orphans/Show')
                ->where('canViewDisbursements', true)
                ->where('canCreateDisbursement', true)
                ->where('canPrintDisbursement', true)
                ->has('disbursements', 1)
                ->where('disbursements.0.disbursement_number', $disbursement->disbursement_number)
            );

        $this->actingAs($creator)->get('/disbursements')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Disbursements/Index')
                ->has('disbursements.data', 1)
            );

        $this->actingAs($creator)->get("/disbursements/{$disbursement->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Disbursements/Show')
                ->where('disbursement.id', $disbursement->id)
                ->where('canPrint', true)
                ->where('canReverse', true)
            );

        // View-only user sees canPrint=false and canReverse=false on Disbursements/Show
        $this->actingAs($viewOnly)->get("/disbursements/{$disbursement->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Disbursements/Show')
                ->where('canPrint', false)
                ->where('canReverse', false)
            );

        // Zero DELETE routes for disbursements and zero attachment routes
        $routes = collect(Route::getRoutes());
        $this->assertSame(
            [],
            $routes->filter(fn ($r) => str_starts_with($r->uri(), 'disbursements') && in_array('DELETE', $r->methods(), true))->all(),
        );
        $this->assertSame(
            [],
            $routes->filter(fn ($r) => str_contains($r->uri(), 'attachments'))->all(),
        );
    }
}
