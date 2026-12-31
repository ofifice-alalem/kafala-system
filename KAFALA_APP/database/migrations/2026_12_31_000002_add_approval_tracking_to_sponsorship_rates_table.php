<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sponsorship_rates', function (Blueprint $table) {
            $table->dropForeign(['approved_by']);
        });

        Schema::table('sponsorship_rates', function (Blueprint $table) {
            $table->unsignedBigInteger('approved_by')->nullable()->change();
            $table->foreign('approved_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->after('effective_to')->constrained('users')->restrictOnDelete();
            $table->foreignId('last_modified_by')->nullable()->after('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
        });
    }

    public function down(): void
    {
        Schema::table('sponsorship_rates', function (Blueprint $table) {
            $table->dropForeign(['created_by']);
            $table->dropForeign(['last_modified_by']);
            $table->dropForeign(['approved_by']);
        });

        Schema::table('sponsorship_rates', function (Blueprint $table) {
            $table->dropColumn(['created_by', 'last_modified_by', 'approved_at']);
            $table->unsignedBigInteger('approved_by')->nullable(false)->change();
            $table->foreign('approved_by')->references('id')->on('users')->restrictOnDelete();
        });
    }
};
