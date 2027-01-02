<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('age_brackets', function (Blueprint $table) {
            $table->boolean('is_fallback')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('age_brackets', function (Blueprint $table) {
            $table->dropColumn('is_fallback');
        });
    }
};
