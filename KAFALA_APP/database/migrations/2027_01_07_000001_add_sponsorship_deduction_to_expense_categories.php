<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->boolean('deduct_from_sponsorship')->default(false)->after('is_aggregate_salary');
            $table->decimal('sponsorship_deduction_amount', 12, 2)->nullable()->after('deduct_from_sponsorship');
        });
    }

    public function down(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->dropColumn(['deduct_from_sponsorship', 'sponsorship_deduction_amount']);
        });
    }
};
