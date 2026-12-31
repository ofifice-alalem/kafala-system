<?php

namespace Database\Factories;

use App\Models\Sponsor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sponsor>
 */
class SponsorFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'full_name' => fake()->name(),
            'sponsor_type' => fake()->randomElement(['individual', 'organization', 'group']),
            'national_id' => fake()->optional()->numerify('############'),
            'phone' => fake()->numerify('091#######'),
            'secondary_phone' => fake()->optional()->numerify('092#######'),
            'email' => fake()->optional()->safeEmail(),
            'address' => fake()->optional()->address(),
            'status' => 'active',
            'notes' => null,
        ];
    }
}
