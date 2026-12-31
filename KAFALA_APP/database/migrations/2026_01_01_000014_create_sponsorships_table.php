<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sponsorships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orphan_id')->constrained('orphans')->restrictOnDelete();
            $table->foreignId('sponsor_id')->constrained('sponsors')->restrictOnDelete();
            $table->foreignId('age_bracket_id')->constrained('age_brackets')->restrictOnDelete();
            $table->foreignId('sponsorship_rate_id')->constrained('sponsorship_rates')->restrictOnDelete();
            $table->enum('sponsorship_type', ['private', 'general'])->default('private');
            $table->string('duration_label', 40)->nullable();
            $table->unsignedInteger('legacy_serial')->nullable()->index();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->enum('status', ['active', 'paused', 'ended'])->default('active');
            $table->text('end_reason')->nullable();
            $table->foreignId('overlap_override_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['orphan_id', 'status', 'start_date', 'end_date'], 'sponsorships_orphan_period_idx');
            $table->index(['sponsor_id', 'status'], 'sponsorships_sponsor_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sponsorships');
    }
};
