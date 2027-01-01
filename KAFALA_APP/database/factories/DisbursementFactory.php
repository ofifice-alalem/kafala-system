<?php

namespace Database\Factories;

use App\Models\Disbursement;
use App\Models\Guardian;
use App\Models\Orphan;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Disbursement>
 */
class DisbursementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'disbursement_number' => 'DISB-'.date('Y').'-'.str_pad((string) fake()->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT),
            'orphan_id' => Orphan::factory(),
            'guardian_id' => Guardian::factory(),
            'payment_method_id' => PaymentMethod::query()->where('is_active', true)->value('id')
                ?? fn () => PaymentMethod::create(['name' => 'نقداً', 'is_active' => true])->id,
            'disbursement_date' => now()->toDateString(),
            'total_amount' => '100.00',
            'status' => 'posted',
            'reversed_disbursement_id' => null,
            'reversal_reason' => null,
            'exception_note' => null,
            'created_by' => User::factory(),
            'notes' => null,
        ];
    }
}
