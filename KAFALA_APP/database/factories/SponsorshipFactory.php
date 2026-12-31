<?php

namespace Database\Factories;

use App\Models\AgeBracket;
use App\Models\Orphan;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\SponsorshipRate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sponsorship>
 */
class SponsorshipFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $bracket = AgeBracket::factory()->create();
        $rate = SponsorshipRate::factory()->approved()->create([
            'age_bracket_id' => $bracket->id,
            'effective_from' => now()->subYear()->format('Y-m-d'),
        ]);

        return [
            'orphan_id' => Orphan::factory(),
            'sponsor_id' => Sponsor::factory(['status' => 'active']),
            'age_bracket_id' => $bracket->id,
            'sponsorship_rate_id' => $rate->id,
            'sponsorship_type' => 'private',
            'duration_label' => null,
            'legacy_serial' => null,
            'start_date' => now()->startOfMonth()->format('Y-m-d'),
            'end_date' => null,
            'status' => 'active',
            'end_reason' => null,
            'overlap_override_by' => null,
            'created_by' => User::factory(),
            'notes' => null,
        ];
    }
}
