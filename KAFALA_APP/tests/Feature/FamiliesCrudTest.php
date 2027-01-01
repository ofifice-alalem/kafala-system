<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Family;
use App\Models\Orphan;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class FamiliesCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function userWithRole(string $code): User
    {
        $role = Role::where('code', $code)->firstOrFail();

        return User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
    }

    public function test_registrar_can_create_family_with_four_independent_orphans_atomically(): void
    {
        $registrar = $this->userWithRole('orphan_registrar');
        $this->actingAs($registrar);

        $response = $this->post('/families', [
            'family_name' => 'أسرة النور',
            'family_book_number' => 'FB-7788',
            'deceased_father_name' => 'أحمد علي',
            'orphan_type' => 'both_parents_deceased',
            'members_count' => 5,
            'primary_phone' => '0912345678',
            'area' => 'طرابلس',
            'notes' => 'ملاحظة اجتماعية سرية',
            'children' => [
                ['full_name' => 'طفل 1', 'gender' => 'male', 'birth_date' => '2016-01-01', 'birth_order' => 1, 'benefit_start_date' => '2026-01-01'],
                ['full_name' => 'طفل 2', 'gender' => 'female', 'birth_date' => '2018-02-02', 'is_foreign' => true, 'birth_order' => 2, 'benefit_start_date' => '2026-01-01'],
                ['full_name' => 'طفل 3', 'gender' => 'male', 'birth_date' => '2020-03-03', 'birth_order' => 3, 'benefit_start_date' => '2026-01-01'],
                ['full_name' => 'طفل 4', 'gender' => 'female', 'birth_date' => '2022-04-04', 'birth_order' => 4, 'benefit_start_date' => '2026-01-01'],
            ],
        ]);

        $family = Family::where('family_name', 'أسرة النور')->firstOrFail();
        $response->assertRedirect(route('families.show', $family));

        $this->assertSame('both_parents_deceased', $family->orphan_type);
        $this->assertCount(4, $family->orphans);
        $codes = $family->orphans->pluck('orphan_code')->all();
        $this->assertCount(4, array_unique($codes));
        $this->assertSame('ملاحظة اجتماعية سرية', $family->notes);
        $this->assertDatabaseHas('audit_logs', ['action' => 'family.created', 'entity_id' => $family->id]);
        $familyCreatedAudit = AuditLog::where('action', 'family.created')->where('entity_id', $family->id)->firstOrFail();
        $this->assertSame('both_parents_deceased', $familyCreatedAudit->new_values['orphan_type']);
        $this->assertSame(4, AuditLog::where('action', 'orphan.created')->count());
    }

    public function test_family_orphan_type_is_required_and_child_level_orphan_type_is_prohibited(): void
    {
        $registrar = $this->userWithRole('orphan_registrar');
        $this->actingAs($registrar);

        // Missing family orphan_type returns validation error
        $this->post('/families', [
            'family_name' => 'أسرة بدون نوع',
        ])->assertSessionHasErrors(['orphan_type']);

        // Passing orphan_type inside children is prohibited
        $this->post('/families', [
            'family_name' => 'أسرة مرفوضة',
            'orphan_type' => 'father_deceased',
            'children' => [
                ['full_name' => 'طفل', 'gender' => 'male', 'birth_date' => '2018-01-01', 'orphan_type' => 'both_parents_deceased', 'benefit_start_date' => '2026-01-01'],
            ],
        ])->assertSessionHasErrors(['children.0.orphan_type']);

        $this->assertDatabaseCount('families', 0);
        $this->assertDatabaseCount('orphans', 0);
    }

    public function test_multi_child_creation_rolls_back_entirely_if_a_child_fails(): void
    {
        $registrar = $this->userWithRole('orphan_registrar');
        $this->actingAs($registrar);

        $count = 0;
        Orphan::creating(function () use (&$count): void {
            $count++;
            if ($count === 2) {
                throw new RuntimeException('Simulated child failure');
            }
        });

        try {
            $this->withoutExceptionHandling()->post('/families', [
                'family_name' => 'أسرة التراجع',
                'orphan_type' => 'father_deceased',
                'children' => [
                    ['full_name' => 'طفل أول', 'gender' => 'male', 'birth_date' => '2019-01-01', 'benefit_start_date' => '2026-01-01'],
                    ['full_name' => 'طفل ثاني', 'gender' => 'female', 'birth_date' => '2021-01-01', 'benefit_start_date' => '2026-01-01'],
                ],
            ]);
            $this->fail('Expected RuntimeException');
        } catch (RuntimeException) {
            $this->assertTrue(true);
        } finally {
            Event::forget('eloquent.creating: '.Orphan::class);
        }

        $this->assertDatabaseCount('families', 0);
        $this->assertDatabaseCount('orphans', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_incomplete_family_with_nullable_fields_can_be_saved_and_updated(): void
    {
        $registrar = $this->userWithRole('orphan_registrar');
        $this->actingAs($registrar);

        $this->post('/families', [
            'family_name' => 'أسرة ناقصة البيانات',
            'orphan_type' => 'both_parents_deceased',
            'family_book_number' => null,
            'deceased_father_name' => null,
            'primary_phone' => null,
        ])->assertRedirect();

        $family = Family::where('family_name', 'أسرة ناقصة البيانات')->firstOrFail();
        $originalCode = $family->family_code;

        // Partial update omitting orphan_type preserves existing value
        $this->patch("/families/{$family->id}", [
            'family_name' => 'أسرة محدّثة',
            'deceased_father_name' => 'سالم محمد',
            'primary_phone' => '0921112233',
            'area' => 'بنغازي',
        ])->assertRedirect()->assertSessionHas('success');

        $family->refresh();
        $this->assertSame($originalCode, $family->family_code);
        $this->assertSame('both_parents_deceased', $family->orphan_type);
        $this->assertSame('سالم محمد', $family->deceased_father_name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'family.updated', 'entity_id' => $family->id]);

        // Explicit update changes family orphan_type and logs audit diff
        $this->patch("/families/{$family->id}", [
            'family_name' => 'أسرة محدّثة',
            'orphan_type' => 'father_deceased',
        ])->assertRedirect()->assertSessionHas('success');

        $family->refresh();
        $this->assertSame('father_deceased', $family->orphan_type);
        $latestAudit = AuditLog::where('action', 'family.updated')->where('entity_id', $family->id)->latest('id')->firstOrFail();
        $this->assertSame('both_parents_deceased', $latestAudit->old_values['orphan_type']);
        $this->assertSame('father_deceased', $latestAudit->new_values['orphan_type']);
    }

    public function test_family_code_cannot_be_modified_and_no_delete_route_exists(): void
    {
        $registrar = $this->userWithRole('orphan_registrar');
        $family = Family::factory()->create();
        $this->actingAs($registrar);

        $this->patch("/families/{$family->id}", [
            'family_name' => $family->family_name,
            'family_code' => 'FAM-9999',
        ])->assertSessionHasErrors('family_code');

        $this->delete("/families/{$family->id}")->assertStatus(405);
    }

    public function test_search_across_family_and_orphan_fields_returns_grouped_paginated_results(): void
    {
        $registrar = $this->userWithRole('orphan_registrar');
        $this->actingAs($registrar);

        $target = Family::factory()->create([
            'family_name' => 'أسرة الهدف',
            'family_book_number' => 'BOOK-555',
            'deceased_father_name' => 'عبدالله حسن',
            'primary_phone' => '0998887766',
            'area' => 'مصراتة',
            'status' => 'active',
            'notes' => 'لا يجب ظهورها في القائمة',
        ]);
        Orphan::factory()->create([
            'family_id' => $target->id,
            'full_name' => 'يتيم مميز جداً',
        ]);

        Family::factory()->create([
            'family_name' => 'أسرة منتهية',
            'deceased_father_name' => 'عبدالله حسن',
            'status' => 'benefit_ended',
        ]);

        // Status filter combined with OR search must NOT leak benefit_ended family
        $this->get('/families?status=active&search=عبدالله')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Families/Index', false)
                ->has('families.data', 1)
                ->where('families.data.0.id', $target->id)
                ->missing('families.data.0.notes')
            );

        $this->get('/families?search=BOOK-555')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Families/Index', false)
                ->has('families.data', 1)
                ->where('families.data.0.id', $target->id)
            );
    }

    public function test_families_notes_protection_on_read_and_write_and_rbac(): void
    {
        $admin = $this->userWithRole('system_admin');
        $registrar = $this->userWithRole('orphan_registrar');
        $auditor = $this->userWithRole('management_auditor');
        $cashier = $this->userWithRole('cashier');

        $family = Family::factory()->create(['notes' => 'ملاحظة خاصة جداً']);

        // Authorized reads see notes
        foreach ([$admin, $registrar] as $allowed) {
            $this->actingAs($allowed)
                ->get("/families/{$family->id}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Families/Show', false)
                    ->where('family.notes', 'ملاحظة خاصة جداً')
                    ->where('canViewNotes', true)
                    ->where('canUpdateNotes', true)
                );
        }

        // management_auditor: can view family WITHOUT notes key, and cannot write notes
        $this->actingAs($auditor)
            ->get("/families/{$family->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Families/Show', false)
                ->missing('family.notes')
                ->where('canViewNotes', false)
                ->where('canUpdateNotes', false)
            );

        // Role with families.update but NOT system_admin/orphan_registrar must be rejected with 403 on notes write
        $customRole = Role::factory()->create([
            'code' => 'custom_family_editor',
            'permissions' => ['families.view', 'families.create', 'families.update'],
        ]);
        $customEditor = User::factory()->create(['role_id' => $customRole->id]);

        $this->actingAs($customEditor)
            ->post('/families', [
                'family_name' => 'أسرة محاولة',
                'notes' => 'محاولة حقن ملاحظة',
            ])
            ->assertForbidden();

        $this->actingAs($customEditor)
            ->patch("/families/{$family->id}", [
                'family_name' => $family->family_name,
                'notes' => 'محاولة تعديل ملاحظة',
            ])
            ->assertForbidden();

        $this->assertSame('ملاحظة خاصة جداً', $family->fresh()->notes);

        // cashier denied all /families endpoints
        $this->actingAs($cashier)->get('/families')->assertForbidden();
        $this->actingAs($cashier)->get("/families/{$family->id}")->assertForbidden();
    }

    public function test_family_update_rejects_null_status_and_store_rejects_future_child_birth_date(): void
    {
        $registrar = $this->userWithRole('orphan_registrar');
        $family = Family::factory()->create(['status' => 'active']);

        $this->actingAs($registrar)
            ->patch("/families/{$family->id}", [
                'family_name' => $family->family_name,
                'status' => null,
            ])
            ->assertSessionHasErrors('status');

        $this->assertSame('active', $family->fresh()->status);

        $this->actingAs($registrar)
            ->post('/families', [
                'family_name' => 'أسرة اختبار تاريخ',
                'orphan_type' => 'father_deceased',
                'children' => [
                    [
                        'full_name' => 'طفل مستقبلي',
                        'gender' => 'male',
                        'birth_date' => now()->addYear()->format('Y-m-d'),
                        'benefit_start_date' => now()->format('Y-m-d'),
                    ],
                ],
            ])
            ->assertSessionHasErrors('children.0.birth_date');
    }
}
