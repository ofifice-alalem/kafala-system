<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\AuditLog;
use App\Models\Disbursement;
use App\Models\DisbursementItem;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Orphan;
use App\Models\PaymentMethod;
use App\Models\ReceiptItem;
use App\Models\Role;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\SponsorshipAllocation;
use App\Models\SponsorshipRate;
use App\Models\TreasuryTransaction;
use App\Models\User;
use App\Services\DisbursementService;
use App\Support\BusinessTimezone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase04S2Test extends TestCase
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

    /**
     * @return array{
     *   actor: User,
     *   sponsor: Sponsor,
     *   orphan: Orphan,
     *   guardian: Guardian,
     *   pastGuardian: Guardian,
     *   otherGuardian: Guardian,
     *   method: PaymentMethod,
     *   inactiveMethod: PaymentMethod,
     *   allocationId: int,
     *   today: string
     * }
     */
    private function makeAllocatedWorld(): array
    {
        $now = BusinessTimezone::now();
        $today = $now->toDateString();

        $actor = $this->makeUser([
            'receipts.create',
            'allocations.create',
            'allocations.reverse',
            'disbursements.view',
            'disbursements.create',
            'disbursements.reverse',
            'disbursements.approve_exception',
        ], 'p04_s2_actor_'.uniqid());

        $approver = User::factory()->create(['is_active' => true]);
        $bracket = AgeBracket::create([
            'name' => 'P04 S2 0-18',
            'min_age_years' => 0,
            'max_age_years' => 18,
            'gender_scope' => 'all',
            'is_active' => true,
        ]);
        $rate = SponsorshipRate::create([
            'age_bracket_id' => $bracket->id,
            'total_amount' => '180.00',
            'orphan_share' => '145.00',
            'association_share' => '35.00',
            'effective_from' => sprintf('%04d-01-01', $now->year - 1),
            'effective_to' => null,
            'status' => 'approved',
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'created_by' => $actor->id,
        ]);

        $method = PaymentMethod::query()->where('is_active', true)->first()
            ?? PaymentMethod::create(['name' => 'نقداً', 'is_active' => true]);
        $inactiveMethod = PaymentMethod::create(['name' => 'وسيلة موقوفة', 'is_active' => false]);

        $family = Family::factory()->create();
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $orphan = Orphan::factory()->create([
            'family_id' => $family->id,
            'birth_date' => sprintf('%04d-01-01', $now->year - 8),
            'benefit_status' => 'active',
            'benefit_start_date' => sprintf('%04d-01-01', $now->year),
            'sponsorship_status' => 'sponsored',
        ]);
        $otherOrphan = Orphan::factory()->create(['family_id' => $family->id]);

        $pastGuardian = Guardian::create([
            'orphan_id' => $orphan->id,
            'full_name' => 'وصي سابق',
            'relationship' => 'uncle',
            'phone' => '0910000010',
            'effective_from' => sprintf('%04d-01-01', $now->year - 1),
            'effective_to' => sprintf('%04d-12-31', $now->year - 1),
            'is_current' => false,
        ]);
        $guardian = Guardian::create([
            'orphan_id' => $orphan->id,
            'full_name' => 'وصي حالي',
            'relationship' => 'mother',
            'phone' => '0910000011',
            'effective_from' => sprintf('%04d-01-01', $now->year),
            'is_current' => true,
        ]);
        $otherGuardian = Guardian::create([
            'orphan_id' => $otherOrphan->id,
            'full_name' => 'وصي يتيم آخر',
            'relationship' => 'mother',
            'phone' => '0910000012',
            'effective_from' => sprintf('%04d-01-01', $now->year),
            'is_current' => true,
        ]);

        $sponsorship = Sponsorship::create([
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'general',
            'start_date' => sprintf('%04d-01-01', $now->year),
            'start_billing_year' => $now->year,
            'start_billing_month' => 1,
            'status' => 'active',
            'created_by' => $actor->id,
        ]);

        // Deposit 800.00 (540.00 will be allocated across 3 months; 260.00 remains unallocated!)
        $this->actingAs($actor)->postJson('/receipts', [
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $method->id,
            'payment_date' => $today,
            'total_amount' => '800.00',
        ])->assertCreated();

        $allocationId = $this->actingAs($actor)->postJson('/allocations', [
            'sponsor_id' => $sponsor->id,
            'items' => [
                ['sponsorship_id' => $sponsorship->id, 'billing_year' => $now->year, 'billing_month' => 1],
                ['sponsorship_id' => $sponsorship->id, 'billing_year' => $now->year, 'billing_month' => 2],
                ['sponsorship_id' => $sponsorship->id, 'billing_year' => $now->year, 'billing_month' => 3],
            ],
        ])->assertCreated()->json('allocation.id');

        return compact('actor', 'sponsor', 'orphan', 'guardian', 'pastGuardian', 'otherGuardian', 'method', 'inactiveMethod', 'allocationId', 'today');
    }

    public function test_ac1_ac4_ac6_fifo_disbursement_treasury_isolation_phase03_block_and_full_reversal(): void
    {
        $w = $this->makeAllocatedWorld();

        // Check initial entitlements: 3 * 145.00 = 435.00 (unallocated 260.00 NOT included)
        $this->actingAs($w['actor'])->getJson("/orphans/{$w['orphan']->id}/entitlements")
            ->assertOk()
            ->assertJsonPath('entitlements.allocated_total', '435.00')
            ->assertJsonPath('entitlements.disbursed_total', '0.00')
            ->assertJsonPath('entitlements.available_restricted_balance', '435.00');

        // Over-disbursement (AC2) rejected 422 without touching treasury
        $treasuryCountBefore = TreasuryTransaction::query()->count();
        $this->actingAs($w['actor'])->postJson('/disbursements', [
            'orphan_id' => $w['orphan']->id,
            'guardian_id' => $w['guardian']->id,
            'payment_method_id' => $w['method']->id,
            'disbursement_date' => $w['today'],
            'total_amount' => '500.00',
        ])->assertStatus(422);
        $this->assertSame($treasuryCountBefore, TreasuryTransaction::query()->count());

        // Disburse 290.00 via FIFO (consumes month 1 = 145.00 and month 2 = 145.00)
        $disbRes = $this->actingAs($w['actor'])->postJson('/disbursements', [
            'orphan_id' => $w['orphan']->id,
            'guardian_id' => $w['guardian']->id,
            'payment_method_id' => $w['method']->id,
            'disbursement_date' => $w['today'],
            'total_amount' => '290.00',
            'notes' => 'صرف شهرين',
        ])->assertCreated();

        $disbId = $disbRes->json('disbursement.id');
        $items = $disbRes->json('disbursement.items');
        $this->assertCount(2, $items);
        $this->assertSame(1, $items[0]['billing_month']);
        $this->assertSame('145.00', $items[0]['amount']);
        $this->assertSame(2, $items[1]['billing_month']);
        $this->assertSame('145.00', $items[1]['amount']);

        // Restricted remaining = 145.00
        $this->actingAs($w['actor'])->getJson("/orphans/{$w['orphan']->id}/entitlements")
            ->assertOk()
            ->assertJsonPath('entitlements.disbursed_total', '290.00')
            ->assertJsonPath('entitlements.available_restricted_balance', '145.00');

        // AC4: Treasury out strictly in orphan_restricted
        $this->assertDatabaseHas('treasury_transactions', [
            'direction' => 'out',
            'fund_bucket' => 'orphan_restricted',
            'transaction_type' => 'disbursement',
            'is_internal_transfer' => 0,
            'reference_type' => 'disbursement',
            'reference_id' => $disbId,
            'amount' => '290.00',
        ]);

        // Phase 03 allocation reversal blocked while disbursement_items active (409)
        $this->actingAs($w['actor'])->postJson("/allocations/{$w['allocationId']}/reverse", [
            'reversal_reason' => 'محاولة عكس تخصيص مصروف',
        ])->assertStatus(409);

        // AC6: Reverse disbursement (even after payment method is deactivated!)
        $w['method']->update(['is_active' => false]);
        $revId = $this->actingAs($w['actor'])->postJson("/disbursements/{$disbId}/reverse", [
            'reversal_reason' => 'إلغاء صرف بالخطأ',
        ])->assertCreated()->json('reversal.id');

        $this->assertDatabaseHas('disbursements', ['id' => $disbId, 'status' => 'reversed']);
        $this->assertDatabaseHas('disbursements', ['id' => $revId, 'reversed_disbursement_id' => $disbId, 'status' => 'posted']);
        $this->assertDatabaseHas('treasury_transactions', [
            'direction' => 'in',
            'fund_bucket' => 'orphan_restricted',
            'transaction_type' => 'disbursement_reversal',
            'reference_type' => 'disbursement',
            'reference_id' => $revId,
            'amount' => '290.00',
        ]);

        // Balance restored to 435.00 & Phase 03 allocation can now be reversed cleanly
        $this->actingAs($w['actor'])->getJson("/orphans/{$w['orphan']->id}/entitlements")
            ->assertOk()
            ->assertJsonPath('entitlements.disbursed_total', '0.00')
            ->assertJsonPath('entitlements.available_restricted_balance', '435.00');

        $this->actingAs($w['actor'])->postJson("/allocations/{$w['allocationId']}/reverse", [
            'reversal_reason' => 'فك التخصيص بعد عكس الصرف',
        ])->assertCreated();

        // Duplicate reversal & reversal-of-reversal rejected 409
        $this->actingAs($w['actor'])->postJson("/disbursements/{$disbId}/reverse", [
            'reversal_reason' => 'عكس مكرر',
        ])->assertStatus(409);
        $this->actingAs($w['actor'])->postJson("/disbursements/{$revId}/reverse", [
            'reversal_reason' => 'عكس سجل عكس',
        ])->assertStatus(409);

        // Audit trail entries recorded
        $this->assertTrue(AuditLog::query()->where('action', 'disbursement.posted')->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'disbursement.reversed')->exists());
    }

    public function test_ac3_guardian_exception_payment_method_and_amount_validations(): void
    {
        $w = $this->makeAllocatedWorld();
        $service = app(DisbursementService::class);

        // Wrong orphan's guardian -> 422
        $this->actingAs($w['actor'])->postJson('/disbursements', [
            'orphan_id' => $w['orphan']->id,
            'guardian_id' => $w['otherGuardian']->id,
            'payment_method_id' => $w['method']->id,
            'disbursement_date' => $w['today'],
            'total_amount' => '50.00',
        ])->assertStatus(422);

        // Non-current guardian without approve_exception -> 403
        $noExceptionUser = $this->makeUser(['disbursements.create'], 'p04_no_exc');
        $this->actingAs($noExceptionUser)->postJson('/disbursements', [
            'orphan_id' => $w['orphan']->id,
            'guardian_id' => $w['pastGuardian']->id,
            'payment_method_id' => $w['method']->id,
            'disbursement_date' => $w['today'],
            'total_amount' => '50.00',
            'exception_note' => 'سبب مقبول',
        ])->assertForbidden();

        // Non-current guardian with permission but missing exception_note -> 422
        $this->actingAs($w['actor'])->postJson('/disbursements', [
            'orphan_id' => $w['orphan']->id,
            'guardian_id' => $w['pastGuardian']->id,
            'payment_method_id' => $w['method']->id,
            'disbursement_date' => $w['today'],
            'total_amount' => '50.00',
        ])->assertStatus(422);

        // Non-current guardian with permission + exception_note -> 201
        $this->actingAs($w['actor'])->postJson('/disbursements', [
            'orphan_id' => $w['orphan']->id,
            'guardian_id' => $w['pastGuardian']->id,
            'payment_method_id' => $w['method']->id,
            'disbursement_date' => $w['today'],
            'total_amount' => '50.00',
            'exception_note' => 'تفويض خطي موثق للوصي السابق',
        ])->assertCreated();

        // Inactive payment method rejected via HTTP and direct service call
        $this->actingAs($w['actor'])->postJson('/disbursements', [
            'orphan_id' => $w['orphan']->id,
            'guardian_id' => $w['guardian']->id,
            'payment_method_id' => $w['inactiveMethod']->id,
            'disbursement_date' => $w['today'],
            'total_amount' => '10.00',
        ])->assertStatus(422);

        try {
            $service->disburse([
                'orphan_id' => $w['orphan']->id,
                'guardian_id' => $w['guardian']->id,
                'payment_method_id' => $w['inactiveMethod']->id,
                'disbursement_date' => $w['today'],
                'total_amount' => '10.00',
            ], $w['actor']);
            $this->fail('Expected ValidationException for inactive payment method.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payment_method_id', $e->errors());
        }

        // Strict positive amount & DECIMAL(12,2) max
        foreach (['0.00', '-10.00', '10000000000.00'] as $badAmount) {
            $this->actingAs($w['actor'])->postJson('/disbursements', [
                'orphan_id' => $w['orphan']->id,
                'guardian_id' => $w['guardian']->id,
                'payment_method_id' => $w['method']->id,
                'disbursement_date' => $w['today'],
                'total_amount' => $badAmount,
            ])->assertStatus(422);
        }

        // No DELETE routes for Phase 04 disbursements
        $deleteRoutes = collect(Route::getRoutes())
            ->filter(fn ($r) => in_array('DELETE', $r->methods(), true) && str_starts_with($r->uri(), 'disbursements'))
            ->values()
            ->all();
        $this->assertSame([], $deleteRoutes);
    }

    public function test_permissions_matrix_and_post_termination_entitlement_preservation(): void
    {
        $w = $this->makeAllocatedWorld();
        $noPerm = $this->makeUser(['orphans.view'], 'p04_none');

        $this->actingAs($noPerm)->getJson("/orphans/{$w['orphan']->id}/entitlements")->assertForbidden();
        $this->actingAs($noPerm)->getJson('/disbursements')->assertForbidden();
        $this->actingAs($noPerm)->postJson('/disbursements', [])->assertForbidden();

        // Terminate orphan benefit after allocation — previously allocated entitlement stays disbursable!
        $w['orphan']->update([
            'benefit_status' => 'terminated',
            'benefit_end_date' => $w['today'],
            'benefit_end_reason' => 'بلوغ السن',
        ]);

        $this->actingAs($w['actor'])->postJson('/disbursements', [
            'orphan_id' => $w['orphan']->id,
            'guardian_id' => $w['guardian']->id,
            'payment_method_id' => $w['method']->id,
            'disbursement_date' => $w['today'],
            'total_amount' => '145.00',
        ])->assertCreated();

        $this->actingAs($w['actor'])->getJson("/orphans/{$w['orphan']->id}/entitlements")
            ->assertOk()
            ->assertJsonPath('entitlements.available_restricted_balance', '290.00');
    }
}
