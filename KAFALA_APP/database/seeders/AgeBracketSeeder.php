<?php

namespace Database\Seeders;

use App\Models\AgeBracket;
use Illuminate\Database\Seeder;

class AgeBracketSeeder extends Seeder
{
    public function run(): void
    {
        $fallbacks = [
            [
                'gender_scope' => 'male',
                'name' => 'الفئة العليا (ذكور)',
            ],
            [
                'gender_scope' => 'female',
                'name' => 'الفئة العليا (إناث)',
            ],
        ];

        foreach ($fallbacks as $item) {
            $exists = AgeBracket::query()
                ->where('gender_scope', $item['gender_scope'])
                ->where('is_fallback', true)
                ->exists();

            if (! $exists) {
                $maxAge = AgeBracket::query()
                    ->where('gender_scope', $item['gender_scope'])
                    ->where('is_fallback', false)
                    ->whereNotNull('max_age_years')
                    ->max('max_age_years');

                AgeBracket::create([
                    'name' => $item['name'],
                    'min_age_years' => $maxAge !== null ? ((int) $maxAge + 1) : 0,
                    'max_age_years' => null,
                    'gender_scope' => $item['gender_scope'],
                    'ends_sponsorship_at_max' => false,
                    'alert_months_before' => 3,
                    'is_active' => true,
                    'is_fallback' => true,
                ]);
            }
        }
    }
}
