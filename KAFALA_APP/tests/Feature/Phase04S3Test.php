<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Orphan;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\SponsorshipRate;
use App\Models\User;
use App\Support\BusinessTimezone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Phase04S3Test extends TestCase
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
     *   printOnly: User,
     *   noPerm: User,
     *   orphan: Orphan,
     *   guardian: Guardian,
     *   disbursementId: int,
     *   disbursementNumber: string,
     *   year: int
     * }
     */
    private function makeDisbursedWorld(): array
    {
        $now = BusinessTimezone::now();

        $actor = $this->makeUser([
            'receipts.create',
            'allocations.create',
            'disbursements.view',
            'disbursements.create',
            'disbursements.reverse',
            'disbursements.print',
        ], 'p04_s3_actor_'.uniqid());
        $printOnly = $this->makeUser(['disbursements.print'], 'p04_s3_print_'.uniqid());
        $noPerm = $this->makeUser(['disbursements.view'], 'p04_s3_noperm_'.uniqid());

        $approver = User::factory()->create(['is_active' => true]);
        $bracket = AgeBracket::create([
            'name' => 'P04 S3 0-18',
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

        $family = Family::factory()->create();
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $orphan = Orphan::factory()->create([
            'family_id' => $family->id,
            'birth_date' => sprintf('%04d-01-01', $now->year - 8),
            'benefit_status' => 'active',
            'benefit_start_date' => sprintf('%04d-01-01', $now->year),
            'sponsorship_status' => 'sponsored',
        ]);
        $guardian = Guardian::create([
            'orphan_id' => $orphan->id,
            'full_name' => 'والدة اليتيم',
            'relationship' => 'mother',
            'phone' => '0910000099',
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

        $this->actingAs($actor)->postJson('/receipts', [
            'sponsor_id' => $sponsor->id,
            'payment_method_id' => $method->id,
            'payment_date' => $now->toDateString(),
            'total_amount' => '600.00',
        ])->assertCreated();

        $this->actingAs($actor)->postJson('/allocations', [
            'sponsor_id' => $sponsor->id,
            'items' => [
                ['sponsorship_id' => $sponsorship->id, 'billing_year' => $now->year, 'billing_month' => 1],
                ['sponsorship_id' => $sponsorship->id, 'billing_year' => $now->year, 'billing_month' => 2],
            ],
        ])->assertCreated();

        $res = $this->actingAs($actor)->postJson('/disbursements', [
            'orphan_id' => $orphan->id,
            'guardian_id' => $guardian->id,
            'payment_method_id' => $method->id,
            'disbursement_date' => $now->toDateString(),
            'total_amount' => '290.00',
            'notes' => 'صرف شهرين',
        ])->assertCreated();

        return [
            'actor' => $actor,
            'printOnly' => $printOnly,
            'noPerm' => $noPerm,
            'orphan' => $orphan,
            'guardian' => $guardian,
            'disbursementId' => (int) $res->json('disbursement.id'),
            'disbursementNumber' => (string) $res->json('disbursement.disbursement_number'),
            'year' => (int) $now->year,
        ];
    }

    public function test_print_receipt_requires_auth_and_permission_and_renders_numeric_payload_without_attachments(): void
    {
        $w = $this->makeDisbursedWorld();

        // Unauthenticated
        auth()->logout();
        $this->get("/disbursements/{$w['disbursementId']}/print")->assertRedirect('/login');

        // Missing disbursements.print permission
        $this->actingAs($w['noPerm'])
            ->get("/disbursements/{$w['disbursementId']}/print")
            ->assertForbidden();

        // Authorized with disbursements.print only
        $this->actingAs($w['printOnly'])
            ->get("/disbursements/{$w['disbursementId']}/print")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Disbursements/Print')
                ->where('disbursement.id', $w['disbursementId'])
                ->where('disbursement.disbursement_number', $w['disbursementNumber'])
                ->where('disbursement.status', 'posted')
                ->where('disbursement.reversed_disbursement_id', null)
                ->where('disbursement.reversal_disbursement_number', null)
                ->where('disbursement.total_amount', '290.00')
                ->where('disbursement.orphan.orphan_code', $w['orphan']->orphan_code)
                ->where('disbursement.guardian.full_name', $w['guardian']->full_name)
                ->has('disbursement.items', 2)
                ->where('disbursement.items.0.billing_year', $w['year'])
                ->where('disbursement.items.0.billing_month', 1)
                ->where('disbursement.items.0.amount', '145.00')
                ->where('disbursement.items.1.billing_month', 2)
                ->where('disbursement.items.1.amount', '145.00')
                ->missing('disbursement.attachments')
                ->missing('disbursement.orphan.stamp_path')
                ->missing('disbursement.orphan.thumbprint_path')
                ->missing('disbursement.orphan.signature_path')
            );
    }

    public function test_print_receipt_distinguishes_reversed_original_from_posted_reversal_record(): void
    {
        $w = $this->makeDisbursedWorld();

        $rev = $this->actingAs($w['actor'])->postJson("/disbursements/{$w['disbursementId']}/reverse", [
            'reversal_reason' => 'تصحيح قيد صرف',
        ])->assertCreated();

        $reversalId = (int) $rev->json('reversal.id');
        $reversalNumber = (string) $rev->json('reversal.disbursement_number');

        // Reversed original record
        $this->actingAs($w['printOnly'])
            ->get("/disbursements/{$w['disbursementId']}/print")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Disbursements/Print')
                ->where('disbursement.status', 'reversed')
                ->where('disbursement.reversed_disbursement_id', null)
                ->where('disbursement.reversal_disbursement_id', $reversalId)
                ->where('disbursement.reversal_disbursement_number', $reversalNumber)
                ->where('disbursement.reversal_reason', 'تصحيح قيد صرف')
            );

        // Posted reversal record
        $this->actingAs($w['printOnly'])
            ->get("/disbursements/{$reversalId}/print")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Disbursements/Print')
                ->where('disbursement.status', 'posted')
                ->where('disbursement.reversed_disbursement_id', $w['disbursementId'])
                ->where('disbursement.reversed_disbursement_number', $w['disbursementNumber'])
                ->where('disbursement.reversal_disbursement_number', null)
                ->where('disbursement.reversal_reason', 'تصحيح قيد صرف')
            );
    }

    public function test_s3_print_route_precedence_and_no_attachment_or_delete_routes(): void
    {
        $routes = collect(Route::getRoutes());

        $printIndex = $routes->search(fn ($r) => $r->uri() === 'disbursements/{disbursement}/print' && in_array('GET', $r->methods(), true));
        $showIndex = $routes->search(fn ($r) => $r->uri() === 'disbursements/{disbursement}' && in_array('GET', $r->methods(), true));

        $this->assertNotFalse($printIndex);
        $this->assertNotFalse($showIndex);
        $this->assertTrue($printIndex < $showIndex, 'Print route must be registered before show route.');

        $printDelete = $routes->filter(fn ($r) => $r->uri() === 'disbursements/{disbursement}/print' && in_array('DELETE', $r->methods(), true))->all();
        $this->assertSame([], $printDelete);

        $attachmentRoutes = $routes->filter(fn ($r) => str_contains($r->uri(), 'attachments'))->values()->all();
        $this->assertSame([], $attachmentRoutes);
    }
}
