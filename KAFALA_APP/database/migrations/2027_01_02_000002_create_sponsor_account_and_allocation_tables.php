<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $conn = DB::connection($this->getConnection());
        $schema = Schema::connection($this->getConnection());

        // Table 26: sponsor_account_transactions (append-only sponsor ledger)
        $schema->create('sponsor_account_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sponsor_id')->constrained('sponsors')->restrictOnDelete();
            $table->enum('transaction_type', [
                'deposit',
                'deposit_reversal',
                'allocation',
                'allocation_reversal',
                'refund',
                'donation',
            ]);
            $table->enum('direction', ['credit', 'debit']);
            $table->decimal('amount', 12, 2);
            $table->string('reference_type', 60);
            $table->unsignedBigInteger('reference_id');
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(
                ['transaction_type', 'reference_type', 'reference_id'],
                'sponsor_ledger_unique_event',
            );
            $table->index(['sponsor_id', 'created_at', 'id'], 'sponsor_ledger_sponsor_timeline_idx');
        });

        // Table 27: sponsorship_allocations (explicit allocation header)
        $schema->create('sponsorship_allocations', function (Blueprint $table) {
            $table->id();
            $table->string('allocation_number', 50)->unique();
            $table->foreignId('sponsor_id')->constrained('sponsors')->restrictOnDelete();
            $table->decimal('total_amount', 12, 2);
            $table->decimal('orphan_share_total', 12, 2);
            $table->decimal('association_share_total', 12, 2);
            $table->enum('status', ['posted', 'reversed'])->default('posted');
            $table->foreignId('reversed_allocation_id')
                ->nullable()
                ->unique('sponsorship_allocations_reversed_unique')
                ->constrained('sponsorship_allocations')
                ->restrictOnDelete();
            $table->text('reversal_reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->useCurrent();
            $table->timestamp('reversed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['sponsor_id', 'status', 'created_at'], 'sponsorship_allocations_sponsor_status_idx');
        });

        // Table 28: sponsor_balance_dispositions (refund / donation / pending reservation)
        $schema->create('sponsor_balance_dispositions', function (Blueprint $table) {
            $table->id();
            $table->string('disposition_number', 50)->unique();
            $table->foreignId('sponsor_id')->constrained('sponsors')->restrictOnDelete();
            $table->foreignId('sponsorship_id')->nullable()->constrained('sponsorships')->restrictOnDelete();
            $table->enum('disposition_type', ['refund', 'donation', 'pending']);
            $table->decimal('amount', 12, 2);
            $table->enum('status', ['pending', 'executed', 'cancelled'])->default('pending');
            $table->date('decision_date');
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->restrictOnDelete();
            $table->string('transaction_reference', 120)->nullable();
            $table->text('reason');
            $table->text('evidence_note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('executed_at')->nullable();
            $table->foreignId('executed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['sponsor_id', 'status', 'disposition_type'], 'sponsor_dispositions_sponsor_status_idx');
            $table->index('sponsorship_id', 'sponsor_dispositions_sponsorship_idx');
        });

        if ($conn->getDriverName() === 'sqlite') {
            $conn->unprepared(<<<'SQL'
                CREATE TRIGGER sponsor_ledger_integrity_insert
                BEFORE INSERT ON sponsor_account_transactions
                WHEN NEW.amount <= 0
                    OR NOT (
                        (NEW.transaction_type IN ('deposit', 'allocation_reversal') AND NEW.direction = 'credit')
                        OR (NEW.transaction_type IN ('deposit_reversal', 'allocation', 'refund', 'donation') AND NEW.direction = 'debit')
                    )
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: sponsor_account_transactions amount > 0 and direction must match transaction_type');
                END;
            SQL);

            $conn->unprepared(<<<'SQL'
                CREATE TRIGGER sponsor_ledger_integrity_update
                BEFORE UPDATE ON sponsor_account_transactions
                WHEN NEW.amount <= 0
                    OR NOT (
                        (NEW.transaction_type IN ('deposit', 'allocation_reversal') AND NEW.direction = 'credit')
                        OR (NEW.transaction_type IN ('deposit_reversal', 'allocation', 'refund', 'donation') AND NEW.direction = 'debit')
                    )
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: sponsor_account_transactions amount > 0 and direction must match transaction_type');
                END;
            SQL);

            $conn->unprepared(<<<'SQL'
                CREATE TRIGGER sponsorship_allocations_integrity_insert
                BEFORE INSERT ON sponsorship_allocations
                WHEN NEW.total_amount <= 0
                    OR NEW.orphan_share_total < 0
                    OR NEW.association_share_total < 0
                    OR ROUND(NEW.total_amount, 2) <> ROUND(NEW.orphan_share_total + NEW.association_share_total, 2)
                    OR (NEW.reversed_allocation_id IS NOT NULL AND NEW.id IS NOT NULL AND NEW.reversed_allocation_id = NEW.id)
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: sponsorship_allocations amounts and self-reversal guard');
                END;
            SQL);

            $conn->unprepared(<<<'SQL'
                CREATE TRIGGER sponsorship_allocations_integrity_update
                BEFORE UPDATE ON sponsorship_allocations
                WHEN NEW.total_amount <= 0
                    OR NEW.orphan_share_total < 0
                    OR NEW.association_share_total < 0
                    OR ROUND(NEW.total_amount, 2) <> ROUND(NEW.orphan_share_total + NEW.association_share_total, 2)
                    OR (NEW.reversed_allocation_id IS NOT NULL AND NEW.reversed_allocation_id = NEW.id)
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: sponsorship_allocations amounts and self-reversal guard');
                END;
            SQL);

            $conn->unprepared(<<<'SQL'
                CREATE TRIGGER sponsor_dispositions_amount_insert
                BEFORE INSERT ON sponsor_balance_dispositions
                WHEN NEW.amount <= 0
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: sponsor_balance_dispositions amount must be > 0');
                END;
            SQL);

            $conn->unprepared(<<<'SQL'
                CREATE TRIGGER sponsor_dispositions_amount_update
                BEFORE UPDATE ON sponsor_balance_dispositions
                WHEN NEW.amount <= 0
                BEGIN
                    SELECT RAISE(ABORT, 'CHECK constraint failed: sponsor_balance_dispositions amount must be > 0');
                END;
            SQL);
        } else {
            $conn->statement('ALTER TABLE sponsor_account_transactions ADD CONSTRAINT chk_sponsor_ledger_amount_positive CHECK (amount > 0)');
            $conn->statement("ALTER TABLE sponsor_account_transactions ADD CONSTRAINT chk_sponsor_ledger_type_direction CHECK ((transaction_type IN ('deposit', 'allocation_reversal') AND direction = 'credit') OR (transaction_type IN ('deposit_reversal', 'allocation', 'refund', 'donation') AND direction = 'debit'))");

            $conn->statement('ALTER TABLE sponsorship_allocations ADD CONSTRAINT chk_allocations_amounts_sum CHECK (total_amount > 0 AND orphan_share_total >= 0 AND association_share_total >= 0 AND total_amount = orphan_share_total + association_share_total)');

            // MariaDB forbids referencing AUTO_INCREMENT columns (id) inside CHECK constraints (error 1901).
            $conn->unprepared(<<<'SQL'
                CREATE TRIGGER sponsorship_allocations_no_self_reversal_insert
                BEFORE INSERT ON sponsorship_allocations
                FOR EACH ROW
                BEGIN
                    IF NEW.reversed_allocation_id IS NOT NULL AND NEW.id IS NOT NULL AND NEW.reversed_allocation_id = NEW.id THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'CHECK constraint failed: reversed_allocation_id cannot equal id';
                    END IF;
                END
            SQL);

            $conn->unprepared(<<<'SQL'
                CREATE TRIGGER sponsorship_allocations_no_self_reversal_update
                BEFORE UPDATE ON sponsorship_allocations
                FOR EACH ROW
                BEGIN
                    IF NEW.reversed_allocation_id IS NOT NULL AND NEW.reversed_allocation_id = NEW.id THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'CHECK constraint failed: reversed_allocation_id cannot equal id';
                    END IF;
                END
            SQL);

            $conn->statement('ALTER TABLE sponsor_balance_dispositions ADD CONSTRAINT chk_dispositions_amount_positive CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        $conn = DB::connection($this->getConnection());
        $schema = Schema::connection($this->getConnection());

        if (
            $conn->table('sponsor_account_transactions')->exists()
            || $conn->table('sponsorship_allocations')->exists()
            || $conn->table('sponsor_balance_dispositions')->exists()
        ) {
            throw new RuntimeException('Cannot roll back Phase 03 sponsor account/allocation/disposition tables: populated financial records exist.');
        }

        $schema->dropIfExists('sponsor_balance_dispositions');
        $schema->dropIfExists('sponsorship_allocations');
        $schema->dropIfExists('sponsor_account_transactions');
    }
};
