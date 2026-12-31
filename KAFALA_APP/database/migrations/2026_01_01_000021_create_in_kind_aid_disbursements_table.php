<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('in_kind_aid_disbursements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aid_type_id')->constrained('in_kind_aid_types')->restrictOnDelete();
            $table->foreignId('family_id')->constrained('families')->restrictOnDelete();
            $table->foreignId('orphan_id')->nullable()->constrained('orphans')->restrictOnDelete();
            $table->decimal('quantity', 10, 2);
            $table->date('disbursement_date');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('in_kind_aid_disbursements');
    }
};
