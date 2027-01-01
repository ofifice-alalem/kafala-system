<?php

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Disable Laravel's implicit migration transaction wrapping so SQLite 3.43.2
     * actually honors PRAGMA foreign_keys = OFF outside the rebuild transaction.
     */
    public $withinTransaction = false;

    public function up(): void
    {
        $conn = DB::connection($this->getConnection());
        $driver = $conn->getDriverName();

        $this->runPreflightChecks($conn);

        if ($driver === 'sqlite') {
            $this->upSqlite($conn);

            return;
        }

        $this->upMariaDb($conn);
    }

    public function down(): void
    {
        $conn = DB::connection($this->getConnection());
        $driver = $conn->getDriverName();

        $nonNullCount = (int) $conn->table('sponsorships')
            ->whereNotNull('start_billing_year')
            ->orWhereNotNull('start_billing_month')
            ->count();

        if ($nonNullCount > 0) {
            throw new RuntimeException(
                "Cannot roll back P2-CORR-1 because {$nonNullCount} sponsorship record(s) have populated "
                .'start_billing_year/start_billing_month values that would be lost.'
            );
        }

        if ($driver === 'sqlite') {
            $this->downSqlite($conn);

            return;
        }

        $this->downMariaDb($conn);
    }

    private function runPreflightChecks(ConnectionInterface $conn): void
    {
        $pausedSponsorshipIds = $conn->table('sponsorships')
            ->where('status', 'paused')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if ($pausedSponsorshipIds !== []) {
            throw new RuntimeException(
                'P2-CORR-1 preflight failed: paused sponsorship record(s) exist and require explicit '
                .'remediation before migrating: ids=['.implode(',', $pausedSponsorshipIds).']'
            );
        }

        $pausedOrphanIds = $conn->table('orphans')
            ->where('sponsorship_status', 'paused')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if ($pausedOrphanIds !== []) {
            throw new RuntimeException(
                "P2-CORR-1 preflight failed: orphan record(s) with sponsorship_status='paused' exist and "
                .'require explicit remediation before migrating: orphan_ids=['.implode(',', $pausedOrphanIds).']'
            );
        }

        $duplicateActiveOrphans = $conn->table('sponsorships')
            ->select('orphan_id', DB::raw('COUNT(*) as active_count'))
            ->where('status', 'active')
            ->groupBy('orphan_id')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('orphan_id')
            ->get();

        if ($duplicateActiveOrphans->isNotEmpty()) {
            $details = [];
            foreach ($duplicateActiveOrphans as $row) {
                $ids = $conn->table('sponsorships')
                    ->where('orphan_id', $row->orphan_id)
                    ->where('status', 'active')
                    ->orderBy('id')
                    ->pluck('id')
                    ->all();
                $details[] = "orphan_id={$row->orphan_id} sponsorship_ids=[".implode(',', $ids).']';
            }

            throw new RuntimeException(
                'P2-CORR-1 preflight failed: orphan(s) have multiple active sponsorships and require explicit '
                .'remediation before migrating: '.implode('; ', $details)
            );
        }
    }

    private function upMariaDb(ConnectionInterface $conn): void
    {
        $conn->statement(
            "ALTER TABLE `orphans`
             MODIFY COLUMN `sponsorship_status` ENUM('sponsored', 'unsponsored', 'ended') NOT NULL DEFAULT 'unsponsored'"
        );

        $conn->statement(
            "ALTER TABLE `sponsorships`
             ADD COLUMN `start_billing_year` SMALLINT UNSIGNED NULL AFTER `start_date`,
             ADD COLUMN `start_billing_month` TINYINT UNSIGNED NULL AFTER `start_billing_year`,
             MODIFY COLUMN `status` ENUM('active', 'ended') NOT NULL DEFAULT 'active',
             ADD COLUMN `active_sponsorship_key` TINYINT GENERATED ALWAYS AS (CASE WHEN `status` = 'active' THEN 1 ELSE NULL END) STORED AFTER `status`,
             ADD UNIQUE KEY `sponsorships_one_active_per_orphan` (`orphan_id`, `active_sponsorship_key`),
             ADD CONSTRAINT `chk_sponsorships_start_billing_pair` CHECK (
                 (`start_billing_year` IS NULL AND `start_billing_month` IS NULL)
                 OR (`start_billing_year` IS NOT NULL AND `start_billing_month` IS NOT NULL AND `start_billing_year` >= 2000 AND `start_billing_month` BETWEEN 1 AND 12)
             )"
        );
    }

    private function downMariaDb(ConnectionInterface $conn): void
    {
        $conn->statement(
            "ALTER TABLE `sponsorships`
             DROP INDEX `sponsorships_one_active_per_orphan`,
             DROP CONSTRAINT `chk_sponsorships_start_billing_pair`,
             DROP COLUMN `active_sponsorship_key`,
             DROP COLUMN `start_billing_year`,
             DROP COLUMN `start_billing_month`,
             MODIFY COLUMN `status` ENUM('active', 'paused', 'ended') NOT NULL DEFAULT 'active'"
        );

        $conn->statement(
            "ALTER TABLE `orphans`
             MODIFY COLUMN `sponsorship_status` ENUM('sponsored', 'unsponsored', 'paused', 'ended') NOT NULL DEFAULT 'unsponsored'"
        );
    }

    private function upSqlite(ConnectionInterface $conn): void
    {
        $this->executeSqliteWithForeignKeysDisabled($conn, function () use ($conn): void {
            // Rebuild parent table FIRST: orphans
            $this->rebuildSqliteOrphans($conn, narrowed: true);

            // Rebuild child table SECOND: sponsorships
            $this->rebuildSqliteSponsorships($conn, upgraded: true);
        });
    }

    private function downSqlite(ConnectionInterface $conn): void
    {
        $this->executeSqliteWithForeignKeysDisabled($conn, function () use ($conn): void {
            // Rebuild parent table FIRST: orphans
            $this->rebuildSqliteOrphans($conn, narrowed: false);

            // Rebuild child table SECOND: sponsorships
            $this->rebuildSqliteSponsorships($conn, upgraded: false);
        });
    }

    private function executeSqliteWithForeignKeysDisabled(ConnectionInterface $conn, callable $callback): void
    {
        if ($conn->transactionLevel() !== 0) {
            throw new RuntimeException(
                'P2-CORR-1 SQLite migration requires transactionLevel() === 0 before toggling PRAGMA foreign_keys.'
            );
        }

        $conn->statement('PRAGMA foreign_keys = OFF');

        $fkOff = (int) ($conn->selectOne('PRAGMA foreign_keys')->foreign_keys ?? -1);
        if ($fkOff !== 0) {
            $conn->statement('PRAGMA foreign_keys = ON');
            throw new RuntimeException(
                'P2-CORR-1 SQLite migration failed to disable PRAGMA foreign_keys.'
            );
        }

        try {
            $conn->transaction($callback);
        } finally {
            $conn->statement('PRAGMA foreign_keys = ON');

            $fkOn = (int) ($conn->selectOne('PRAGMA foreign_keys')->foreign_keys ?? -1);
            if ($fkOn !== 1) {
                throw new RuntimeException(
                    'P2-CORR-1 SQLite migration failed to restore PRAGMA foreign_keys = ON.'
                );
            }
        }

        $violations = $conn->select('PRAGMA foreign_key_check');
        if ($violations !== []) {
            throw new RuntimeException(
                'P2-CORR-1 SQLite PRAGMA foreign_key_check failed: '.json_encode($violations)
            );
        }
    }

    private function rebuildSqliteOrphans(ConnectionInterface $conn, bool $narrowed): void
    {
        $sponsorshipStatusCheck = $narrowed
            ? "CHECK (\"sponsorship_status\" IN ('sponsored', 'unsponsored', 'ended'))"
            : "CHECK (\"sponsorship_status\" IN ('sponsored', 'unsponsored', 'paused', 'ended'))";

        $conn->statement('DROP TABLE IF EXISTS "orphans_p2_corr_new"');

        $conn->statement(<<<SQL
            CREATE TABLE "orphans_p2_corr_new" (
                "id" integer primary key autoincrement not null,
                "orphan_code" varchar not null,
                "legacy_serial" integer,
                "family_id" integer not null,
                "current_age_bracket_id" integer,
                "full_name" varchar not null,
                "national_id" varchar,
                "is_foreign" tinyint(1) not null default '0',
                "gender" varchar not null CHECK ("gender" IN ('male', 'female')),
                "birth_date" date not null,
                "birth_order" integer,
                "benefit_status" varchar not null default 'active' CHECK ("benefit_status" IN ('active', 'paused', 'terminated')),
                "benefit_start_date" date not null,
                "benefit_end_date" date,
                "benefit_end_reason" text,
                "sponsorship_status" varchar not null default 'unsponsored' {$sponsorshipStatusCheck},
                "exception_notes" text,
                "notes" text,
                "created_at" datetime,
                "updated_at" datetime,
                foreign key("family_id") references "families"("id") on delete restrict,
                foreign key("current_age_bracket_id") references "age_brackets"("id") on delete restrict
            )
        SQL);

        $columns = '"id", "orphan_code", "legacy_serial", "family_id", "current_age_bracket_id", '
            .'"full_name", "national_id", "is_foreign", "gender", "birth_date", "birth_order", '
            .'"benefit_status", "benefit_start_date", "benefit_end_date", "benefit_end_reason", '
            .'"sponsorship_status", "exception_notes", "notes", "created_at", "updated_at"';

        $conn->statement("INSERT INTO \"orphans_p2_corr_new\" ({$columns}) SELECT {$columns} FROM \"orphans\"");
        $conn->statement('DROP TABLE "orphans"');
        $conn->statement('ALTER TABLE "orphans_p2_corr_new" RENAME TO "orphans"');

        $conn->statement('CREATE UNIQUE INDEX "orphans_orphan_code_unique" ON "orphans" ("orphan_code")');
        $conn->statement('CREATE INDEX "orphans_legacy_serial_index" ON "orphans" ("legacy_serial")');
        $conn->statement('CREATE INDEX "orphans_full_name_index" ON "orphans" ("full_name")');
        $conn->statement('CREATE INDEX "orphans_national_id_index" ON "orphans" ("national_id")');
        $conn->statement('CREATE INDEX "orphans_birth_date_index" ON "orphans" ("birth_date")');
        $conn->statement('CREATE INDEX "orphans_benefit_status_index" ON "orphans" ("benefit_status")');
        $conn->statement('CREATE INDEX "orphans_sponsorship_status_index" ON "orphans" ("sponsorship_status")');
    }

    private function rebuildSqliteSponsorships(ConnectionInterface $conn, bool $upgraded): void
    {
        $conn->statement('DROP TABLE IF EXISTS "sponsorships_p2_corr_new"');

        if ($upgraded) {
            $conn->statement(<<<'SQL'
                CREATE TABLE "sponsorships_p2_corr_new" (
                    "id" integer primary key autoincrement not null,
                    "orphan_id" integer not null,
                    "sponsor_id" integer not null,
                    "age_bracket_id" integer not null,
                    "sponsorship_rate_id" integer not null,
                    "sponsorship_type" varchar not null default 'private' CHECK ("sponsorship_type" IN ('private', 'general')),
                    "duration_label" varchar,
                    "legacy_serial" integer,
                    "start_date" date not null,
                    "start_billing_year" integer,
                    "start_billing_month" integer,
                    "end_date" date,
                    "status" varchar not null default 'active' CHECK ("status" IN ('active', 'ended')),
                    "active_sponsorship_key" integer GENERATED ALWAYS AS (CASE WHEN "status" = 'active' THEN 1 ELSE NULL END) VIRTUAL,
                    "end_reason" text,
                    "overlap_override_by" integer,
                    "created_by" integer not null,
                    "notes" text,
                    "created_at" datetime,
                    "updated_at" datetime,
                    CHECK (
                        ("start_billing_year" IS NULL AND "start_billing_month" IS NULL)
                        OR ("start_billing_year" IS NOT NULL AND "start_billing_month" IS NOT NULL AND "start_billing_year" >= 2000 AND "start_billing_month" BETWEEN 1 AND 12)
                    ),
                    foreign key("orphan_id") references "orphans"("id") on delete restrict,
                    foreign key("sponsor_id") references "sponsors"("id") on delete restrict,
                    foreign key("age_bracket_id") references "age_brackets"("id") on delete restrict,
                    foreign key("sponsorship_rate_id") references "sponsorship_rates"("id") on delete restrict,
                    foreign key("overlap_override_by") references "users"("id") on delete restrict,
                    foreign key("created_by") references "users"("id") on delete restrict
                )
            SQL);
        } else {
            $conn->statement(<<<'SQL'
                CREATE TABLE "sponsorships_p2_corr_new" (
                    "id" integer primary key autoincrement not null,
                    "orphan_id" integer not null,
                    "sponsor_id" integer not null,
                    "age_bracket_id" integer not null,
                    "sponsorship_rate_id" integer not null,
                    "sponsorship_type" varchar not null default 'private' CHECK ("sponsorship_type" IN ('private', 'general')),
                    "duration_label" varchar,
                    "legacy_serial" integer,
                    "start_date" date not null,
                    "end_date" date,
                    "status" varchar not null default 'active' CHECK ("status" IN ('active', 'paused', 'ended')),
                    "end_reason" text,
                    "overlap_override_by" integer,
                    "created_by" integer not null,
                    "notes" text,
                    "created_at" datetime,
                    "updated_at" datetime,
                    foreign key("orphan_id") references "orphans"("id") on delete restrict,
                    foreign key("sponsor_id") references "sponsors"("id") on delete restrict,
                    foreign key("age_bracket_id") references "age_brackets"("id") on delete restrict,
                    foreign key("sponsorship_rate_id") references "sponsorship_rates"("id") on delete restrict,
                    foreign key("overlap_override_by") references "users"("id") on delete restrict,
                    foreign key("created_by") references "users"("id") on delete restrict
                )
            SQL);
        }

        $columns = '"id", "orphan_id", "sponsor_id", "age_bracket_id", "sponsorship_rate_id", '
            .'"sponsorship_type", "duration_label", "legacy_serial", "start_date", "end_date", '
            .'"status", "end_reason", "overlap_override_by", "created_by", "notes", "created_at", "updated_at"';

        $conn->statement("INSERT INTO \"sponsorships_p2_corr_new\" ({$columns}) SELECT {$columns} FROM \"sponsorships\"");
        $conn->statement('DROP TABLE "sponsorships"');
        $conn->statement('ALTER TABLE "sponsorships_p2_corr_new" RENAME TO "sponsorships"');

        $conn->statement('CREATE INDEX "sponsorships_orphan_period_idx" ON "sponsorships" ("orphan_id", "status", "start_date", "end_date")');
        $conn->statement('CREATE INDEX "sponsorships_sponsor_status_idx" ON "sponsorships" ("sponsor_id", "status")');
        $conn->statement('CREATE INDEX "sponsorships_legacy_serial_index" ON "sponsorships" ("legacy_serial")');

        if ($upgraded) {
            $conn->statement('CREATE UNIQUE INDEX "sponsorships_one_active_per_orphan" ON "sponsorships" ("orphan_id", "active_sponsorship_key")');
        }
    }
};
