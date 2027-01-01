<?php

namespace Database\Factories;

use App\Models\Sponsor;
use App\Models\SponsorshipAllocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SponsorshipAllocation>
 */
class SponsorshipAllocationFactory extends Factory
{
    protected $model = SponsorshipAllocation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'allocation_number' => 'ALC-'.fake()->unique()->numerify('2027-######'),
            'sponsor_id' => Sponsor::factory(),
            'total_amount' => '100.00',
            'orphan_share_total' => '90.00',
            'association_share_total' => '10.00',
            'status' => 'posted',
            'reversed_allocation_id' => null,
            'reversal_reason' => null,
            'created_by' => User::factory(),
            'posted_at' => now(),
            'reversed_at' => null,
            'notes' => null,
        ];
    }
}
