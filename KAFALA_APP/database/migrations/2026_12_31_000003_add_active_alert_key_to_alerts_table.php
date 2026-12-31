<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // M1 Preflight: detect pre-existing duplicate open alerts BEFORE creating unique index.
        // Never silently resolve, merge, or delete historical rows.
        $this->assertNoDuplicateOpenAlerts();

        $driver = DB::getDriverName();

        $expression = $driver === 'sqlite'
            ? "CASE WHEN status = 'open' THEN alert_type || ':' || COALESCE(orphan_id, 0) || ':' || COALESCE(sponsorship_id, 0) || ':' || COALESCE(expense_category_id, 0) || ':' || COALESCE(due_date, 'NONE') ELSE NULL END"
            : "CASE WHEN status = 'open' THEN CONCAT(alert_type, ':', COALESCE(orphan_id, 0), ':', COALESCE(sponsorship_id, 0), ':', COALESCE(expense_category_id, 0), ':', COALESCE(CAST(due_date AS CHAR), 'NONE')) ELSE NULL END";

        Schema::table('alerts', function (Blueprint $table) use ($driver, $expression): void {
            if ($driver === 'sqlite') {
                // SQLite forbids ALTER TABLE ADD COLUMN ... STORED on non-empty tables; virtualAs works with existing rows and UNIQUE index.
                $table->string('active_alert_key', 191)->nullable()->virtualAs($expression);
            } else {
                $table->string('active_alert_key', 191)->nullable()->storedAs($expression)->after('status');
            }

            $table->unique('active_alert_key', 'alerts_active_unique_key');
            $table->index(['status', 'due_date'], 'alerts_status_due_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('alerts', function (Blueprint $table): void {
            $table->dropUnique('alerts_active_unique_key');
            $table->dropIndex('alerts_status_due_date_idx');
            $table->dropColumn('active_alert_key');
        });
    }

    private function assertNoDuplicateOpenAlerts(): void
    {
        $rows = DB::table('alerts')
            ->where('status', 'open')
            ->orderBy('id')
            ->get(['id', 'alert_type', 'orphan_id', 'sponsorship_id', 'expense_category_id', 'due_date']);

        $seen = [];
        $conflicts = [];

        foreach ($rows as $row) {
            $dueDate = $row->due_date !== null ? substr((string) $row->due_date, 0, 10) : 'NONE';
            $key = implode(':', [
                (string) $row->alert_type,
                (int) ($row->orphan_id ?? 0),
                (int) ($row->sponsorship_id ?? 0),
                (int) ($row->expense_category_id ?? 0),
                $dueDate,
            ]);

            if (! isset($seen[$key])) {
                $seen[$key] = [$row->id];
            } else {
                $seen[$key][] = $row->id;
                $conflicts[$key] = $seen[$key];
            }
        }

        if ($conflicts !== []) {
            $details = [];
            foreach ($conflicts as $key => $ids) {
                $details[] = "key={$key} ids=[".implode(',', $ids).']';
            }

            throw new RuntimeException(
                'Cannot add alerts_active_unique_key because duplicate open alerts exist. '
                .'Please reconcile the following rows manually before re-running the migration: '
                .implode('; ', $details)
            );
        }
    }
};
