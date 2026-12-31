<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('treasury_transactions', function (Blueprint $table) {
            $table->id();
            $table->enum('direction', ['in', 'out']);
            $table->enum('fund_bucket', ['orphan_restricted', 'association_general']);
            $table->enum('transaction_type', [
                'receipt',
                'receipt_reversal',
                'disbursement',
                'disbursement_reversal',
                'expense',
                'expense_reversal',
                'surplus_transfer',
                'adjustment',
            ]);
            $table->string('reference_type', 60);
            $table->unsignedBigInteger('reference_id');
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('transaction_date');
            $table->unsignedSmallInteger('billing_year')->nullable();
            $table->unsignedTinyInteger('billing_month')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['reference_type', 'reference_id'], 'treasury_reference_idx');
            $table->index(['fund_bucket', 'transaction_date'], 'treasury_bucket_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('treasury_transactions');
    }
};
