<?php

namespace Database\Factories;

use App\Models\Family;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Family>
 */
class FamilyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'family_book_number' => fake()->optional()->numerify('FB-######'),
            'family_name' => 'أسرة '.fake()->lastName(),
            'deceased_father_name' => fake()->name('male'),
            'father_death_date' => fake()->optional()->date('Y-m-d', '-1 year'),
            'mother_name' => fake()->name('female'),
            'mother_status' => 'أرملة',
            'orphan_type' => fake()->randomElement(['father_deceased', 'both_parents_deceased']),
            'members_count' => fake()->numberBetween(2, 8),
            'primary_phone' => fake()->numerify('091#######'),
            'secondary_phone' => fake()->optional()->numerify('092#######'),
            'area' => fake()->city(),
            'address' => fake()->address(),
            'status' => 'active',
            'benefit_ended_at' => null,
            'benefit_end_reason' => null,
            'notes' => null,
        ];
    }
}
