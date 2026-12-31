<?php

namespace Database\Factories;

use App\Models\Guardian;
use App\Models\Orphan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Guardian>
 */
class GuardianFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'orphan_id' => Orphan::factory(),
            'full_name' => fake()->name(),
            'relationship' => fake()->randomElement(['mother', 'uncle', 'grandparent']),
            'national_id' => fake()->optional()->numerify('############'),
            'phone' => fake()->numerify('091#######'),
            'address' => fake()->address(),
            'effective_from' => now()->subMonths(3)->format('Y-m-d'),
            'effective_to' => null,
            'is_current' => true,
            'notes' => null,
        ];
    }

    public function historical(): static
    {
        return $this->state(fn () => [
            'effective_from' => now()->subYear()->format('Y-m-d'),
            'effective_to' => now()->subMonths(4)->format('Y-m-d'),
            'is_current' => false,
        ]);
    }
}
