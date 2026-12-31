<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guardians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orphan_id')->constrained('orphans')->restrictOnDelete();
            $table->string('full_name')->index();
            $table->string('relationship', 80);
            $table->string('national_id', 60)->nullable();
            $table->string('phone', 30)->nullable()->index();
            $table->text('address')->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_current')->default(true);
            $table->tinyInteger('active_guardian_key')->storedAs('CASE WHEN is_current = 1 THEN 1 ELSE NULL END');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['orphan_id', 'active_guardian_key'], 'guardians_one_current_per_orphan');
            $table->index(['orphan_id', 'is_current']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guardians');
    }
};
