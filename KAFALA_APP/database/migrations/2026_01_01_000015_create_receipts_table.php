<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number', 50)->unique();
            $table->foreignId('sponsor_id')->constrained('sponsors')->restrictOnDelete();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->date('payment_date');
            $table->decimal('total_amount', 12, 2);
            $table->decimal('orphan_share_total', 12, 2);
            $table->decimal('association_share_total', 12, 2);
            $table->enum('status', ['posted', 'reversed'])->default('posted');
            $table->foreignId('reversed_receipt_id')->nullable()->constrained('receipts')->restrictOnDelete();
            $table->text('reversal_reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipts');
    }
};
