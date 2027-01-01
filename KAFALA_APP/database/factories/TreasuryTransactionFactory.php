<?php

namespace Database\Factories;

use App\Models\PaymentMethod;
use App\Models\TreasuryTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TreasuryTransaction>
 */
class TreasuryTransactionFactory extends Factory
{
    protected $model = TreasuryTransaction::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'direction' => 'in',
            'fund_bucket' => 'sponsor_unallocated',
            'transaction_type' => 'deposit',
            'is_internal_transfer' => false,
            'transfer_group_id' => null,
            'reversed_transfer_group_id' => null,
            'reference_type' => 'receipt',
            'reference_id' => fake()->unique()->numberBetween(1, 999999),
            'payment_method_id' => fn () => PaymentMethod::query()->value('id') ?? PaymentMethod::create([
                'name' => 'نقدي',
                'is_active' => true,
            ])->id,
            'amount' => '100.00',
            'transaction_date' => '2027-01-10',
            'billing_year' => null,
            'billing_month' => null,
            'created_by' => User::factory(),
            'notes' => null,
        ];
    }
}
