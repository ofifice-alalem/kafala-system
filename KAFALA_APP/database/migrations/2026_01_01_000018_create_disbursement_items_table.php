<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disbursement_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('disbursement_id')->constrained('disbursements')->restrictOnDelete();
            $table->foreignId('receipt_item_id')->nullable()->constrained('receipt_items')->restrictOnDelete();
            $table->unsignedSmallInteger('billing_year')->nullable();
            $table->unsignedTinyInteger('billing_month')->nullable();
            $table->decimal('amount', 12, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER disbursement_items_billing_month_insert
                BEFORE INSERT ON disbursement_items
                WHEN NEW.billing_month IS NOT NULL AND (NEW.billing_month < 1 OR NEW.billing_month > 12)
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: billing_month must be between 1 and 12');
                END;
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER disbursement_items_billing_month_update
                BEFORE UPDATE ON disbursement_items
                WHEN NEW.billing_month IS NOT NULL AND (NEW.billing_month < 1 OR NEW.billing_month > 12)
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: billing_month must be between 1 and 12');
                END;
            SQL);
        } else {
            DB::statement('ALTER TABLE disbursement_items ADD CONSTRAINT chk_disbursement_items_billing_month CHECK (billing_month IS NULL OR billing_month BETWEEN 1 AND 12)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('disbursement_items');
    }
};
