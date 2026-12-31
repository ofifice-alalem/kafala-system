<?php

namespace Database\Factories;

use App\Models\AgeBracket;
use App\Models\SponsorshipRate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SponsorshipRate>
 */
class SponsorshipRateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $orphanShare = '120.00';
        $associationShare = '20.00';
        $totalAmount = bcadd($orphanShare, $associationShare, 2);

        return [
            'age_bracket_id' => AgeBracket::factory(),
            'total_amount' => $totalAmount,
            'orphan_share' => $orphanShare,
            'association_share' => $associationShare,
            'effective_from' => now()->startOfMonth()->format('Y-m-d'),
            'effective_to' => null,
            'created_by' => User::factory(),
            'last_modified_by' => null,
            'approved_by' => null,
            'approved_at' => null,
            'notes' => null,
        ];
    }

    public function approved(?User $approver = null): static
    {
        return $this->state(fn () => [
            'approved_by' => $approver?->id ?? User::factory(),
            'approved_at' => now(),
        ]);
    }
}
