<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('families', function (Blueprint $table) {
            $table->id();
            $table->string('family_code', 40)->unique();
            $table->string('family_book_number', 60)->nullable()->index();
            $table->string('family_name')->index();
            $table->string('deceased_father_name')->nullable()->index();
            $table->date('father_death_date')->nullable();
            $table->string('mother_name')->nullable();
            $table->string('mother_status', 80)->nullable();
            $table->unsignedTinyInteger('members_count')->nullable();
            $table->string('primary_phone', 30)->nullable()->index();
            $table->string('secondary_phone', 30)->nullable();
            $table->string('area', 120)->nullable()->index();
            $table->text('address')->nullable();
            $table->enum('status', ['active', 'benefit_ended'])->default('active')->index();
            $table->date('benefit_ended_at')->nullable();
            $table->text('benefit_end_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('families');
    }
};
