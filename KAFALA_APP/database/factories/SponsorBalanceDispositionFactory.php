<?php

namespace Database\Factories;

use App\Models\Sponsor;
use App\Models\SponsorBalanceDisposition;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SponsorBalanceDisposition>
 */
class SponsorBalanceDispositionFactory extends Factory
{
    protected $model = SponsorBalanceDisposition::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'disposition_number' => 'DSP-'.fake()->unique()->numerify('2027-######'),
            'sponsor_id' => Sponsor::factory(),
            'sponsorship_id' => null,
            'disposition_type' => 'pending',
            'amount' => '100.00',
            'status' => 'pending',
            'decision_date' => '2027-01-10',
            'payment_method_id' => null,
            'transaction_reference' => null,
            'reason' => 'بانتظار قرار الكفيل',
            'evidence_note' => null,
            'created_by' => User::factory(),
            'executed_at' => null,
            'executed_by' => null,
        ];
    }
}
