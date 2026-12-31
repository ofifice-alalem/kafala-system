<?php

namespace Database\Factories;

use App\Models\Family;
use App\Models\Orphan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Orphan>
 */
class OrphanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'legacy_serial' => fake()->optional()->numberBetween(1, 5000),
            'family_id' => Family::factory(),
            'current_age_bracket_id' => null,
            'full_name' => fake()->name(),
            'national_id' => fake()->optional()->numerify('############'),
            'is_foreign' => false,
            'gender' => fake()->randomElement(['male', 'female']),
            'birth_date' => fake()->dateTimeBetween('-15 years', '-1 years')->format('Y-m-d'),
            'orphan_type' => fake()->randomElement(['father_deceased', 'both_parents_deceased']),
            'birth_order' => fake()->numberBetween(1, 6),
            'benefit_status' => 'active',
            'benefit_start_date' => now()->subMonths(6)->format('Y-m-d'),
            'benefit_end_date' => null,
            'benefit_end_reason' => null,
            'sponsorship_status' => 'unsponsored',
            'exception_notes' => null,
            'notes' => null,
        ];
    }
}
