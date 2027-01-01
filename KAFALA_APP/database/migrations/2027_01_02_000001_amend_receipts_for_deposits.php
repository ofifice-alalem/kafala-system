<?php

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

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

        $conn->statement('ALTER TABLE receipts MODIFY orphan_share_total DECIMAL(12,2) NULL DEFAULT NULL, MODIFY association_share_total DECIMAL(12,2) NULL DEFAULT NULL');
        $conn->statement('ALTER TABLE receipts ADD CONSTRAINT receipts_reversed_receipt_unique UNIQUE (reversed_receipt_id)');
        $conn->statement('ALTER TABLE receipts ADD CONSTRAINT chk_receipts_total_amount_positive CHECK (total_amount > 0)');

        // MariaDB forbids referencing AUTO_INCREMENT columns (id) inside CHECK constraints (error 1901);
        // enforce no-self-reversal via BEFORE INSERT / BEFORE UPDATE triggers.
        $conn->unprepared(<<<'SQL'
            CREATE TRIGGER receipts_no_self_reversal_insert
            BEFORE INSERT ON receipts
            FOR EACH ROW
            BEGIN
                IF NEW.reversed_receipt_id IS NOT NULL AND NEW.id IS NOT NULL AND NEW.reversed_receipt_id = NEW.id THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'CHECK constraint failed: reversed_receipt_id cannot equal id';
                END IF;
            END
        SQL);

        $conn->unprepared(<<<'SQL'
            CREATE TRIGGER receipts_no_self_reversal_update
            BEFORE UPDATE ON receipts
            FOR EACH ROW
            BEGIN
                IF NEW.reversed_receipt_id IS NOT NULL AND NEW.reversed_receipt_id = NEW.id THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'CHECK constraint failed: reversed_receipt_id cannot equal id';
                END IF;
            END
        SQL);
    }

    public function down(): void
    {
        $conn = DB::connection($this->getConnection());

        $hasNullShares = $conn->table('receipts')
            ->whereNull('orphan_share_total')
            ->orWhereNull('association_share_total')
            ->exists();

        if ($hasNullShares) {
            throw new RuntimeException('Cannot roll back receipts amendment: populated deposit receipts exist with NULL orphan_share_total or association_share_total.');
        }

        if ($conn->getDriverName() === 'sqlite') {
            $this->downSqlite($conn);

            return;
        }

        $conn->unprepared('DROP TRIGGER IF EXISTS receipts_no_self_reversal_update');
        $conn->unprepared('DROP TRIGGER IF EXISTS receipts_no_self_reversal_insert');
        $conn->statement('ALTER TABLE receipts DROP CONSTRAINT chk_receipts_total_amount_positive');

        $hasFkIndex = $conn->select("SHOW INDEX FROM receipts WHERE Key_name = 'receipts_reversed_receipt_id_foreign'") !== [];
        if ($hasFkIndex) {
            $conn->statement('ALTER TABLE receipts DROP INDEX receipts_reversed_receipt_unique');
        } else {
            $conn->statement('ALTER TABLE receipts ADD INDEX receipts_reversed_receipt_id_foreign (reversed_receipt_id), DROP INDEX receipts_reversed_receipt_unique');
        }

        $conn->statement('ALTER TABLE receipts MODIFY orphan_share_total DECIMAL(12,2) NOT NULL, MODIFY association_share_total DECIMAL(12,2) NOT NULL');
    }

    private function upSqlite(ConnectionInterface $conn): void
    {
        $this->runSqliteRebuild($conn, function (ConnectionInterface $c): void {
            $c->statement(<<<'SQL'
                CREATE TABLE receipts_new (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    receipt_number VARCHAR(50) NOT NULL,
                    sponsor_id INTEGER NOT NULL,
                    payment_method_id INTEGER NOT NULL,
                    payment_date DATE NOT NULL,
                    total_amount NUMERIC(12,2) NOT NULL,
                    orphan_share_total NUMERIC(12,2) NULL DEFAULT NULL,
                    association_share_total NUMERIC(12,2) NULL DEFAULT NULL,
                    status VARCHAR NOT NULL DEFAULT 'posted' CHECK (status IN ('posted', 'reversed')),
                    reversed_receipt_id INTEGER NULL,
                    reversal_reason TEXT NULL,
                    created_by INTEGER NOT NULL,
                    notes TEXT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (sponsor_id) REFERENCES sponsors(id) ON DELETE RESTRICT,
                    FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id) ON DELETE RESTRICT,
                    FOREIGN KEY (reversed_receipt_id) REFERENCES receipts(id) ON DELETE RESTRICT,
                    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
                )
            SQL);

            $c->statement(<<<'SQL'
                INSERT INTO receipts_new (
                    id, receipt_number, sponsor_id, payment_method_id, payment_date,
                    total_amount, orphan_share_total, association_share_total, status,
                    reversed_receipt_id, reversal_reason, created_by, notes, created_at
                )
                SELECT
                    id, receipt_number, sponsor_id, payment_method_id, payment_date,
                    total_amount, orphan_share_total, association_share_total, status,
                    reversed_receipt_id, reversal_reason, created_by, notes, created_at
                FROM receipts
            SQL);

            $c->statement('DROP TABLE receipts');
            $c->statement('ALTER TABLE receipts_new RENAME TO receipts');

            $c->statement('CREATE UNIQUE INDEX receipts_receipt_number_unique ON receipts (receipt_number)');
            $c->statement('CREATE UNIQUE INDEX receipts_reversed_receipt_unique ON receipts (reversed_receipt_id)');

            $c->unprepared(<<<'SQL'
                CREATE TRIGGER receipts_integrity_insert
                BEFORE INSERT ON receipts
                WHEN NEW.total_amount <= 0
                    OR (NEW.reversed_receipt_id IS NOT NULL AND NEW.id IS NOT NULL AND NEW.reversed_receipt_id = NEW.id)
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: receipts total_amount must be > 0 and reversed_receipt_id <> id');
                END;
            SQL);

            $c->unprepared(<<<'SQL'
                CREATE TRIGGER receipts_integrity_update
                BEFORE UPDATE ON receipts
                WHEN NEW.total_amount <= 0
                    OR (NEW.reversed_receipt_id IS NOT NULL AND NEW.reversed_receipt_id = NEW.id)
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: receipts total_amount must be > 0 and reversed_receipt_id <> id');
                END;
            SQL);
        });
    }

    private function downSqlite(ConnectionInterface $conn): void
    {
        $this->runSqliteRebuild($conn, function (ConnectionInterface $c): void {
            $c->statement(<<<'SQL'
                CREATE TABLE receipts_old (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    receipt_number VARCHAR(50) NOT NULL,
                    sponsor_id INTEGER NOT NULL,
                    payment_method_id INTEGER NOT NULL,
                    payment_date DATE NOT NULL,
                    total_amount NUMERIC(12,2) NOT NULL,
                    orphan_share_total NUMERIC(12,2) NOT NULL,
                    association_share_total NUMERIC(12,2) NOT NULL,
                    status VARCHAR NOT NULL DEFAULT 'posted' CHECK (status IN ('posted', 'reversed')),
                    reversed_receipt_id INTEGER NULL,
                    reversal_reason TEXT NULL,
                    created_by INTEGER NOT NULL,
                    notes TEXT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (sponsor_id) REFERENCES sponsors(id) ON DELETE RESTRICT,
                    FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id) ON DELETE RESTRICT,
                    FOREIGN KEY (reversed_receipt_id) REFERENCES receipts(id) ON DELETE RESTRICT,
                    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
                )
            SQL);

            $c->statement(<<<'SQL'
                INSERT INTO receipts_old (
                    id, receipt_number, sponsor_id, payment_method_id, payment_date,
                    total_amount, orphan_share_total, association_share_total, status,
                    reversed_receipt_id, reversal_reason, created_by, notes, created_at
                )
                SELECT
                    id, receipt_number, sponsor_id, payment_method_id, payment_date,
                    total_amount, orphan_share_total, association_share_total, status,
                    reversed_receipt_id, reversal_reason, created_by, notes, created_at
                FROM receipts
            SQL);

            $c->statement('DROP TABLE receipts');
            $c->statement('ALTER TABLE receipts_old RENAME TO receipts');
            $c->statement('CREATE UNIQUE INDEX receipts_receipt_number_unique ON receipts (receipt_number)');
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
            throw new RuntimeException('SQLite PRAGMA foreign_key_check reported violations after receipts rebuild: '.json_encode($violations));
        }
    }
};
