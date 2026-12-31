<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sponsorship_rate_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sponsorship_rate_id')->constrained('sponsorship_rates')->cascadeOnDelete();
            $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['sponsorship_rate_id', 'expense_category_id'], 'rate_items_rate_category_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sponsorship_rate_items');
    }
};
