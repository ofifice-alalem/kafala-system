<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', function (Blueprint $table) {
            $table->enum('orphan_type', ['father_deceased', 'both_parents_deceased'])
                ->default('father_deceased')
                ->after('mother_status')
                ->index();
        });

        Schema::table('orphans', function (Blueprint $table) {
            $table->dropIndex(['orphan_type']);
            $table->dropColumn('orphan_type');
        });
    }

    public function down(): void
    {
        Schema::table('orphans', function (Blueprint $table) {
            $table->enum('orphan_type', ['father_deceased', 'both_parents_deceased'])
                ->default('father_deceased')
                ->after('birth_date')
                ->index();
        });

        Schema::table('families', function (Blueprint $table) {
            $table->dropIndex(['orphan_type']);
            $table->dropColumn('orphan_type');
        });
    }
};
