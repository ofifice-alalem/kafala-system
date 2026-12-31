<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orphans', function (Blueprint $table) {
            $table->id();
            $table->string('orphan_code', 40)->unique();
            $table->unsignedInteger('legacy_serial')->nullable()->index();
            $table->foreignId('family_id')->constrained('families')->restrictOnDelete();
            $table->foreignId('current_age_bracket_id')->nullable()->constrained('age_brackets')->restrictOnDelete();
            $table->string('full_name')->index();
            $table->string('national_id', 60)->nullable()->index();
            $table->boolean('is_foreign')->default(false);
            $table->enum('gender', ['male', 'female']);
            $table->date('birth_date')->index();
            $table->enum('orphan_type', ['father_deceased', 'both_parents_deceased'])->default('father_deceased')->index();
            $table->unsignedTinyInteger('birth_order')->nullable();
            $table->enum('benefit_status', ['active', 'paused', 'terminated'])->default('active')->index();
            $table->date('benefit_start_date');
            $table->date('benefit_end_date')->nullable();
            $table->text('benefit_end_reason')->nullable();
            $table->enum('sponsorship_status', ['sponsored', 'unsponsored', 'paused', 'ended'])->default('unsponsored')->index();
            $table->text('exception_notes')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orphans');
    }
};
