<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sponsorship_rates', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable()->after('approved_at');
            $table->foreignId('cancelled_by')->nullable()->after('cancelled_at')->constrained('users')->restrictOnDelete();
            $table->text('cancel_reason')->nullable()->after('cancelled_by');
            $table->foreignId('superseded_by_rate_id')->nullable()->after('cancel_reason')->constrained('sponsorship_rates')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sponsorship_rates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('superseded_by_rate_id');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['cancelled_at', 'cancel_reason']);
        });
    }
};
