<?php

namespace Database\Factories;

use App\Models\AgeBracket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AgeBracket>
 */
class AgeBracketFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $min = fake()->numberBetween(0, 12);

        return [
            'name' => "فئة {$min}-".($min + 5),
            'min_age_years' => $min,
            'max_age_years' => $min + 5,
            'gender_scope' => 'all',
            'ends_sponsorship_at_max' => false,
            'alert_months_before' => 3,
            'is_active' => true,
        ];
    }
}
