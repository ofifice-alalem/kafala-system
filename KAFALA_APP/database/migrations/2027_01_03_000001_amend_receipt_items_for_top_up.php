<?php

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AMENDMENT-2027-02 (AM2-S1):
 * Add line_kind ('base' | 'top_up') and nullable base_item_id FK to receipt_items,
 * and redefine active_collection_key so exactly one active base line is allowed per
 * (orphan_id, billing_year, billing_month) while multiple top_up lines are permitted.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $conn = DB::connection($this->getConnection());

        if ($conn->getDriverName() === 'sqlite') {
            $this->upSqlite($conn);

            return;
        }

        Schema::connection($this->getConnection())->table('receipt_items', function (Blueprint $table) {
            $table->enum('line_kind', ['base', 'top_up'])->default('base')->after('is_active');
            $table->foreignId('base_item_id')->nullable()->after('line_kind')->constrained('receipt_items')->restrictOnDelete();
            $table->index('base_item_id', 'receipt_items_base_item_id_index');
        });

        // MariaDB: drop unique index & generated column before redefining active_collection_key.
        $conn->statement('ALTER TABLE receipt_items DROP INDEX receipt_items_unique_active_collection');
        $conn->statement('ALTER TABLE receipt_items DROP COLUMN active_collection_key');
        $conn->statement("ALTER TABLE receipt_items ADD COLUMN active_collection_key TINYINT GENERATED ALWAYS AS (CASE WHEN is_active = 1 AND line_kind = 'base' THEN 1 ELSE NULL END) STORED AFTER base_item_id");
        $conn->statement('ALTER TABLE receipt_items ADD UNIQUE INDEX receipt_items_unique_active_collection (orphan_id, billing_year, billing_month, active_collection_key)');

        $conn->statement("ALTER TABLE receipt_items ADD CONSTRAINT chk_receipt_items_line_kind_base_item CHECK ((line_kind = 'top_up' AND base_item_id IS NOT NULL) OR (line_kind = 'base' AND base_item_id IS NULL))");

        // MariaDB error 1901 forbids referencing AUTO_INCREMENT column `id` in CHECK constraints;
        // enforce non-self-reference via BEFORE INSERT / BEFORE UPDATE triggers (same pattern as S1).
        $conn->unprepared(<<<'SQL'
            CREATE TRIGGER receipt_items_no_self_base_insert
            BEFORE INSERT ON receipt_items
            FOR EACH ROW
            BEGIN
                IF NEW.base_item_id IS NOT NULL AND NEW.base_item_id = NEW.id THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'receipt_items.base_item_id cannot reference itself';
                END IF;
            END
        SQL);

        $conn->unprepared(<<<'SQL'
            CREATE TRIGGER receipt_items_no_self_base_update
            BEFORE UPDATE ON receipt_items
            FOR EACH ROW
            BEGIN
                IF NEW.base_item_id IS NOT NULL AND NEW.base_item_id = NEW.id THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'receipt_items.base_item_id cannot reference itself';
                END IF;
            END
        SQL);
    }

    public function down(): void
    {
        $conn = DB::connection($this->getConnection());

        $hasTopUps = $conn->table('receipt_items')
            ->where('line_kind', 'top_up')
            ->orWhereNotNull('base_item_id')
            ->exists();

        if ($hasTopUps) {
            throw new RuntimeException('Cannot roll back AM2-S1 receipt_items amendment: top_up rows exist.');
        }

        if ($conn->getDriverName() === 'sqlite') {
            $this->downSqlite($conn);

            return;
        }

        $conn->unprepared('DROP TRIGGER IF EXISTS receipt_items_no_self_base_update');
        $conn->unprepared('DROP TRIGGER IF EXISTS receipt_items_no_self_base_insert');
        $conn->statement('ALTER TABLE receipt_items DROP CONSTRAINT chk_receipt_items_line_kind_base_item');

        $conn->statement('ALTER TABLE receipt_items DROP INDEX receipt_items_unique_active_collection');
        $conn->statement('ALTER TABLE receipt_items DROP COLUMN active_collection_key');
        $conn->statement('ALTER TABLE receipt_items ADD COLUMN active_collection_key TINYINT GENERATED ALWAYS AS (CASE WHEN is_active = 1 THEN 1 ELSE NULL END) STORED AFTER is_active');
        $conn->statement('ALTER TABLE receipt_items ADD UNIQUE INDEX receipt_items_unique_active_collection (orphan_id, billing_year, billing_month, active_collection_key)');

        Schema::connection($this->getConnection())->table('receipt_items', function (Blueprint $table) {
            $table->dropForeign(['base_item_id']);
            $table->dropIndex('receipt_items_base_item_id_index');
            $table->dropColumn(['base_item_id', 'line_kind']);
        });
    }

    private function upSqlite(ConnectionInterface $conn): void
    {
        $this->runSqliteRebuild($conn, function (ConnectionInterface $c): void {
            $c->statement(<<<'SQL'
                CREATE TABLE receipt_items_new (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    allocation_id INTEGER NULL,
                    sponsor_id INTEGER NULL,
                    receipt_id INTEGER NULL,
                    sponsorship_id INTEGER NOT NULL,
                    orphan_id INTEGER NOT NULL,
                    sponsorship_rate_id INTEGER NOT NULL,
                    billing_year INTEGER NOT NULL,
                    billing_month INTEGER NOT NULL,
                    is_retroactive TINYINT(1) NOT NULL DEFAULT 0,
                    total_amount NUMERIC(12,2) NOT NULL,
                    orphan_share NUMERIC(12,2) NOT NULL,
                    association_share NUMERIC(12,2) NOT NULL,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    line_kind VARCHAR(10) NOT NULL DEFAULT 'base',
                    base_item_id INTEGER NULL,
                    active_collection_key INTEGER GENERATED ALWAYS AS (CASE WHEN is_active = 1 AND line_kind = 'base' THEN 1 ELSE NULL END) STORED,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (allocation_id) REFERENCES sponsorship_allocations(id) ON DELETE RESTRICT,
                    FOREIGN KEY (sponsor_id) REFERENCES sponsors(id) ON DELETE RESTRICT,
                    FOREIGN KEY (receipt_id) REFERENCES receipts(id) ON DELETE RESTRICT,
                    FOREIGN KEY (sponsorship_id) REFERENCES sponsorships(id) ON DELETE RESTRICT,
                    FOREIGN KEY (orphan_id) REFERENCES orphans(id) ON DELETE RESTRICT,
                    FOREIGN KEY (sponsorship_rate_id) REFERENCES sponsorship_rates(id) ON DELETE RESTRICT,
                    FOREIGN KEY (base_item_id) REFERENCES receipt_items(id) ON DELETE RESTRICT
                )
            SQL);

            // Explicit non-generated column list (excludes generated active_collection_key).
            $c->statement(<<<'SQL'
                INSERT INTO receipt_items_new (
                    id, allocation_id, sponsor_id, receipt_id, sponsorship_id, orphan_id,
                    sponsorship_rate_id, billing_year, billing_month, is_retroactive,
                    total_amount, orphan_share, association_share, is_active, line_kind, base_item_id, created_at
                )
                SELECT
                    id, allocation_id, sponsor_id, receipt_id, sponsorship_id, orphan_id,
                    sponsorship_rate_id, billing_year, billing_month, is_retroactive,
                    total_amount, orphan_share, association_share, is_active, 'base', NULL, created_at
                FROM receipt_items
            SQL);

            $c->statement('DROP TABLE receipt_items');
            $c->statement('ALTER TABLE receipt_items_new RENAME TO receipt_items');

            $c->statement('CREATE UNIQUE INDEX receipt_items_unique_active_collection ON receipt_items (orphan_id, billing_year, billing_month, active_collection_key)');
            $c->statement('CREATE INDEX receipt_items_allocation_id_index ON receipt_items (allocation_id)');
            $c->statement('CREATE INDEX receipt_items_sponsor_id_index ON receipt_items (sponsor_id)');
            $c->statement('CREATE INDEX receipt_items_receipt_id_index ON receipt_items (receipt_id)');
            $c->statement('CREATE INDEX receipt_items_sponsorship_id_index ON receipt_items (sponsorship_id)');
            $c->statement('CREATE INDEX receipt_items_base_item_id_index ON receipt_items (base_item_id)');
            $c->statement('CREATE INDEX receipt_items_orphan_period_active_idx ON receipt_items (orphan_id, billing_year, billing_month, is_active)');

            $this->createSqliteTriggers($c, true);
        });
    }

    private function downSqlite(ConnectionInterface $conn): void
    {
        $this->runSqliteRebuild($conn, function (ConnectionInterface $c): void {
            $c->statement(<<<'SQL'
                CREATE TABLE receipt_items_old (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    allocation_id INTEGER NULL,
                    sponsor_id INTEGER NULL,
                    receipt_id INTEGER NULL,
                    sponsorship_id INTEGER NOT NULL,
                    orphan_id INTEGER NOT NULL,
                    sponsorship_rate_id INTEGER NOT NULL,
                    billing_year INTEGER NOT NULL,
                    billing_month INTEGER NOT NULL,
                    is_retroactive TINYINT(1) NOT NULL DEFAULT 0,
                    total_amount NUMERIC(12,2) NOT NULL,
                    orphan_share NUMERIC(12,2) NOT NULL,
                    association_share NUMERIC(12,2) NOT NULL,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    active_collection_key INTEGER GENERATED ALWAYS AS (CASE WHEN is_active = 1 THEN 1 ELSE NULL END) STORED,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (allocation_id) REFERENCES sponsorship_allocations(id) ON DELETE RESTRICT,
                    FOREIGN KEY (sponsor_id) REFERENCES sponsors(id) ON DELETE RESTRICT,
                    FOREIGN KEY (receipt_id) REFERENCES receipts(id) ON DELETE RESTRICT,
                    FOREIGN KEY (sponsorship_id) REFERENCES sponsorships(id) ON DELETE RESTRICT,
                    FOREIGN KEY (orphan_id) REFERENCES orphans(id) ON DELETE RESTRICT,
                    FOREIGN KEY (sponsorship_rate_id) REFERENCES sponsorship_rates(id) ON DELETE RESTRICT
                )
            SQL);

            $c->statement(<<<'SQL'
                INSERT INTO receipt_items_old (
                    id, allocation_id, sponsor_id, receipt_id, sponsorship_id, orphan_id,
                    sponsorship_rate_id, billing_year, billing_month, is_retroactive,
                    total_amount, orphan_share, association_share, is_active, created_at
                )
                SELECT
                    id, allocation_id, sponsor_id, receipt_id, sponsorship_id, orphan_id,
                    sponsorship_rate_id, billing_year, billing_month, is_retroactive,
                    total_amount, orphan_share, association_share, is_active, created_at
                FROM receipt_items
            SQL);

            $c->statement('DROP TABLE receipt_items');
            $c->statement('ALTER TABLE receipt_items_old RENAME TO receipt_items');

            $c->statement('CREATE UNIQUE INDEX receipt_items_unique_active_collection ON receipt_items (orphan_id, billing_year, billing_month, active_collection_key)');
            $c->statement('CREATE INDEX receipt_items_allocation_id_index ON receipt_items (allocation_id)');
            $c->statement('CREATE INDEX receipt_items_sponsor_id_index ON receipt_items (sponsor_id)');
            $c->statement('CREATE INDEX receipt_items_receipt_id_index ON receipt_items (receipt_id)');
            $c->statement('CREATE INDEX receipt_items_sponsorship_id_index ON receipt_items (sponsorship_id)');
            $c->statement('CREATE INDEX receipt_items_orphan_period_active_idx ON receipt_items (orphan_id, billing_year, billing_month, is_active)');

            $this->createSqliteTriggers($c, false);
        });
    }

    private function createSqliteTriggers(ConnectionInterface $c, bool $withLineKind): void
    {
        $c->unprepared(<<<'SQL'
            CREATE TRIGGER receipt_items_billing_month_insert
            BEFORE INSERT ON receipt_items
            WHEN NEW.billing_month < 1 OR NEW.billing_month > 12
            BEGIN
                SELECT RAISE(ABORT, 'CHECK constraint failed: billing_month must be between 1 and 12');
            END;
        SQL);

        $c->unprepared(<<<'SQL'
            CREATE TRIGGER receipt_items_billing_month_update
            BEFORE UPDATE ON receipt_items
            WHEN NEW.billing_month < 1 OR NEW.billing_month > 12
            BEGIN
                SELECT RAISE(ABORT, 'CHECK constraint failed: billing_month must be between 1 and 12');
            END;
        SQL);

        if ($withLineKind) {
            $c->unprepared(<<<'SQL'
                CREATE TRIGGER receipt_items_ownership_amounts_insert
                BEFORE INSERT ON receipt_items
                WHEN NOT ((NEW.receipt_id IS NULL AND NEW.allocation_id IS NOT NULL) OR (NEW.receipt_id IS NOT NULL AND NEW.allocation_id IS NULL))
                    OR (NEW.allocation_id IS NOT NULL AND NEW.sponsor_id IS NULL)
                    OR NEW.total_amount <= 0
                    OR NEW.orphan_share < 0
                    OR NEW.association_share < 0
                    OR ROUND(NEW.total_amount, 2) <> ROUND(NEW.orphan_share + NEW.association_share, 2)
                    OR NEW.line_kind NOT IN ('base', 'top_up')
                    OR (NEW.line_kind = 'top_up' AND NEW.base_item_id IS NULL)
                    OR (NEW.line_kind = 'base' AND NEW.base_item_id IS NOT NULL)
                    OR (NEW.base_item_id IS NOT NULL AND NEW.base_item_id = NEW.id)
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: receipt_items ownership, amounts, or line_kind violated');
                END;
            SQL);

            $c->unprepared(<<<'SQL'
                CREATE TRIGGER receipt_items_ownership_amounts_update
                BEFORE UPDATE ON receipt_items
                WHEN NOT ((NEW.receipt_id IS NULL AND NEW.allocation_id IS NOT NULL) OR (NEW.receipt_id IS NOT NULL AND NEW.allocation_id IS NULL))
                    OR (NEW.allocation_id IS NOT NULL AND NEW.sponsor_id IS NULL)
                    OR NEW.total_amount <= 0
                    OR NEW.orphan_share < 0
                    OR NEW.association_share < 0
                    OR ROUND(NEW.total_amount, 2) <> ROUND(NEW.orphan_share + NEW.association_share, 2)
                    OR NEW.line_kind NOT IN ('base', 'top_up')
                    OR (NEW.line_kind = 'top_up' AND NEW.base_item_id IS NULL)
                    OR (NEW.line_kind = 'base' AND NEW.base_item_id IS NOT NULL)
                    OR (NEW.base_item_id IS NOT NULL AND NEW.base_item_id = NEW.id)
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: receipt_items ownership, amounts, or line_kind violated');
                END;
            SQL);

            return;
        }

        $c->unprepared(<<<'SQL'
            CREATE TRIGGER receipt_items_ownership_amounts_insert
            BEFORE INSERT ON receipt_items
            WHEN NOT ((NEW.receipt_id IS NULL AND NEW.allocation_id IS NOT NULL) OR (NEW.receipt_id IS NOT NULL AND NEW.allocation_id IS NULL))
                OR (NEW.allocation_id IS NOT NULL AND NEW.sponsor_id IS NULL)
                OR NEW.total_amount <= 0
                OR NEW.orphan_share < 0
                OR NEW.association_share < 0
                OR ROUND(NEW.total_amount, 2) <> ROUND(NEW.orphan_share + NEW.association_share, 2)
            BEGIN
                SELECT RAISE(ABORT, 'CHECK constraint failed: receipt_items XOR parent, sponsor_id, or exact sum violated');
            END;
        SQL);

        $c->unprepared(<<<'SQL'
            CREATE TRIGGER receipt_items_ownership_amounts_update
            BEFORE UPDATE ON receipt_items
            WHEN NOT ((NEW.receipt_id IS NULL AND NEW.allocation_id IS NOT NULL) OR (NEW.receipt_id IS NOT NULL AND NEW.allocation_id IS NULL))
                OR (NEW.allocation_id IS NOT NULL AND NEW.sponsor_id IS NULL)
                OR NEW.total_amount <= 0
                OR NEW.orphan_share < 0
                OR NEW.association_share < 0
                OR ROUND(NEW.total_amount, 2) <> ROUND(NEW.orphan_share + NEW.association_share, 2)
            BEGIN
                SELECT RAISE(ABORT, 'CHECK constraint failed: receipt_items XOR parent, sponsor_id, or exact sum violated');
            END;
        SQL);
    }

    private function runSqliteRebuild(ConnectionInterface $conn, callable $callback): void
    {
        if ($conn->transactionLevel() !== 0) {
            throw new RuntimeException('SQLite rebuild migration cannot run inside an active transaction.');
        }

        $conn->statement('PRAGMA foreign_keys = OFF');
        $fkState = $conn->selectOne('PRAGMA foreign_keys');
        if ((int) ($fkState->foreign_keys ?? 1) !== 0) {
            throw new RuntimeException('Failed to disable SQLite foreign_keys before rebuild.');
        }

        try {
            $conn->transaction(fn () => $callback($conn));
        } finally {
            $conn->statement('PRAGMA foreign_keys = ON');
            $restored = $conn->selectOne('PRAGMA foreign_keys');
            if ((int) ($restored->foreign_keys ?? 0) !== 1) {
                throw new RuntimeException('Failed to restore SQLite foreign_keys = ON after rebuild.');
            }
        }

        $violations = $conn->select('PRAGMA foreign_key_check');
        if ($violations !== []) {
            throw new RuntimeException('SQLite PRAGMA foreign_key_check reported violations after receipt_items AM2-S1 rebuild: '.json_encode($violations));
        }
    }
};
