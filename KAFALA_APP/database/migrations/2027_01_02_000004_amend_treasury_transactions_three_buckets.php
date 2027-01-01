<?php

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    private const NEW_TRANSACTION_TYPES = [
        'deposit',
        'deposit_reversal',
        'allocation_transfer',
        'allocation_reversal',
        'sponsor_refund',
        'sponsor_donation',
    ];

    public function up(): void
    {
        $conn = DB::connection($this->getConnection());

        if ($conn->getDriverName() === 'sqlite') {
            $this->upSqlite($conn);

            return;
        }

        $conn->statement("ALTER TABLE treasury_transactions MODIFY fund_bucket ENUM('sponsor_unallocated', 'orphan_restricted', 'association_general') NOT NULL");
        $conn->statement("ALTER TABLE treasury_transactions MODIFY transaction_type ENUM('deposit', 'deposit_reversal', 'allocation_transfer', 'allocation_reversal', 'sponsor_refund', 'sponsor_donation', 'receipt', 'receipt_reversal', 'disbursement', 'disbursement_reversal', 'expense', 'expense_reversal', 'surplus_transfer', 'adjustment') NOT NULL");
        $conn->statement('ALTER TABLE treasury_transactions MODIFY payment_method_id BIGINT UNSIGNED NULL');

        Schema::connection($this->getConnection())->table('treasury_transactions', function (Blueprint $table) {
            $table->boolean('is_internal_transfer')->default(false)->after('transaction_type');
            $table->char('transfer_group_id', 36)->nullable()->after('is_internal_transfer');
            $table->char('reversed_transfer_group_id', 36)->nullable()->after('transfer_group_id');

            $table->unique(
                ['transaction_type', 'fund_bucket', 'direction', 'reference_type', 'reference_id'],
                'treasury_unique_leg_per_event',
            );
            $table->index('transfer_group_id', 'treasury_transfer_group_idx');
            $table->index('reversed_transfer_group_id', 'treasury_reversed_transfer_group_idx');
            $table->index(
                ['is_internal_transfer', 'fund_bucket', 'transaction_date'],
                'treasury_internal_bucket_date_idx',
            );
        });

        $conn->statement('ALTER TABLE treasury_transactions ADD CONSTRAINT chk_treasury_amount_positive CHECK (amount > 0)');
        $conn->statement('ALTER TABLE treasury_transactions ADD CONSTRAINT chk_treasury_transfer_group_pair CHECK ((is_internal_transfer = 0 AND transfer_group_id IS NULL) OR (is_internal_transfer = 1 AND transfer_group_id IS NOT NULL))');
        $conn->statement('ALTER TABLE treasury_transactions ADD CONSTRAINT chk_treasury_payment_method_pair CHECK ((is_internal_transfer = 1 AND payment_method_id IS NULL) OR (is_internal_transfer = 0 AND payment_method_id IS NOT NULL))');
    }

    public function down(): void
    {
        $conn = DB::connection($this->getConnection());

        $hasPhase03Rows = $conn->table('treasury_transactions')
            ->where('fund_bucket', 'sponsor_unallocated')
            ->orWhereIn('transaction_type', self::NEW_TRANSACTION_TYPES)
            ->orWhereNull('payment_method_id')
            ->orWhere('is_internal_transfer', 1)
            ->orWhereNotNull('transfer_group_id')
            ->orWhereNotNull('reversed_transfer_group_id')
            ->exists();

        if ($hasPhase03Rows) {
            throw new RuntimeException('Cannot roll back treasury_transactions amendment: Phase 03 treasury records or transfer-group references exist.');
        }

        if ($conn->getDriverName() === 'sqlite') {
            $this->downSqlite($conn);

            return;
        }

        $conn->statement('ALTER TABLE treasury_transactions DROP CONSTRAINT chk_treasury_payment_method_pair');
        $conn->statement('ALTER TABLE treasury_transactions DROP CONSTRAINT chk_treasury_transfer_group_pair');
        $conn->statement('ALTER TABLE treasury_transactions DROP CONSTRAINT chk_treasury_amount_positive');

        Schema::connection($this->getConnection())->table('treasury_transactions', function (Blueprint $table) {
            $table->dropUnique('treasury_unique_leg_per_event');
            $table->dropIndex('treasury_internal_bucket_date_idx');
            $table->dropIndex('treasury_reversed_transfer_group_idx');
            $table->dropIndex('treasury_transfer_group_idx');
            $table->dropColumn(['reversed_transfer_group_id', 'transfer_group_id', 'is_internal_transfer']);
        });

        $conn->statement('ALTER TABLE treasury_transactions MODIFY payment_method_id BIGINT UNSIGNED NOT NULL');
        $conn->statement("ALTER TABLE treasury_transactions MODIFY transaction_type ENUM('receipt', 'receipt_reversal', 'disbursement', 'disbursement_reversal', 'expense', 'expense_reversal', 'surplus_transfer', 'adjustment') NOT NULL");
        $conn->statement("ALTER TABLE treasury_transactions MODIFY fund_bucket ENUM('orphan_restricted', 'association_general') NOT NULL");
    }

    private function upSqlite(ConnectionInterface $conn): void
    {
        $this->runSqliteRebuild($conn, function (ConnectionInterface $c): void {
            $c->statement(<<<'SQL'
                CREATE TABLE treasury_transactions_new (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    direction VARCHAR NOT NULL CHECK (direction IN ('in', 'out')),
                    fund_bucket VARCHAR NOT NULL CHECK (fund_bucket IN ('sponsor_unallocated', 'orphan_restricted', 'association_general')),
                    transaction_type VARCHAR NOT NULL CHECK (transaction_type IN (
                        'deposit', 'deposit_reversal', 'allocation_transfer', 'allocation_reversal',
                        'sponsor_refund', 'sponsor_donation', 'receipt', 'receipt_reversal',
                        'disbursement', 'disbursement_reversal', 'expense', 'expense_reversal',
                        'surplus_transfer', 'adjustment'
                    )),
                    is_internal_transfer TINYINT(1) NOT NULL DEFAULT 0,
                    transfer_group_id CHAR(36) NULL,
                    reversed_transfer_group_id CHAR(36) NULL,
                    reference_type VARCHAR(60) NOT NULL,
                    reference_id INTEGER NOT NULL,
                    payment_method_id INTEGER NULL,
                    amount NUMERIC(12,2) NOT NULL,
                    transaction_date DATE NOT NULL,
                    billing_year INTEGER NULL,
                    billing_month INTEGER NULL,
                    created_by INTEGER NOT NULL,
                    notes TEXT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id) ON DELETE RESTRICT,
                    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
                )
            SQL);

            $c->statement(<<<'SQL'
                INSERT INTO treasury_transactions_new (
                    id, direction, fund_bucket, transaction_type, is_internal_transfer,
                    transfer_group_id, reversed_transfer_group_id, reference_type, reference_id,
                    payment_method_id, amount, transaction_date, billing_year, billing_month,
                    created_by, notes, created_at
                )
                SELECT
                    id, direction, fund_bucket, transaction_type, 0,
                    NULL, NULL, reference_type, reference_id,
                    payment_method_id, amount, transaction_date, billing_year, billing_month,
                    created_by, notes, created_at
                FROM treasury_transactions
            SQL);

            $c->statement('DROP TABLE treasury_transactions');
            $c->statement('ALTER TABLE treasury_transactions_new RENAME TO treasury_transactions');

            $c->statement('CREATE UNIQUE INDEX treasury_unique_leg_per_event ON treasury_transactions (transaction_type, fund_bucket, direction, reference_type, reference_id)');
            $c->statement('CREATE INDEX treasury_transfer_group_idx ON treasury_transactions (transfer_group_id)');
            $c->statement('CREATE INDEX treasury_reversed_transfer_group_idx ON treasury_transactions (reversed_transfer_group_id)');
            $c->statement('CREATE INDEX treasury_reference_idx ON treasury_transactions (reference_type, reference_id)');
            $c->statement('CREATE INDEX treasury_bucket_date_idx ON treasury_transactions (fund_bucket, transaction_date)');
            $c->statement('CREATE INDEX treasury_internal_bucket_date_idx ON treasury_transactions (is_internal_transfer, fund_bucket, transaction_date)');

            $c->unprepared(<<<'SQL'
                CREATE TRIGGER treasury_transactions_integrity_insert
                BEFORE INSERT ON treasury_transactions
                WHEN NEW.amount <= 0
                    OR NOT ((NEW.is_internal_transfer = 0 AND NEW.transfer_group_id IS NULL) OR (NEW.is_internal_transfer = 1 AND NEW.transfer_group_id IS NOT NULL))
                    OR NOT ((NEW.is_internal_transfer = 1 AND NEW.payment_method_id IS NULL) OR (NEW.is_internal_transfer = 0 AND NEW.payment_method_id IS NOT NULL))
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: treasury_transactions amount > 0, transfer_group_id, or payment_method_id pair violated');
                END;
            SQL);

            $c->unprepared(<<<'SQL'
                CREATE TRIGGER treasury_transactions_integrity_update
                BEFORE UPDATE ON treasury_transactions
                WHEN NEW.amount <= 0
                    OR NOT ((NEW.is_internal_transfer = 0 AND NEW.transfer_group_id IS NULL) OR (NEW.is_internal_transfer = 1 AND NEW.transfer_group_id IS NOT NULL))
                    OR NOT ((NEW.is_internal_transfer = 1 AND NEW.payment_method_id IS NULL) OR (NEW.is_internal_transfer = 0 AND NEW.payment_method_id IS NOT NULL))
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: treasury_transactions amount > 0, transfer_group_id, or payment_method_id pair violated');
                END;
            SQL);
        });
    }

    private function downSqlite(ConnectionInterface $conn): void
    {
        $this->runSqliteRebuild($conn, function (ConnectionInterface $c): void {
            $c->statement(<<<'SQL'
                CREATE TABLE treasury_transactions_old (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    direction VARCHAR NOT NULL CHECK (direction IN ('in', 'out')),
                    fund_bucket VARCHAR NOT NULL CHECK (fund_bucket IN ('orphan_restricted', 'association_general')),
                    transaction_type VARCHAR NOT NULL CHECK (transaction_type IN (
                        'receipt', 'receipt_reversal', 'disbursement', 'disbursement_reversal',
                        'expense', 'expense_reversal', 'surplus_transfer', 'adjustment'
                    )),
                    reference_type VARCHAR(60) NOT NULL,
                    reference_id INTEGER NOT NULL,
                    payment_method_id INTEGER NOT NULL,
                    amount NUMERIC(12,2) NOT NULL,
                    transaction_date DATE NOT NULL,
                    billing_year INTEGER NULL,
                    billing_month INTEGER NULL,
                    created_by INTEGER NOT NULL,
                    notes TEXT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id) ON DELETE RESTRICT,
                    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
                )
            SQL);

            $c->statement(<<<'SQL'
                INSERT INTO treasury_transactions_old (
                    id, direction, fund_bucket, transaction_type, reference_type, reference_id,
                    payment_method_id, amount, transaction_date, billing_year, billing_month,
                    created_by, notes, created_at
                )
                SELECT
                    id, direction, fund_bucket, transaction_type, reference_type, reference_id,
                    payment_method_id, amount, transaction_date, billing_year, billing_month,
                    created_by, notes, created_at
                FROM treasury_transactions
            SQL);

            $c->statement('DROP TABLE treasury_transactions');
            $c->statement('ALTER TABLE treasury_transactions_old RENAME TO treasury_transactions');

            $c->statement('CREATE INDEX treasury_reference_idx ON treasury_transactions (reference_type, reference_id)');
            $c->statement('CREATE INDEX treasury_bucket_date_idx ON treasury_transactions (fund_bucket, transaction_date)');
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
            throw new RuntimeException('SQLite PRAGMA foreign_key_check reported violations after treasury_transactions rebuild: '.json_encode($violations));
        }
    }
};
