<?php

namespace Database\Factories;

use App\Models\Sponsor;
use App\Models\SponsorAccountTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SponsorAccountTransaction>
 */
class SponsorAccountTransactionFactory extends Factory
{
    protected $model = SponsorAccountTransaction::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sponsor_id' => Sponsor::factory(),
            'transaction_type' => 'deposit',
            'direction' => 'credit',
            'amount' => '100.00',
            'reference_type' => 'receipt',
            'reference_id' => fake()->unique()->numberBetween(1, 999999),
            'reason' => null,
            'created_by' => User::factory(),
        ];
    }
}
