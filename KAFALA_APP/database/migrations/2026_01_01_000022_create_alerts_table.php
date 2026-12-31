<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->enum('alert_type', ['age_transition', 'sponsorship_end', 'overdue_payment', 'budget_overrun']);
            $table->foreignId('orphan_id')->nullable()->constrained('orphans')->restrictOnDelete();
            $table->foreignId('sponsorship_id')->nullable()->constrained('sponsorships')->restrictOnDelete();
            $table->foreignId('expense_category_id')->nullable()->constrained('expense_categories')->restrictOnDelete();
            $table->string('title', 180);
            $table->text('message');
            $table->date('due_date')->nullable();
            $table->enum('status', ['open', 'acknowledged', 'resolved'])->default('open');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
