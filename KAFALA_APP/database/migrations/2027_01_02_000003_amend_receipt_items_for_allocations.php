<?php

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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

        $conn->statement('ALTER TABLE receipt_items MODIFY receipt_id BIGINT UNSIGNED NULL');

        Schema::connection($this->getConnection())->table('receipt_items', function (Blueprint $table) {
            $table->foreignId('allocation_id')->nullable()->after('id')->constrained('sponsorship_allocations')->restrictOnDelete();
            $table->foreignId('sponsor_id')->nullable()->after('allocation_id')->constrained('sponsors')->restrictOnDelete();
            $table->index('allocation_id', 'receipt_items_allocation_id_index');
            $table->index('sponsor_id', 'receipt_items_sponsor_id_index');
        });

        $conn->statement('ALTER TABLE receipt_items ADD CONSTRAINT chk_receipt_items_exclusive_parent CHECK ((receipt_id IS NULL AND allocation_id IS NOT NULL) OR (receipt_id IS NOT NULL AND allocation_id IS NULL))');
        $conn->statement('ALTER TABLE receipt_items ADD CONSTRAINT chk_receipt_items_allocation_sponsor CHECK (allocation_id IS NULL OR sponsor_id IS NOT NULL)');
        $conn->statement('ALTER TABLE receipt_items ADD CONSTRAINT chk_receipt_items_amounts_sum CHECK (total_amount > 0 AND orphan_share >= 0 AND association_share >= 0 AND total_amount = orphan_share + association_share)');
    }

    public function down(): void
    {
        $conn = DB::connection($this->getConnection());

        $hasAllocationRows = $conn->table('receipt_items')
            ->whereNull('receipt_id')
            ->orWhereNotNull('allocation_id')
            ->orWhereNotNull('sponsor_id')
            ->exists();

        if ($hasAllocationRows) {
            throw new RuntimeException('Cannot roll back receipt_items amendment: allocation-owned or sponsor-linked receipt_items exist.');
        }

        if ($conn->getDriverName() === 'sqlite') {
            $this->downSqlite($conn);

            return;
        }

        $conn->statement('ALTER TABLE receipt_items DROP CONSTRAINT chk_receipt_items_amounts_sum');
        $conn->statement('ALTER TABLE receipt_items DROP CONSTRAINT chk_receipt_items_allocation_sponsor');
        $conn->statement('ALTER TABLE receipt_items DROP CONSTRAINT chk_receipt_items_exclusive_parent');

        Schema::connection($this->getConnection())->table('receipt_items', function (Blueprint $table) {
            $table->dropForeign(['sponsor_id']);
            $table->dropForeign(['allocation_id']);
            $table->dropIndex('receipt_items_sponsor_id_index');
            $table->dropIndex('receipt_items_allocation_id_index');
            $table->dropColumn(['sponsor_id', 'allocation_id']);
        });

        $conn->statement('ALTER TABLE receipt_items MODIFY receipt_id BIGINT UNSIGNED NOT NULL');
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

            // Explicit non-generated column list (excludes generated active_collection_key).
            $c->statement(<<<'SQL'
                INSERT INTO receipt_items_new (
                    id, allocation_id, sponsor_id, receipt_id, sponsorship_id, orphan_id,
                    sponsorship_rate_id, billing_year, billing_month, is_retroactive,
                    total_amount, orphan_share, association_share, is_active, created_at
                )
                SELECT
                    id, NULL, NULL, receipt_id, sponsorship_id, orphan_id,
                    sponsorship_rate_id, billing_year, billing_month, is_retroactive,
                    total_amount, orphan_share, association_share, is_active, created_at
                FROM receipt_items
            SQL);

            $c->statement('DROP TABLE receipt_items');
            $c->statement('ALTER TABLE receipt_items_new RENAME TO receipt_items');

            $c->statement('CREATE UNIQUE INDEX receipt_items_unique_active_collection ON receipt_items (orphan_id, billing_year, billing_month, active_collection_key)');
            $c->statement('CREATE INDEX receipt_items_allocation_id_index ON receipt_items (allocation_id)');
            $c->statement('CREATE INDEX receipt_items_sponsor_id_index ON receipt_items (sponsor_id)');
            $c->statement('CREATE INDEX receipt_items_receipt_id_index ON receipt_items (receipt_id)');
            $c->statement('CREATE INDEX receipt_items_sponsorship_id_index ON receipt_items (sponsorship_id)');
            $c->statement('CREATE INDEX receipt_items_orphan_period_active_idx ON receipt_items (orphan_id, billing_year, billing_month, is_active)');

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
        });
    }

    private function downSqlite(ConnectionInterface $conn): void
    {
        $this->runSqliteRebuild($conn, function (ConnectionInterface $c): void {
            $c->statement(<<<'SQL'
                CREATE TABLE receipt_items_old (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    receipt_id INTEGER NOT NULL,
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
                    FOREIGN KEY (receipt_id) REFERENCES receipts(id) ON DELETE RESTRICT,
                    FOREIGN KEY (sponsorship_id) REFERENCES sponsorships(id) ON DELETE RESTRICT,
                    FOREIGN KEY (orphan_id) REFERENCES orphans(id) ON DELETE RESTRICT,
                    FOREIGN KEY (sponsorship_rate_id) REFERENCES sponsorship_rates(id) ON DELETE RESTRICT
                )
            SQL);

            // Explicit non-generated column list (excludes generated active_collection_key).
            $c->statement(<<<'SQL'
                INSERT INTO receipt_items_old (
                    id, receipt_id, sponsorship_id, orphan_id, sponsorship_rate_id,
                    billing_year, billing_month, is_retroactive, total_amount,
                    orphan_share, association_share, is_active, created_at
                )
                SELECT
                    id, receipt_id, sponsorship_id, orphan_id, sponsorship_rate_id,
                    billing_year, billing_month, is_retroactive, total_amount,
                    orphan_share, association_share, is_active, created_at
                FROM receipt_items
            SQL);

            $c->statement('DROP TABLE receipt_items');
            $c->statement('ALTER TABLE receipt_items_old RENAME TO receipt_items');

            $c->statement('CREATE UNIQUE INDEX receipt_items_unique_active_collection ON receipt_items (orphan_id, billing_year, billing_month, active_collection_key)');
            $c->statement('CREATE INDEX receipt_items_receipt_id_index ON receipt_items (receipt_id)');
            $c->statement('CREATE INDEX receipt_items_sponsorship_id_index ON receipt_items (sponsorship_id)');
            $c->statement('CREATE INDEX receipt_items_orphan_period_active_idx ON receipt_items (orphan_id, billing_year, billing_month, is_active)');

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
        });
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
            throw new RuntimeException('SQLite PRAGMA foreign_key_check reported violations after receipt_items rebuild: '.json_encode($violations));
        }
    }
};
