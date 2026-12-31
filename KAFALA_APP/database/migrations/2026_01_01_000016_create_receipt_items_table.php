<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained('receipts')->restrictOnDelete();
            $table->foreignId('sponsorship_id')->constrained('sponsorships')->restrictOnDelete();
            $table->foreignId('orphan_id')->constrained('orphans')->restrictOnDelete();
            $table->foreignId('sponsorship_rate_id')->constrained('sponsorship_rates')->restrictOnDelete();
            $table->unsignedSmallInteger('billing_year');
            $table->unsignedTinyInteger('billing_month');
            $table->boolean('is_retroactive')->default(false);
            $table->decimal('total_amount', 12, 2);
            $table->decimal('orphan_share', 12, 2);
            $table->decimal('association_share', 12, 2);
            $table->boolean('is_active')->default(true);
            $table->tinyInteger('active_collection_key')->storedAs('CASE WHEN is_active = 1 THEN 1 ELSE NULL END');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(
                ['orphan_id', 'billing_year', 'billing_month', 'active_collection_key'],
                'receipt_items_unique_active_collection',
            );
            $table->index('receipt_id');
            $table->index('sponsorship_id');
            $table->index(
                ['orphan_id', 'billing_year', 'billing_month', 'is_active'],
                'receipt_items_orphan_period_active_idx',
            );
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER receipt_items_billing_month_insert
                BEFORE INSERT ON receipt_items
                WHEN NEW.billing_month < 1 OR NEW.billing_month > 12
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: billing_month must be between 1 and 12');
                END;
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER receipt_items_billing_month_update
                BEFORE UPDATE ON receipt_items
                WHEN NEW.billing_month < 1 OR NEW.billing_month > 12
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: billing_month must be between 1 and 12');
                END;
            SQL);
        } else {
            DB::statement('ALTER TABLE receipt_items ADD CONSTRAINT chk_receipt_items_billing_month CHECK (billing_month BETWEEN 1 AND 12)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_items');
    }
};
