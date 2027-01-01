<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 04 S1: Add nullable UNIQUE index on disbursements.reversed_disbursement_id
 * to prevent concurrent double reversals while permitting multiple NULL values.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('disbursements', function (Blueprint $table) {
            $table->unique('reversed_disbursement_id', 'disbursements_reversed_disbursement_id_unique');
        });
    }

    public function down(): void
    {
        $conn = DB::connection($this->getConnection());

        if ($conn->getDriverName() === 'sqlite') {
            Schema::table('disbursements', function (Blueprint $table) {
                $table->dropUnique('disbursements_reversed_disbursement_id_unique');
            });

            return;
        }

        // MariaDB error 1553: restore a supporting non-unique index for the existing FK before dropping the unique index.
        $hasSupportingIndex = collect($conn->select('SHOW INDEX FROM disbursements WHERE Column_name = ?', ['reversed_disbursement_id']))
            ->contains(fn ($row) => $row->Key_name !== 'disbursements_reversed_disbursement_id_unique');

        if (! $hasSupportingIndex) {
            Schema::table('disbursements', function (Blueprint $table) {
                $table->index('reversed_disbursement_id', 'disbursements_reversed_disbursement_id_foreign');
            });
        }

        Schema::table('disbursements', function (Blueprint $table) {
            $table->dropUnique('disbursements_reversed_disbursement_id_unique');
        });
    }
};
