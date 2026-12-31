<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\Alert;
use App\Models\Orphan;
use App\Models\Role;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\SponsorshipRate;
use App\Models\User;
use App\Services\AlertGenerationService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PDOException;
use RuntimeException;
use Tests\TestCase;

class AlertsEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function userWithPermissions(array $permissions, string $code): User
    {
        $role = Role::factory()->create(['code' => $code, 'permissions' => $permissions]);

        return User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
    }

    private function makeEligibleSponsorship(
        string $birthDate,
        int $maxAgeYears,
        int $alertMonthsBefore,
        bool $endsAtMax = false,
        ?string $endDate = null,
    ): Sponsorship {
        $orphan = Orphan::factory()->create(['birth_date' => $birthDate, 'benefit_status' => 'active']);
        $sponsor = Sponsor::factory()->create(['status' => 'active']);
        $bracket = AgeBracket::factory()->create([
            'min_age_years' => 0,
            'max_age_years' => $maxAgeYears,
            'alert_months_before' => $alertMonthsBefore,
            'ends_sponsorship_at_max' => $endsAtMax,
            'is_active' => true,
        ]);
        $rate = SponsorshipRate::factory()->approved()->create([
            'age_bracket_id' => $bracket->id,
            'effective_from' => '2020-01-01',
        ]);

        return Sponsorship::factory()->create([
            'orphan_id' => $orphan->id,
            'sponsor_id' => $sponsor->id,
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'start_date' => '2020-01-01',
            'end_date' => $endDate,
            'status' => 'active',
        ]);
    }

    public function test_leap_year_zero_lead_time_and_sponsorship_end_date_filtering(): void
    {
        // Leap year: 2016-02-29 + 6 years = 2022-02-28 (no overflow)
        $leap = $this->makeEligibleSponsorship('2016-02-29', 6, 0, endsAtMax: false);
        // Sponsorship ends BEFORE due_date -> MUST be excluded
        $this->makeEligibleSponsorship('2016-02-29', 6, 3, endsAtMax: true, endDate: '2022-01-01');
        // Sponsorship_end type
        $ending = $this->makeEligibleSponsorship('2004-03-01', 18, 3, endsAtMax: true);

        $service = app(AlertGenerationService::class);

        // Before trigger date for leap (2022-02-27 < 2022-02-28) -> only 'ending' triggers
        $r1 = $service->generate(CarbonImmutable::parse('2022-02-27'));
        $this->assertSame(1, $r1['created']);
        $endingAlert = Alert::where('alert_type', 'sponsorship_end')->where('sponsorship_id', $ending->id)->firstOrFail();
        $this->assertSame('2022-03-01', $endingAlert->due_date->format('Y-m-d'));

        // On exact due_date for leap with lead_months = 0
        $r2 = $service->generate(CarbonImmutable::parse('2022-02-28'));
        $this->assertSame(1, $r2['created']);
        $this->assertSame(1, $r2['skipped']);
        $leapAlert = Alert::where('alert_type', 'age_transition')->where('sponsorship_id', $leap->id)->firstOrFail();
        $this->assertSame('2022-02-28', $leapAlert->due_date->format('Y-m-d'));
        $this->assertDatabaseCount('alerts', 2);
    }

    public function test_acknowledged_blocks_daily_duplicate_and_resolved_allows_regeneration(): void
    {
        $mgr = $this->userWithPermissions(['alerts.view', 'alerts.manage'], 'alert_mgr');
        $sp = $this->makeEligibleSponsorship('2016-06-01', 10, 3);
        $service = app(AlertGenerationService::class);
        $asOf = CarbonImmutable::parse('2026-04-01');

        $this->assertSame(1, $service->generate($asOf)['created']);
        $alert = Alert::firstOrFail();

        // Acknowledge alert
        $this->actingAs($mgr)->patch("/alerts/{$alert->id}/status", ['status' => 'acknowledged'])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('acknowledged', $alert->fresh()->status);

        // Next day run MUST skip because acknowledged exists
        $r2 = $service->generate($asOf->addDay());
        $this->assertSame(0, $r2['created']);
        $this->assertSame(1, $r2['skipped']);

        // Resolve alert
        $this->actingAs($mgr)->patch("/alerts/{$alert->id}/status", ['status' => 'resolved'])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('resolved', $alert->fresh()->status);

        // Invalid transition from resolved -> acknowledged rejected
        $this->actingAs($mgr)->patch("/alerts/{$alert->id}/status", ['status' => 'acknowledged'])
            ->assertSessionHasErrors(['status']);

        // Regeneration allowed after resolved if condition still applies
        $r3 = $service->generate($asOf->addDays(2));
        $this->assertSame(1, $r3['created']);
        $this->assertDatabaseCount('alerts', 2);
    }

    public function test_db_unique_constraint_blocks_duplicate_open_alerts_including_nulls(): void
    {
        DB::table('alerts')->insert([
            'alert_type' => 'age_transition',
            'orphan_id' => null,
            'sponsorship_id' => null,
            'expense_category_id' => null,
            'title' => 'T1',
            'message' => 'M1',
            'due_date' => null,
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            DB::table('alerts')->insert([
                'alert_type' => 'age_transition',
                'orphan_id' => null,
                'sponsorship_id' => null,
                'expense_category_id' => null,
                'title' => 'T2',
                'message' => 'M2',
                'due_date' => null,
                'status' => 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Expected QueryException for duplicate open alert with NULLs');
        } catch (QueryException $e) {
            $this->assertTrue(app(AlertGenerationService::class)->isActiveAlertUniqueViolation($e));
        }
    }

    public function test_exception_classifier_does_not_swallow_unrelated_integrity_errors(): void
    {
        $service = app(AlertGenerationService::class);

        // Simulate FK violation under SQLSTATE 23000 / code 19
        $fkPrev = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 FOREIGN KEY constraint failed');
        $fkPrev->errorInfo = ['23000', 19, 'FOREIGN KEY constraint failed'];
        $fkException = new QueryException('sqlite', 'INSERT INTO alerts ...', [], $fkPrev);
        $this->assertFalse($service->isActiveAlertUniqueViolation($fkException));

        // Simulate MariaDB unrelated 1062 on another index
        $otherUniquePrev = new PDOException('Duplicate entry for key other_index');
        $otherUniquePrev->errorInfo = ['23000', 1062, "Duplicate entry 'x' for key 'other_index'"];
        $otherUnique = new QueryException('mariadb', 'INSERT INTO alerts ...', [], $otherUniquePrev);
        $this->assertFalse($service->isActiveAlertUniqueViolation($otherUnique));

        // Exact MariaDB target violation IS recognized
        $mariaDupPrev = new PDOException('Duplicate entry for key alerts_active_unique_key');
        $mariaDupPrev->errorInfo = ['23000', 1062, "Duplicate entry 'x' for key 'alerts_active_unique_key'"];
        $mariaDup = new QueryException('mariadb', 'INSERT INTO alerts ...', [], $mariaDupPrev);
        $this->assertTrue($service->isActiveAlertUniqueViolation($mariaDup));

        // Exact SQLite target violation IS recognized
        $sqliteDupPrev = new PDOException('UNIQUE constraint failed: alerts.active_alert_key');
        $sqliteDupPrev->errorInfo = ['23000', 19, 'UNIQUE constraint failed: alerts.active_alert_key'];
        $sqliteDup = new QueryException('sqlite', 'INSERT INTO alerts ...', [], $sqliteDupPrev);
        $this->assertTrue($service->isActiveAlertUniqueViolation($sqliteDup));
    }

    public function test_preflight_detects_duplicates_without_modifying_rows(): void
    {
        $migration = require database_path('migrations/2026_12_31_000003_add_active_alert_key_to_alerts_table.php');

        // Roll back first so we can seed pre-existing duplicate open rows safely
        $migration->down();

        DB::table('alerts')->insert([
            [
                'alert_type' => 'age_transition',
                'orphan_id' => null,
                'sponsorship_id' => null,
                'expense_category_id' => null,
                'title' => 'Dup 1',
                'message' => 'M1',
                'due_date' => '2026-10-01',
                'status' => 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'alert_type' => 'age_transition',
                'orphan_id' => null,
                'sponsorship_id' => null,
                'expense_category_id' => null,
                'title' => 'Dup 2',
                'message' => 'M2',
                'due_date' => '2026-10-01',
                'status' => 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        try {
            $migration->up();
            $this->fail('Expected RuntimeException from duplicate preflight check');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('alerts_active_unique_key', $e->getMessage());
            $this->assertStringContainsString('age_transition:0:0:0:2026-10-01', $e->getMessage());
        }

        // Historical rows MUST remain untouched ('open')
        $this->assertSame(2, DB::table('alerts')->where('status', 'open')->count());
    }

    public function test_artisan_command_rbac_and_no_delete_route(): void
    {
        $viewer = $this->userWithPermissions(['alerts.view'], 'al_view');
        $manager = $this->userWithPermissions(['alerts.view', 'alerts.manage'], 'al_mgr');
        $alert = Alert::factory()->create();

        $this->artisan('kafala:generate-alerts')->assertExitCode(0);

        $this->actingAs($viewer)->get('/alerts')->assertOk();
        $this->actingAs($viewer)->post('/alerts/generate')->assertForbidden();
        $this->actingAs($viewer)->patch("/alerts/{$alert->id}/status", ['status' => 'acknowledged'])->assertForbidden();
        $this->actingAs($manager)->post('/alerts/generate')->assertRedirect()->assertSessionHas('success');
        $this->actingAs($manager)->delete("/alerts/{$alert->id}")->assertStatus(404);
    }
}
