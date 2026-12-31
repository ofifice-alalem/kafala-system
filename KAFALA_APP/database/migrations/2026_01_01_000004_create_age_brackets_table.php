<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('age_brackets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->unsignedTinyInteger('min_age_years');
            $table->unsignedTinyInteger('max_age_years')->nullable();
            $table->enum('gender_scope', ['all', 'male', 'female'])->default('all');
            $table->boolean('ends_sponsorship_at_max')->default(false);
            $table->unsignedTinyInteger('alert_months_before')->default(3);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('age_brackets');
    }
};
