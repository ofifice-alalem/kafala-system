<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\Family;
use App\Models\Orphan;
use App\Models\Sponsor;
use App\Models\SponsorshipRate;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class P2Corr1MigrationTest extends TestCase
{
    use RefreshDatabase;

    private function createFixtures(): array
    {
        $user = User::factory()->create();
        $family = Family::factory()->create();
        $orphan = Orphan::factory()->create([
            'family_id' => $family->id,
            'benefit_status' => 'active',
            'sponsorship_status' => 'unsponsored',
        ]);
        $sponsorA = Sponsor::factory()->create(['status' => 'active']);
        $sponsorB = Sponsor::factory()->create(['status' => 'active']);
        $bracket = AgeBracket::factory()->create();
        $rate = SponsorshipRate::factory()->approved()->create([
            'age_bracket_id' => $bracket->id,
            'effective_from' => '2026-01-01',
        ]);

        return compact('user', 'family', 'orphan', 'sponsorA', 'sponsorB', 'bracket', 'rate');
    }

    private function insertSponsorship(array $overrides = []): int
    {
        $f = $overrides['_fixtures'] ?? $this->createFixtures();
        unset($overrides['_fixtures']);

        return (int) DB::table('sponsorships')->insertGetId(array_merge([
            'orphan_id' => $f['orphan']->id,
            'sponsor_id' => $f['sponsorA']->id,
            'age_bracket_id' => $f['bracket']->id,
            'sponsorship_rate_id' => $f['rate']->id,
            'sponsorship_type' => 'private',
            'start_date' => '2027-01-01',
            'end_date' => null,
            'status' => 'active',
            'created_by' => $f['user']->id,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    public function test_active_sponsorship_uniqueness_and_multiple_ended_allowed(): void
    {
        $f = $this->createFixtures();

        // Multiple ended sponsorships for the same orphan are allowed.
        $this->insertSponsorship(['_fixtures' => $f, 'status' => 'ended', 'end_date' => '2026-03-31']);
        $this->insertSponsorship(['_fixtures' => $f, 'sponsor_id' => $f['sponsorB']->id, 'status' => 'ended', 'end_date' => '2026-06-30']);

        // One active sponsorship succeeds and sets active_sponsorship_key = 1.
        $activeId = $this->insertSponsorship(['_fixtures' => $f, 'status' => 'active']);
        $this->assertSame(1, (int) DB::table('sponsorships')->where('id', $activeId)->value('active_sponsorship_key'));

        // A second active sponsorship for the same orphan is rejected at DB level.
        $this->expectException(QueryException::class);
        $this->insertSponsorship(['_fixtures' => $f, 'sponsor_id' => $f['sponsorB']->id, 'status' => 'active']);
    }

    public function test_sponsorship_and_orphan_status_constraints_and_benefit_status_independence(): void
    {
        $f = $this->createFixtures();

        // Valid benefit_status = 'paused' remains completely unaffected.
        DB::table('orphans')->where('id', $f['orphan']->id)->update(['benefit_status' => 'paused']);
        $this->assertSame('paused', DB::table('orphans')->where('id', $f['orphan']->id)->value('benefit_status'));

        // Valid orphan sponsorship_status values succeed.
        foreach (['sponsored', 'ended', 'unsponsored'] as $valid) {
            DB::table('orphans')->where('id', $f['orphan']->id)->update(['sponsorship_status' => $valid]);
            $this->assertSame($valid, DB::table('orphans')->where('id', $f['orphan']->id)->value('sponsorship_status'));
        }

        // Invalid orphan sponsorship_status ('paused') rejected at DB level.
        $rejectedOrphanStatus = false;
        try {
            DB::table('orphans')->where('id', $f['orphan']->id)->update(['sponsorship_status' => 'paused']);
        } catch (QueryException) {
            $rejectedOrphanStatus = true;
        }
        $this->assertTrue($rejectedOrphanStatus, "orphans.sponsorship_status='paused' must be rejected.");

        // Invalid sponsorships.status ('paused') rejected at DB level.
        $rejectedSponsorshipStatus = false;
        try {
            $this->insertSponsorship(['_fixtures' => $f, 'status' => 'paused']);
        } catch (QueryException) {
            $rejectedSponsorshipStatus = true;
        }
        $this->assertTrue($rejectedSponsorshipStatus, "sponsorships.status='paused' must be rejected.");
    }

    public function test_start_billing_month_pair_completeness_constraint(): void
    {
        $f = $this->createFixtures();

        // Both NULL allowed (legacy rows).
        $legacyId = $this->insertSponsorship([
            '_fixtures' => $f,
            'status' => 'ended',
            'start_billing_year' => null,
            'start_billing_month' => null,
        ]);
        $this->assertNull(DB::table('sponsorships')->where('id', $legacyId)->value('start_billing_year'));
        $this->assertNull(DB::table('sponsorships')->where('id', $legacyId)->value('start_billing_month'));

        // Both populated valid allowed.
        $validId = $this->insertSponsorship([
            '_fixtures' => $f,
            'status' => 'ended',
            'start_billing_year' => 2027,
            'start_billing_month' => 1,
        ]);
        $this->assertSame(2027, (int) DB::table('sponsorships')->where('id', $validId)->value('start_billing_year'));
        $this->assertSame(1, (int) DB::table('sponsorships')->where('id', $validId)->value('start_billing_month'));

        $invalidPairs = [
            ['start_billing_year' => 2027, 'start_billing_month' => null],
            ['start_billing_year' => null, 'start_billing_month' => 1],
            ['start_billing_year' => 2027, 'start_billing_month' => 0],
            ['start_billing_year' => 2027, 'start_billing_month' => 13],
            ['start_billing_year' => 1999, 'start_billing_month' => 6],
        ];

        foreach ($invalidPairs as $pair) {
            $failed = false;
            try {
                $this->insertSponsorship(array_merge(['_fixtures' => $f, 'status' => 'ended'], $pair));
            } catch (QueryException) {
                $failed = true;
            }
            $this->assertTrue($failed, 'Expected pair constraint failure for '.json_encode($pair));
        }
    }

    public function test_sqlite_foreign_key_check_indexes_and_rollback_safety(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite-specific integrity check.');
        }

        // Foreign keys must be ON and clean after P2-CORR-1 rebuild.
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));

        // Preserve deprecated historical overlap_override_by column and key indexes.
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('sponsorships', 'overlap_override_by'));
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('sponsorships', 'active_sponsorship_key'));
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('sponsorships', 'start_billing_year'));
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('sponsorships', 'start_billing_month'));
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('orphans', 'orphan_type'));

        // Verify rollback aborts when non-NULL billing month data exists.
        $f = $this->createFixtures();
        $this->insertSponsorship([
            '_fixtures' => $f,
            'status' => 'active',
            'start_billing_year' => 2027,
            'start_billing_month' => 2,
        ]);

        $migration = require database_path('migrations/2027_01_01_000001_amend_sponsorships_lifecycle_and_unique_active.php');
        $this->assertFalse($migration->withinTransaction);

        $aborted = false;
        try {
            $migration->down();
        } catch (RuntimeException $e) {
            $aborted = str_contains($e->getMessage(), 'start_billing_year/start_billing_month');
        }
        $this->assertTrue($aborted, 'Rollback must abort when populated billing-month values exist.');
    }

    public function test_sqlite_preflight_blocks_paused_and_multiple_active_and_clean_down_succeeds(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite-specific preflight check.');
        }

        // Run against a clean SQLite transaction level (outside RefreshDatabase's test transaction).
        $origLevel = DB::transactionLevel();
        for ($i = 0; $i < $origLevel; $i++) {
            DB::rollBack();
        }

        try {
            $this->assertSame(0, DB::transactionLevel());
            $migration = require database_path('migrations/2027_01_01_000001_amend_sponsorships_lifecycle_and_unique_active.php');

            // Clean down() succeeds when no billing-month values are populated.
            $migration->down();
            $this->assertFalse(DB::getSchemaBuilder()->hasColumn('sponsorships', 'active_sponsorship_key'));
            $this->assertSame([], DB::select('PRAGMA foreign_key_check'));

            // Preflight aborts on paused sponsorship.
            $f = $this->createFixtures();
            $pausedId = $this->insertSponsorship(['_fixtures' => $f, 'status' => 'paused']);
            $blockedPaused = false;
            try {
                $migration->up();
            } catch (RuntimeException $e) {
                $blockedPaused = str_contains($e->getMessage(), 'paused sponsorship');
            }
            $this->assertTrue($blockedPaused);
            DB::table('sponsorships')->where('id', $pausedId)->update(['status' => 'ended']);

            // Preflight aborts on paused orphan sponsorship_status.
            DB::table('orphans')->where('id', $f['orphan']->id)->update(['sponsorship_status' => 'paused']);
            $blockedOrphanPaused = false;
            try {
                $migration->up();
            } catch (RuntimeException $e) {
                $blockedOrphanPaused = str_contains($e->getMessage(), "sponsorship_status='paused'");
            }
            $this->assertTrue($blockedOrphanPaused);
            DB::table('orphans')->where('id', $f['orphan']->id)->update(['sponsorship_status' => 'unsponsored']);

            // Preflight aborts on multiple active sponsorships for the same orphan.
            $this->insertSponsorship(['_fixtures' => $f, 'status' => 'active']);
            $this->insertSponsorship(['_fixtures' => $f, 'sponsor_id' => $f['sponsorB']->id, 'status' => 'active']);
            $blockedMultiple = false;
            try {
                $migration->up();
            } catch (RuntimeException $e) {
                $blockedMultiple = str_contains($e->getMessage(), 'multiple active sponsorships');
            }
            $this->assertTrue($blockedMultiple);

            // Remediate and re-run up() cleanly.
            DB::table('sponsorships')->where('orphan_id', $f['orphan']->id)->update(['status' => 'ended']);
            $migration->up();
            $this->assertTrue(DB::getSchemaBuilder()->hasColumn('sponsorships', 'active_sponsorship_key'));
            $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        } finally {
            // Leave database cleanly migrated for subsequent tests.
            $this->artisan('migrate:fresh');
        }
    }
}
