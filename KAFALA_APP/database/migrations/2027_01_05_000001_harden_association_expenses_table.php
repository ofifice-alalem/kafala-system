<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 05 S1: Minimal forward hardening on association_expenses.
 *
 * - UNIQUE (reversed_expense_id) prevents duplicate concurrent reversals.
 * - CHECK (amount > 0) (MariaDB CHECK / SQLite triggers).
 * - No self-reversal (reversed_expense_id <> id) via BEFORE INSERT / UPDATE triggers
 *   on both SQLite and MariaDB (MariaDB forbids referencing AUTO_INCREMENT `id` in CHECK).
 * - Reporting index (billing_year, billing_month, expense_category_id, status).
 * - Explicitly NO unique constraint on (expense_category_id, billing_year, billing_month) per BR-21.
 */
return new class extends Migration
{
    public function up(): void
    {
        $conn = DB::connection($this->getConnection());
        $driver = $conn->getDriverName();

        Schema::connection($this->getConnection())->table('association_expenses', function (Blueprint $table) {
            $table->unique('reversed_expense_id', 'association_expenses_reversed_expense_id_unique');
            $table->index(
                ['billing_year', 'billing_month', 'expense_category_id', 'status'],
                'association_expenses_report_idx',
            );
        });

        if ($driver === 'sqlite') {
            $conn->unprepared(<<<'SQL'
                CREATE TRIGGER association_expenses_amount_positive_insert
                BEFORE INSERT ON association_expenses
                WHEN NEW.amount <= 0
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: amount must be greater than zero');
                END;
            SQL);
            $conn->unprepared(<<<'SQL'
                CREATE TRIGGER association_expenses_amount_positive_update
                BEFORE UPDATE ON association_expenses
                WHEN NEW.amount <= 0
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: amount must be greater than zero');
                END;
            SQL);
            $conn->unprepared(<<<'SQL'
                CREATE TRIGGER association_expenses_no_self_reverse_insert
                BEFORE INSERT ON association_expenses
                WHEN NEW.reversed_expense_id IS NOT NULL AND NEW.reversed_expense_id = NEW.id
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: reversed_expense_id cannot equal id');
                END;
            SQL);
            $conn->unprepared(<<<'SQL'
                CREATE TRIGGER association_expenses_no_self_reverse_update
                BEFORE UPDATE ON association_expenses
                WHEN NEW.reversed_expense_id IS NOT NULL AND NEW.reversed_expense_id = NEW.id
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: reversed_expense_id cannot equal id');
                END;
            SQL);
        } else {
            $conn->statement('ALTER TABLE association_expenses ADD CONSTRAINT chk_association_expenses_amount_positive CHECK (amount > 0)');
            $conn->unprepared(<<<'SQL'
                CREATE TRIGGER association_expenses_no_self_reverse_insert
                BEFORE INSERT ON association_expenses
                FOR EACH ROW
                BEGIN
                    IF NEW.reversed_expense_id IS NOT NULL AND NEW.reversed_expense_id = NEW.id THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'reversed_expense_id cannot equal id';
                    END IF;
                END
            SQL);
            $conn->unprepared(<<<'SQL'
                CREATE TRIGGER association_expenses_no_self_reverse_update
                BEFORE UPDATE ON association_expenses
                FOR EACH ROW
                BEGIN
                    IF NEW.reversed_expense_id IS NOT NULL AND NEW.reversed_expense_id = NEW.id THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'reversed_expense_id cannot equal id';
                    END IF;
                END
            SQL);
        }
    }

    public function down(): void
    {
        $conn = DB::connection($this->getConnection());
        $driver = $conn->getDriverName();

        $conn->unprepared('DROP TRIGGER IF EXISTS association_expenses_no_self_reverse_update');
        $conn->unprepared('DROP TRIGGER IF EXISTS association_expenses_no_self_reverse_insert');

        if ($driver === 'sqlite') {
            $conn->unprepared('DROP TRIGGER IF EXISTS association_expenses_amount_positive_update');
            $conn->unprepared('DROP TRIGGER IF EXISTS association_expenses_amount_positive_insert');

            Schema::connection($this->getConnection())->table('association_expenses', function (Blueprint $table) {
                $table->dropIndex('association_expenses_report_idx');
                $table->dropUnique('association_expenses_reversed_expense_id_unique');
            });

            return;
        }

        $conn->statement('ALTER TABLE association_expenses DROP CONSTRAINT chk_association_expenses_amount_positive');

        // MariaDB error 1553: restore a supporting non-unique index for the existing FK before dropping the unique index.
        $hasSupportingIndex = collect($conn->select('SHOW INDEX FROM association_expenses WHERE Column_name = ?', ['reversed_expense_id']))
            ->contains(fn ($row) => $row->Key_name !== 'association_expenses_reversed_expense_id_unique');

        if (! $hasSupportingIndex) {
            Schema::connection($this->getConnection())->table('association_expenses', function (Blueprint $table) {
                $table->index('reversed_expense_id', 'association_expenses_reversed_expense_id_foreign');
            });
        }

        Schema::connection($this->getConnection())->table('association_expenses', function (Blueprint $table) {
            $table->dropIndex('association_expenses_report_idx');
            $table->dropUnique('association_expenses_reversed_expense_id_unique');
        });
    }
};
