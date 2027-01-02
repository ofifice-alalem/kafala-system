<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 06 S1: Minimal forward hardening on in_kind_aid_disbursements.
 *
 * - CHECK (quantity > 0) (MariaDB CHECK / SQLite triggers).
 * - Lookup indexes (family_id, disbursement_date) and (orphan_id, disbursement_date).
 */
return new class extends Migration
{
    public function up(): void
    {
        $conn = DB::connection($this->getConnection());
        $driver = $conn->getDriverName();

        Schema::connection($this->getConnection())->table('in_kind_aid_disbursements', function (Blueprint $table) {
            $table->index(['family_id', 'disbursement_date'], 'in_kind_aid_family_date_idx');
            $table->index(['orphan_id', 'disbursement_date'], 'in_kind_aid_orphan_date_idx');
        });

        if ($driver === 'sqlite') {
            $conn->unprepared(<<<'SQL'
                CREATE TRIGGER in_kind_aid_quantity_positive_insert
                BEFORE INSERT ON in_kind_aid_disbursements
                WHEN NEW.quantity <= 0
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: quantity must be greater than zero');
                END;
            SQL);
            $conn->unprepared(<<<'SQL'
                CREATE TRIGGER in_kind_aid_quantity_positive_update
                BEFORE UPDATE ON in_kind_aid_disbursements
                WHEN NEW.quantity <= 0
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: quantity must be greater than zero');
                END;
            SQL);
        } else {
            $conn->statement('ALTER TABLE in_kind_aid_disbursements ADD CONSTRAINT chk_in_kind_aid_quantity_positive CHECK (quantity > 0)');
        }
    }

    public function down(): void
    {
        $conn = DB::connection($this->getConnection());
        $driver = $conn->getDriverName();

        if ($driver === 'sqlite') {
            $conn->unprepared('DROP TRIGGER IF EXISTS in_kind_aid_quantity_positive_update');
            $conn->unprepared('DROP TRIGGER IF EXISTS in_kind_aid_quantity_positive_insert');
        } else {
            $conn->statement('ALTER TABLE in_kind_aid_disbursements DROP CONSTRAINT IF EXISTS chk_in_kind_aid_quantity_positive');

            foreach ([
                'family_id' => ['in_kind_aid_family_date_idx', 'in_kind_aid_disbursements_family_id_foreign'],
                'orphan_id' => ['in_kind_aid_orphan_date_idx', 'in_kind_aid_disbursements_orphan_id_foreign'],
            ] as $column => [$compositeIdx, $fallbackIdx]) {
                $hasOther = collect($conn->select('SHOW INDEX FROM in_kind_aid_disbursements WHERE Column_name = ? AND Seq_in_index = 1', [$column]))
                    ->contains(fn ($row) => $row->Key_name !== $compositeIdx);

                if (! $hasOther) {
                    Schema::connection($this->getConnection())->table('in_kind_aid_disbursements', function (Blueprint $table) use ($column, $fallbackIdx) {
                        $table->index($column, $fallbackIdx);
                    });
                }
            }
        }

        Schema::connection($this->getConnection())->table('in_kind_aid_disbursements', function (Blueprint $table) {
            $table->dropIndex('in_kind_aid_orphan_date_idx');
            $table->dropIndex('in_kind_aid_family_date_idx');
        });
    }
};
