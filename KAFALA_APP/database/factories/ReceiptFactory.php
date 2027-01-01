<?php

namespace Database\Factories;

use App\Models\PaymentMethod;
use App\Models\Receipt;
use App\Models\Sponsor;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Receipt>
 */
class ReceiptFactory extends Factory
{
    protected $model = Receipt::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'receipt_number' => 'RCP-'.fake()->unique()->numerify('2027-######'),
            'sponsor_id' => Sponsor::factory(),
            'payment_method_id' => fn () => PaymentMethod::query()->value('id') ?? PaymentMethod::create([
                'name' => 'نقدي',
                'is_active' => true,
            ])->id,
            'payment_date' => '2027-01-10',
            'total_amount' => '100.00',
            'orphan_share_total' => null,
            'association_share_total' => null,
            'status' => 'posted',
            'reversed_receipt_id' => null,
            'reversal_reason' => null,
            'created_by' => User::factory(),
            'notes' => null,
        ];
    }
}
