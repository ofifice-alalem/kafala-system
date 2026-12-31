<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('association_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_number', 50)->unique();
            $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->unsignedSmallInteger('billing_year');
            $table->unsignedTinyInteger('billing_month');
            $table->date('payment_date');
            $table->decimal('amount', 12, 2);
            $table->boolean('is_overrun')->default(false);
            $table->foreignId('overrun_approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->enum('status', ['posted', 'reversed'])->default('posted');
            $table->foreignId('reversed_expense_id')->nullable()->constrained('association_expenses')->restrictOnDelete();
            $table->text('reversal_reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER association_expenses_billing_month_insert
                BEFORE INSERT ON association_expenses
                WHEN NEW.billing_month < 1 OR NEW.billing_month > 12
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: billing_month must be between 1 and 12');
                END;
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER association_expenses_billing_month_update
                BEFORE UPDATE ON association_expenses
                WHEN NEW.billing_month < 1 OR NEW.billing_month > 12
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: billing_month must be between 1 and 12');
                END;
            SQL);
        } else {
            DB::statement('ALTER TABLE association_expenses ADD CONSTRAINT chk_association_expenses_billing_month CHECK (billing_month BETWEEN 1 AND 12)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('association_expenses');
    }
};
