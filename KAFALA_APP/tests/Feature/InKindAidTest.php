<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Family;
use App\Models\InKindAidDisbursement;
use App\Models\InKindAidType;
use App\Models\Orphan;
use App\Models\Role;
use App\Models\TreasuryTransaction;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InKindAidTest extends TestCase
{
    use RefreshDatabase;

    private User $aidOfficer;

    private User $readOnlyUser;

    private Family $activeFamily;

    private Family $endedFamily;

    private Orphan $activeOrphan;

    private Orphan $terminatedOrphan;

    private Orphan $otherFamilyOrphan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $aidRole = Role::where('code', 'aid_officer')->firstOrFail();
        $this->aidOfficer = User::factory()->create(['role_id' => $aidRole->id, 'is_active' => true]);

        $readOnlyRole = Role::create([
            'code' => 'aid_viewer',
            'name' => 'مشاهد مساعدات',
            'description' => 'عرض فقط',
            'permissions' => ['view', 'aid.view'],
            'is_system' => false,
        ]);
        $this->readOnlyUser = User::factory()->create(['role_id' => $readOnlyRole->id, 'is_active' => true]);

        $this->activeFamily = Family::create([
            'family_code' => 'FAM-AID-1',
            'family_name' => 'أسرة نشطة',
            'status' => 'active',
        ]);
        $this->endedFamily = Family::create([
            'family_code' => 'FAM-AID-2',
            'family_name' => 'أسرة منتهية',
            'status' => 'benefit_ended',
        ]);

        $otherActiveFamily = Family::create([
            'family_code' => 'FAM-AID-3',
            'family_name' => 'أسرة أخرى',
            'status' => 'active',
        ]);

        $this->activeOrphan = Orphan::create([
            'orphan_code' => 'ORP-AID-1',
            'family_id' => $this->activeFamily->id,
            'full_name' => 'يتيم نشط',
            'gender' => 'male',
            'birth_date' => '2018-05-01',
            'benefit_status' => 'active',
            'benefit_start_date' => '2025-01-01',
        ]);

        $this->terminatedOrphan = Orphan::create([
            'orphan_code' => 'ORP-AID-2',
            'family_id' => $this->activeFamily->id,
            'full_name' => 'يتيم منتهي',
            'gender' => 'male',
            'birth_date' => '2012-05-01',
            'benefit_status' => 'terminated',
            'benefit_start_date' => '2024-01-01',
        ]);

        $this->otherFamilyOrphan = Orphan::create([
            'orphan_code' => 'ORP-AID-3',
            'family_id' => $otherActiveFamily->id,
            'full_name' => 'يتيم أسرة أخرى',
            'gender' => 'female',
            'birth_date' => '2019-05-01',
            'benefit_status' => 'active',
            'benefit_start_date' => '2025-01-01',
        ]);
    }

    public function test_aid_type_crud_uniqueness_and_deactivation(): void
    {
        $this->actingAs($this->aidOfficer)
            ->post('/in-kind-aid-types', [
                'name' => 'سلة غذائية',
                'unit' => 'سلة',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $type = InKindAidType::where('name', 'سلة غذائية')->firstOrFail();
        $this->assertTrue($type->is_active);
        $this->assertTrue(AuditLog::where('action', 'in_kind_aid_type.created')->where('entity_id', $type->id)->exists());

        // Duplicate name rejected.
        $this->actingAs($this->aidOfficer)
            ->post('/in-kind-aid-types', [
                'name' => 'سلة غذائية',
                'unit' => 'صندوق',
            ])
            ->assertSessionHasErrors('name');

        // Update & deactivate.
        $this->actingAs($this->aidOfficer)
            ->patch("/in-kind-aid-types/{$type->id}", [
                'unit' => 'صندوق',
                'is_active' => false,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $type->refresh();
        $this->assertSame('صندوق', $type->unit);
        $this->assertFalse($type->is_active);
        $this->assertTrue(AuditLog::where('action', 'in_kind_aid_type.updated')->where('entity_id', $type->id)->exists());
    }

    public function test_records_and_edits_aid_disbursement_with_audit_log_and_zero_treasury_impact(): void
    {
        $type = InKindAidType::create(['name' => 'بطانيات', 'unit' => 'قطعة', 'is_active' => true]);

        $this->actingAs($this->aidOfficer)
            ->post('/in-kind-aid', [
                'aid_type_id' => $type->id,
                'family_id' => $this->activeFamily->id,
                'orphan_id' => $this->activeOrphan->id,
                'quantity' => '5',
                'disbursement_date' => '2027-01-10',
                'notes' => 'توزيع شتوي',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $record = InKindAidDisbursement::firstOrFail();
        $this->assertSame('5.00', (string) $record->quantity);
        $this->assertSame(0, TreasuryTransaction::count());
        $this->assertTrue(AuditLog::where('action', 'in_kind_aid.recorded')->where('entity_id', $record->id)->exists());

        // Edit quantity from 5 -> 2 and verify old/new audit log values.
        $this->actingAs($this->aidOfficer)
            ->patch("/in-kind-aid/{$record->id}", [
                'quantity' => '2',
                'notes' => 'تصحيح العدد',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $record->refresh();
        $this->assertSame('2.00', (string) $record->quantity);
        $this->assertSame('تصحيح العدد', $record->notes);

        $audit = AuditLog::where('action', 'in_kind_aid.updated')->where('entity_id', $record->id)->firstOrFail();
        $this->assertSame('5.00', $audit->old_values['quantity']);
        $this->assertSame('2.00', $audit->new_values['quantity']);
    }

    public function test_blocks_ended_family_terminated_orphan_mismatched_orphan_inactive_type_and_zero_qty(): void
    {
        $activeType = InKindAidType::create(['name' => 'كسوة', 'unit' => 'طقم', 'is_active' => true]);
        $inactiveType = InKindAidType::create(['name' => 'قديم', 'unit' => 'قطعة', 'is_active' => false]);

        // Ended family rejected.
        $this->actingAs($this->aidOfficer)
            ->post('/in-kind-aid', [
                'aid_type_id' => $activeType->id,
                'family_id' => $this->endedFamily->id,
                'quantity' => '1',
                'disbursement_date' => '2027-01-10',
            ])
            ->assertSessionHasErrors('family_id');

        // Terminated orphan rejected.
        $this->actingAs($this->aidOfficer)
            ->post('/in-kind-aid', [
                'aid_type_id' => $activeType->id,
                'family_id' => $this->activeFamily->id,
                'orphan_id' => $this->terminatedOrphan->id,
                'quantity' => '1',
                'disbursement_date' => '2027-01-10',
            ])
            ->assertSessionHasErrors('orphan_id');

        // Mismatched orphan (belongs to another family) rejected.
        $this->actingAs($this->aidOfficer)
            ->post('/in-kind-aid', [
                'aid_type_id' => $activeType->id,
                'family_id' => $this->activeFamily->id,
                'orphan_id' => $this->otherFamilyOrphan->id,
                'quantity' => '1',
                'disbursement_date' => '2027-01-10',
            ])
            ->assertSessionHasErrors('orphan_id');

        // Inactive aid type rejected.
        $this->actingAs($this->aidOfficer)
            ->post('/in-kind-aid', [
                'aid_type_id' => $inactiveType->id,
                'family_id' => $this->activeFamily->id,
                'quantity' => '1',
                'disbursement_date' => '2027-01-10',
            ])
            ->assertSessionHasErrors('aid_type_id');

        // Zero quantity rejected.
        $this->actingAs($this->aidOfficer)
            ->post('/in-kind-aid', [
                'aid_type_id' => $activeType->id,
                'family_id' => $this->activeFamily->id,
                'quantity' => '0',
                'disbursement_date' => '2027-01-10',
            ])
            ->assertSessionHasErrors('quantity');

        $this->assertSame(0, InKindAidDisbursement::count());
    }

    public function test_ended_family_hidden_from_active_dropdown_but_historical_aid_remains_visible_and_editable(): void
    {
        $type = InKindAidType::create(['name' => 'أرز', 'unit' => 'كيس', 'is_active' => true]);

        $record = InKindAidDisbursement::create([
            'aid_type_id' => $type->id,
            'family_id' => $this->activeFamily->id,
            'orphan_id' => null,
            'quantity' => '3.00',
            'disbursement_date' => '2026-11-15',
            'created_by' => $this->aidOfficer->id,
        ]);

        // Family benefit later ends.
        $this->activeFamily->update(['status' => 'benefit_ended']);

        // List still shows historical disbursement, but activeFamilies excludes ended families.
        $this->actingAs($this->aidOfficer)
            ->get('/in-kind-aid?year=2026')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('InKindAid/Index', shouldExist: false)
                ->has('disbursements.data', 1)
                ->where('activeFamilies', function ($families) {
                    return collect($families)->doesntContain('id', $this->activeFamily->id)
                        && collect($families)->doesntContain('id', $this->endedFamily->id);
                })
            );

        // Historical correction of quantity on that record is still allowed.
        $this->actingAs($this->aidOfficer)
            ->patch("/in-kind-aid/{$record->id}", ['quantity' => '2'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('2.00', (string) $record->fresh()->quantity);

        // Reassigning to a different ended family or inactive aid type is still rejected.
        $inactiveType = InKindAidType::create(['name' => 'موقوف', 'unit' => 'قطعة', 'is_active' => false]);
        $this->actingAs($this->aidOfficer)
            ->patch("/in-kind-aid/{$record->id}", ['family_id' => $this->endedFamily->id])
            ->assertSessionHasErrors('family_id');
        $this->actingAs($this->aidOfficer)
            ->patch("/in-kind-aid/{$record->id}", ['aid_type_id' => $inactiveType->id])
            ->assertSessionHasErrors('aid_type_id');
    }

    public function test_family_and_orphan_profiles_expose_aid_history_only_with_aid_view_permission(): void
    {
        $type = InKindAidType::create(['name' => 'حقيبة مدرسية', 'unit' => 'حقيبة', 'is_active' => true]);
        InKindAidDisbursement::create([
            'aid_type_id' => $type->id,
            'family_id' => $this->activeFamily->id,
            'orphan_id' => $this->activeOrphan->id,
            'quantity' => '1.00',
            'disbursement_date' => '2027-01-15',
            'created_by' => $this->aidOfficer->id,
        ]);

        // User with families.view + orphans.view + aid.view sees inKindAid.
        $auditorRole = Role::where('code', 'management_auditor')->firstOrFail();
        $auditor = User::factory()->create(['role_id' => $auditorRole->id, 'is_active' => true]);

        $this->actingAs($auditor)
            ->get("/families/{$this->activeFamily->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewInKindAid', true)
                ->has('inKindAid', 1)
                ->where('inKindAid.0.aid_type_name', 'حقيبة مدرسية')
            );

        $this->actingAs($auditor)
            ->get("/orphans/{$this->activeOrphan->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewInKindAid', true)
                ->has('inKindAid', 1)
                ->where('inKindAid.0.aid_type_name', 'حقيبة مدرسية')
            );

        // User with families.view + orphans.view WITHOUT aid.view does NOT receive aid history.
        $registrarRole = Role::where('code', 'orphan_registrar')->firstOrFail();
        $registrar = User::factory()->create(['role_id' => $registrarRole->id, 'is_active' => true]);

        $this->actingAs($registrar)
            ->get("/families/{$this->activeFamily->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewInKindAid', false)
                ->has('inKindAid', 0)
            );

        $this->actingAs($registrar)
            ->get("/orphans/{$this->activeOrphan->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewInKindAid', false)
                ->has('inKindAid', 0)
            );
    }

    public function test_rbac_no_delete_routes_and_db_quantity_constraint(): void
    {
        $type = InKindAidType::create(['name' => 'زيت', 'unit' => 'عبوة', 'is_active' => true]);

        $this->actingAs($this->readOnlyUser)
            ->post('/in-kind-aid-types', ['name' => 'سكر', 'unit' => 'كيس'])
            ->assertForbidden();

        $this->actingAs($this->readOnlyUser)
            ->post('/in-kind-aid', [
                'aid_type_id' => $type->id,
                'family_id' => $this->activeFamily->id,
                'quantity' => '1',
                'disbursement_date' => '2027-01-10',
            ])
            ->assertForbidden();

        $deleteRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('DELETE', $route->methods(), true))
            ->filter(fn ($route) => str_contains($route->uri(), 'in-kind-aid'));

        $this->assertSame(0, $deleteRoutes->count());

        $this->expectException(QueryException::class);
        DB::table('in_kind_aid_disbursements')->insert([
            'aid_type_id' => $type->id,
            'family_id' => $this->activeFamily->id,
            'quantity' => '0.00',
            'disbursement_date' => '2027-01-10',
            'created_by' => $this->aidOfficer->id,
        ]);
    }
}
