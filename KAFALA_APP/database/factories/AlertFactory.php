<?php

namespace Database\Factories;

use App\Models\Alert;
use App\Models\Orphan;
use App\Models\Sponsorship;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Alert>
 */
class AlertFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $orphan = Orphan::factory()->create();
        $sponsorship = Sponsorship::factory()->create(['orphan_id' => $orphan->id]);

        return [
            'alert_type' => 'age_transition',
            'orphan_id' => $orphan->id,
            'sponsorship_id' => $sponsorship->id,
            'expense_category_id' => null,
            'title' => 'تنبيه انتقال فئة عمرية',
            'message' => 'يقترب اليتيم من الانتقال إلى الفئة العمرية التالية.',
            'due_date' => now()->addMonths(2)->format('Y-m-d'),
            'status' => 'open',
        ];
    }
}
