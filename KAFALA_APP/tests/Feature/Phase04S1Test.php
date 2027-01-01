<?php

namespace Tests\Feature;

use App\Http\Requests\Admin\StoreRoleRequest;
use App\Models\AgeBracket;
use App\Models\Attachment;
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
use App\Models\User;
use App\Services\DisbursementService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Phase04S1Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    /**
     * @return array{orphan: Orphan, guardian: Guardian, sponsor: Sponsor, sponsorship: Sponsorship, rate: SponsorshipRate, method: PaymentMethod, user: User, allocation: SponsorshipAllocation}
     */
    private function makeFixture(): array
    {
        $user = User::factory()->create(['is_active' => true]);
        $family = Family::factory()->create();
        $orphan = Orphan::factory()->create(['family_id' => $family->id, 'benefit_status' => 'active']);
        $guardian = Guardian::create([
            'orphan_id' => $orphan->id,
            'full_name' => 'وصي الاختبار',
            'relationship' => 'mother',
            'phone' => '0910000002',
            'effective_from' => '2027-01-01',
            'is_current' => true,
        ]);
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $bracket = AgeBracket::create([
            'name' => 'P04 0-18',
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
            'effective_from' => '2026-01-01',
            'effective_to' => null,
            'status' => 'approved',
            'approved_by' => $user->id,
            'approved_at' => now(),
            'created_by' => $user->id,
        ]);
        $method = PaymentMethod::query()->where('is_active', true)->first()
            ?? PaymentMethod::create(['name' => 'نقداً', 'is_active' => true]);
        $sponsorship = Sponsorship::create([
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'general',
            'start_date' => '2027-01-01',
            'start_billing_year' => 2027,
            'start_billing_month' => 1,
            'status' => 'active',
            'created_by' => $user->id,
        ]);
        $allocation = SponsorshipAllocation::create([
            'allocation_number' => 'ALC-2027-900001',
            'sponsor_id' => $sponsor->id,
            'total_amount' => '435.00',
            'orphan_share_total' => '435.00',
            'association_share_total' => '0.00',
            'status' => 'posted',
            'created_by' => $user->id,
            'posted_at' => now(),
        ]);

        return compact('orphan', 'guardian', 'sponsor', 'sponsorship', 'rate', 'method', 'user', 'allocation');
    }

    public function test_unique_reversed_disbursement_id_allows_multiple_nulls_and_blocks_duplicate_reversal(): void
    {
        $f = $this->makeFixture();

        $original1 = Disbursement::create([
            'disbursement_number' => 'DISB-2027-000001',
            'orphan_id' => $f['orphan']->id,
            'guardian_id' => $f['guardian']->id,
            'payment_method_id' => $f['method']->id,
            'disbursement_date' => '2027-01-10',
            'total_amount' => '100.00',
            'status' => 'reversed',
            'created_by' => $f['user']->id,
        ]);
        $original2 = Disbursement::create([
            'disbursement_number' => 'DISB-2027-000002',
            'orphan_id' => $f['orphan']->id,
            'guardian_id' => $f['guardian']->id,
            'payment_method_id' => $f['method']->id,
            'disbursement_date' => '2027-01-11',
            'total_amount' => '100.00',
            'status' => 'posted',
            'created_by' => $f['user']->id,
        ]);

        $this->assertNull($original1->reversed_disbursement_id);
        $this->assertNull($original2->reversed_disbursement_id);

        Disbursement::create([
            'disbursement_number' => 'DISB-2027-000003',
            'orphan_id' => $f['orphan']->id,
            'guardian_id' => $f['guardian']->id,
            'payment_method_id' => $f['method']->id,
            'disbursement_date' => '2027-01-12',
            'total_amount' => '100.00',
            'status' => 'posted',
            'reversed_disbursement_id' => $original1->id,
            'reversal_reason' => 'أول عكس',
            'created_by' => $f['user']->id,
        ]);

        $this->expectException(QueryException::class);

        Disbursement::create([
            'disbursement_number' => 'DISB-2027-000004',
            'orphan_id' => $f['orphan']->id,
            'guardian_id' => $f['guardian']->id,
            'payment_method_id' => $f['method']->id,
            'disbursement_date' => '2027-01-13',
            'total_amount' => '100.00',
            'status' => 'posted',
            'reversed_disbursement_id' => $original1->id,
            'reversal_reason' => 'عكس مكرر مرفوض',
            'created_by' => $f['user']->id,
        ]);
    }

    public function test_entitlements_contract_handles_base_top_up_reversals_and_unclamped_negative_balance(): void
    {
        $f = $this->makeFixture();
        $service = app(DisbursementService::class);

        // Empty entitlements
        $this->assertSame([
            'allocated_total' => '0.00',
            'disbursed_total' => '0.00',
            'available_restricted_balance' => '0.00',
        ], $service->entitlements($f['orphan']));

        // 3 months totaling 435.00 orphan share (including a base + top_up split on month 3)
        $m1 = ReceiptItem::create([
            'allocation_id' => $f['allocation']->id,
            'sponsor_id' => $f['sponsor']->id,
            'receipt_id' => null,
            'sponsorship_id' => $f['sponsorship']->id,
            'orphan_id' => $f['orphan']->id,
            'sponsorship_rate_id' => $f['rate']->id,
            'billing_year' => 2027,
            'billing_month' => 1,
            'total_amount' => '145.00',
            'orphan_share' => '145.00',
            'association_share' => '0.00',
            'is_active' => true,
            'line_kind' => 'base',
        ]);
        $m2 = ReceiptItem::create([
            'allocation_id' => $f['allocation']->id,
            'sponsor_id' => $f['sponsor']->id,
            'receipt_id' => null,
            'sponsorship_id' => $f['sponsorship']->id,
            'orphan_id' => $f['orphan']->id,
            'sponsorship_rate_id' => $f['rate']->id,
            'billing_year' => 2027,
            'billing_month' => 2,
            'total_amount' => '145.00',
            'orphan_share' => '145.00',
            'association_share' => '0.00',
            'is_active' => true,
            'line_kind' => 'base',
        ]);
        $m3Base = ReceiptItem::create([
            'allocation_id' => $f['allocation']->id,
            'sponsor_id' => $f['sponsor']->id,
            'receipt_id' => null,
            'sponsorship_id' => $f['sponsorship']->id,
            'orphan_id' => $f['orphan']->id,
            'sponsorship_rate_id' => $f['rate']->id,
            'billing_year' => 2027,
            'billing_month' => 3,
            'total_amount' => '100.00',
            'orphan_share' => '100.00',
            'association_share' => '0.00',
            'is_active' => true,
            'line_kind' => 'base',
        ]);
        ReceiptItem::create([
            'allocation_id' => $f['allocation']->id,
            'sponsor_id' => $f['sponsor']->id,
            'receipt_id' => null,
            'sponsorship_id' => $f['sponsorship']->id,
            'orphan_id' => $f['orphan']->id,
            'sponsorship_rate_id' => $f['rate']->id,
            'billing_year' => 2027,
            'billing_month' => 3,
            'total_amount' => '45.00',
            'orphan_share' => '45.00',
            'association_share' => '0.00',
            'is_active' => true,
            'line_kind' => 'top_up',
            'base_item_id' => $m3Base->id,
        ]);
        // Inactive reversed allocation line must be ignored
        ReceiptItem::create([
            'allocation_id' => $f['allocation']->id,
            'sponsor_id' => $f['sponsor']->id,
            'receipt_id' => null,
            'sponsorship_id' => $f['sponsorship']->id,
            'orphan_id' => $f['orphan']->id,
            'sponsorship_rate_id' => $f['rate']->id,
            'billing_year' => 2027,
            'billing_month' => 4,
            'total_amount' => '145.00',
            'orphan_share' => '145.00',
            'association_share' => '0.00',
            'is_active' => false,
            'line_kind' => 'base',
        ]);

        $this->assertSame([
            'allocated_total' => '435.00',
            'disbursed_total' => '0.00',
            'available_restricted_balance' => '435.00',
        ], $service->entitlements($f['orphan']));

        // Active posted disbursement of 290.00
        $d1 = Disbursement::create([
            'disbursement_number' => 'DISB-2027-100001',
            'orphan_id' => $f['orphan']->id,
            'guardian_id' => $f['guardian']->id,
            'payment_method_id' => $f['method']->id,
            'disbursement_date' => '2027-01-15',
            'total_amount' => '290.00',
            'status' => 'posted',
            'created_by' => $f['user']->id,
        ]);
        DisbursementItem::create([
            'disbursement_id' => $d1->id,
            'receipt_item_id' => $m1->id,
            'billing_year' => 2027,
            'billing_month' => 1,
            'amount' => '145.00',
            'is_active' => true,
        ]);
        DisbursementItem::create([
            'disbursement_id' => $d1->id,
            'receipt_item_id' => $m2->id,
            'billing_year' => 2027,
            'billing_month' => 2,
            'amount' => '145.00',
            'is_active' => true,
        ]);

        $this->assertSame([
            'allocated_total' => '435.00',
            'disbursed_total' => '290.00',
            'available_restricted_balance' => '145.00',
        ], $service->entitlements($f['orphan']));

        // m-3: Over-disbursed anomaly must return actual negative balance (never clamped to '0.00')
        $dOver = Disbursement::create([
            'disbursement_number' => 'DISB-2027-100002',
            'orphan_id' => $f['orphan']->id,
            'guardian_id' => $f['guardian']->id,
            'payment_method_id' => $f['method']->id,
            'disbursement_date' => '2027-01-16',
            'total_amount' => '200.00',
            'status' => 'posted',
            'created_by' => $f['user']->id,
        ]);
        DisbursementItem::create([
            'disbursement_id' => $dOver->id,
            'receipt_item_id' => $m3Base->id,
            'billing_year' => 2027,
            'billing_month' => 3,
            'amount' => '200.00',
            'is_active' => true,
        ]);

        $this->assertSame('-55.00', $service->entitlements($f['orphan'])['available_restricted_balance']);

        // Reversed disbursement & its compensating reversal row must both be excluded
        $dOver->update(['status' => 'reversed', 'reversal_reason' => 'تصحيح']);
        Disbursement::create([
            'disbursement_number' => 'DISB-2027-100003',
            'orphan_id' => $f['orphan']->id,
            'guardian_id' => $f['guardian']->id,
            'payment_method_id' => $f['method']->id,
            'disbursement_date' => '2027-01-17',
            'total_amount' => '200.00',
            'status' => 'posted',
            'reversed_disbursement_id' => $dOver->id,
            'reversal_reason' => 'تصحيح',
            'created_by' => $f['user']->id,
        ]);

        $this->assertSame('145.00', $service->entitlements($f['orphan'])['available_restricted_balance']);
    }

    public function test_orphan_show_gates_entitlements_and_remaining_balance_by_disbursements_view(): void
    {
        $f = $this->makeFixture();
        ReceiptItem::create([
            'allocation_id' => $f['allocation']->id,
            'sponsor_id' => $f['sponsor']->id,
            'receipt_id' => null,
            'sponsorship_id' => $f['sponsorship']->id,
            'orphan_id' => $f['orphan']->id,
            'sponsorship_rate_id' => $f['rate']->id,
            'billing_year' => 2027,
            'billing_month' => 1,
            'total_amount' => '145.00',
            'orphan_share' => '145.00',
            'association_share' => '0.00',
            'is_active' => true,
            'line_kind' => 'base',
        ]);

        $withoutPerm = User::factory()->create([
            'role_id' => Role::create([
                'code' => 'p04_no_disb',
                'name' => 'No Disb',
                'permissions' => ['orphans.view'],
                'is_system' => false,
            ])->id,
            'is_active' => true,
        ]);

        $withPerm = User::factory()->create([
            'role_id' => Role::create([
                'code' => 'p04_with_disb',
                'name' => 'With Disb',
                'permissions' => ['orphans.view', 'disbursements.view'],
                'is_system' => false,
            ])->id,
            'is_active' => true,
        ]);

        $this->actingAs($withoutPerm)
            ->get("/orphans/{$f['orphan']->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewDisbursements', false)
                ->where('entitlements', null)
                ->where('orphan.remaining_balance', '0.00'));

        $this->actingAs($withPerm)
            ->get("/orphans/{$f['orphan']->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewDisbursements', true)
                ->where('entitlements.allocated_total', '145.00')
                ->where('entitlements.disbursed_total', '0.00')
                ->where('entitlements.available_restricted_balance', '145.00')
                ->where('orphan.remaining_balance', '145.00'));
    }

    public function test_seven_permissions_allowlisted_and_policies_enforce_them_without_delete(): void
    {
        $expected = [
            'disbursements.view',
            'disbursements.create',
            'disbursements.reverse',
            'disbursements.print',
            'disbursements.approve_exception',
            'attachments.view',
            'attachments.create',
        ];

        foreach ($expected as $perm) {
            $this->assertContains($perm, StoreRoleRequest::ALLOWED_PERMISSIONS);
        }

        $f = $this->makeFixture();
        $disb = Disbursement::create([
            'disbursement_number' => 'DISB-2027-200001',
            'orphan_id' => $f['orphan']->id,
            'guardian_id' => $f['guardian']->id,
            'payment_method_id' => $f['method']->id,
            'disbursement_date' => '2027-01-15',
            'total_amount' => '50.00',
            'status' => 'posted',
            'created_by' => $f['user']->id,
        ]);
        $att = Attachment::create([
            'attachable_type' => Disbursement::class,
            'attachable_id' => $disb->id,
            'original_name' => 'scan.pdf',
            'storage_path' => 'private/attachments/test.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 512,
            'uploaded_by' => $f['user']->id,
        ]);

        $allUser = User::factory()->create([
            'role_id' => Role::create([
                'code' => 'p04_all_s1',
                'name' => 'P04 All',
                'permissions' => $expected,
                'is_system' => false,
            ])->id,
            'is_active' => true,
        ]);

        $this->assertTrue(Gate::forUser($allUser)->allows('viewAny', Disbursement::class));
        $this->assertTrue(Gate::forUser($allUser)->allows('create', Disbursement::class));
        $this->assertTrue(Gate::forUser($allUser)->allows('reverse', $disb));
        $this->assertTrue(Gate::forUser($allUser)->allows('print', $disb));
        $this->assertTrue(Gate::forUser($allUser)->allows('approveException', Disbursement::class));
        $this->assertFalse(Gate::forUser($allUser)->allows('delete', $disb));

        $this->assertTrue(Gate::forUser($allUser)->allows('viewAny', Attachment::class));
        $this->assertTrue(Gate::forUser($allUser)->allows('download', $att));
        $this->assertTrue(Gate::forUser($allUser)->allows('create', Attachment::class));
        $this->assertFalse(Gate::forUser($allUser)->allows('delete', $att));
    }
}
