<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disbursements', function (Blueprint $table) {
            $table->id();
            $table->string('disbursement_number', 50)->unique();
            $table->foreignId('orphan_id')->constrained('orphans')->restrictOnDelete();
            $table->foreignId('guardian_id')->constrained('guardians')->restrictOnDelete();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->date('disbursement_date');
            $table->decimal('total_amount', 12, 2);
            $table->enum('status', ['posted', 'reversed'])->default('posted');
            $table->foreignId('reversed_disbursement_id')->nullable()->constrained('disbursements')->restrictOnDelete();
            $table->text('reversal_reason')->nullable();
            $table->text('exception_note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('disbursements');
    }
};
