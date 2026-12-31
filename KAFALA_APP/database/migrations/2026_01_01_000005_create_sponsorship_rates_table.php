<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sponsorship_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('age_bracket_id')->constrained('age_brackets')->restrictOnDelete();
            $table->decimal('total_amount', 12, 2);
            $table->decimal('orphan_share', 12, 2);
            $table->decimal('association_share', 12, 2);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('approved_by')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['age_bracket_id', 'effective_from', 'effective_to'], 'sponsorship_rates_bracket_dates_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sponsorship_rates');
    }
};
