<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Sponsor;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class SponsorsCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function userWithPermissions(array $permissions, string $code = 'custom_sponsor_role'): User
    {
        $role = Role::factory()->create([
            'code' => $code,
            'permissions' => $permissions,
        ]);

        return User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
    }

    public function test_sponsor_code_auto_generation_uniqueness_and_immutability(): void
    {
        $manager = $this->userWithPermissions(['sponsors.view', 'sponsors.create', 'sponsors.update'], 'sp_mgr');

        $this->actingAs($manager)->post('/sponsors', [
            'full_name' => 'أحمد الكفيل',
            'sponsor_type' => 'individual',
            'national_id' => '208644/ط',
            'phone' => '0912345678',
            'secondary_phone' => '0928765432',
            'email' => 'ahmad@example.com',
            'address' => 'طرابلس',
            'notes' => 'ملاحظة',
        ])->assertRedirect();

        $s1 = Sponsor::where('full_name', 'أحمد الكفيل')->firstOrFail();
        $this->assertMatchesRegularExpression('/^SPN-\d{4,}$/', $s1->sponsor_code);
        $this->assertSame('active', $s1->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sponsor.created', 'entity_id' => $s1->id]);

        $s2 = Sponsor::factory()->create();
        $this->assertNotSame($s1->sponsor_code, $s2->sponsor_code);

        // Client-supplied sponsor_code prohibited
        $this->actingAs($manager)->post('/sponsors', [
            'sponsor_code' => 'SPN-9999',
            'full_name' => 'محاولة',
            'sponsor_type' => 'individual',
        ])->assertSessionHasErrors(['sponsor_code']);

        $this->actingAs($manager)->patch("/sponsors/{$s1->id}", [
            'sponsor_code' => 'SPN-8888',
            'full_name' => 'أحمد الكفيل',
            'sponsor_type' => 'individual',
        ])->assertSessionHasErrors(['sponsor_code']);

        // Model immutability guard
        try {
            $s1->update(['sponsor_code' => 'SPN-7777']);
            $this->fail('Expected LogicException for immutable sponsor_code');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        // No DELETE route
        $this->actingAs($manager)->delete("/sponsors/{$s1->id}")->assertStatus(405);
    }

    public function test_partial_update_preserves_existing_status_and_logs_audit(): void
    {
        $manager = $this->userWithPermissions(['sponsors.view', 'sponsors.create', 'sponsors.update'], 'sp_upd');
        $sponsor = Sponsor::factory()->create(['status' => 'inactive', 'sponsor_type' => 'organization']);

        // Omitting status preserves 'inactive'
        $this->actingAs($manager)->patch("/sponsors/{$sponsor->id}", [
            'full_name' => 'مؤسسة الخير المحدّثة',
            'sponsor_type' => 'organization',
            'phone' => '0911112222',
        ])->assertRedirect()->assertSessionHas('success');

        $sponsor->refresh();
        $this->assertSame('inactive', $sponsor->status);
        $this->assertSame('مؤسسة الخير المحدّثة', $sponsor->full_name);

        // Explicit status update changes it and records audit diff
        $this->actingAs($manager)->patch("/sponsors/{$sponsor->id}", [
            'full_name' => 'مؤسسة الخير المحدّثة',
            'sponsor_type' => 'organization',
            'status' => 'active',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('active', $sponsor->fresh()->status);
        $audit = AuditLog::where('action', 'sponsor.updated')->where('entity_id', $sponsor->id)->latest('id')->firstOrFail();
        $this->assertSame('inactive', $audit->old_values['status']);
        $this->assertSame('active', $audit->new_values['status']);
    }

    public function test_combined_search_and_filters_isolate_or_conditions(): void
    {
        $viewer = $this->userWithPermissions(['sponsors.view'], 'sp_view');

        // Matching record: name contains 'النور', type=organization, status=active
        $match = Sponsor::factory()->create([
            'full_name' => 'مؤسسة النور الخيرية',
            'sponsor_type' => 'organization',
            'status' => 'active',
            'phone' => '0910001111',
        ]);

        // Non-matching type (same search term, same status)
        Sponsor::factory()->create([
            'full_name' => 'خالد النور',
            'sponsor_type' => 'individual',
            'status' => 'active',
            'phone' => '0910002222',
        ]);

        // Non-matching status (same search term, same type)
        Sponsor::factory()->create([
            'full_name' => 'شركة النور الدولية',
            'sponsor_type' => 'organization',
            'status' => 'inactive',
            'email' => 'noor@example.com',
        ]);

        // Non-matching name (matches phone only via OR condition, wrong status)
        Sponsor::factory()->create([
            'full_name' => 'جمعية الأمل',
            'sponsor_type' => 'organization',
            'status' => 'inactive',
            'secondary_phone' => 'النور-091',
        ]);

        $this->actingAs($viewer)
            ->get('/sponsors?search=النور&sponsor_type=organization&status=active')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sponsors/Index')
                ->has('sponsors.data', 1)
                ->where('sponsors.data.0.id', $match->id)
                ->where('filters.search', 'النور')
                ->where('filters.sponsor_type', 'organization')
                ->where('filters.status', 'active')
            );
    }

    public function test_rbac_enforcement_and_pagination(): void
    {
        $noPerm = $this->userWithPermissions(['view'], 'no_sp_perm');
        $viewer = $this->userWithPermissions(['sponsors.view'], 'only_sp_view');

        Sponsor::factory()->count(32)->create();

        $this->actingAs($noPerm)->get('/sponsors')->assertForbidden();
        $this->actingAs($viewer)->post('/sponsors', [
            'full_name' => 'ممنوع',
            'sponsor_type' => 'individual',
        ])->assertForbidden();

        $this->actingAs($viewer)
            ->get('/sponsors?page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sponsors/Index')
                ->where('sponsors.current_page', 2)
                ->where('sponsors.total', 32)
                ->has('sponsors.data', 2)
            );
    }
}
