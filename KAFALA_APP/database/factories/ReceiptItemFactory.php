<?php

namespace Database\Factories;

use App\Models\Orphan;
use App\Models\ReceiptItem;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\SponsorshipAllocation;
use App\Models\SponsorshipRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReceiptItem>
 */
class ReceiptItemFactory extends Factory
{
    protected $model = ReceiptItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'allocation_id' => SponsorshipAllocation::factory(),
            'sponsor_id' => Sponsor::factory(),
            'receipt_id' => null,
            'sponsorship_id' => Sponsorship::factory(),
            'orphan_id' => Orphan::factory(),
            'sponsorship_rate_id' => SponsorshipRate::factory(),
            'billing_year' => 2027,
            'billing_month' => 1,
            'is_retroactive' => false,
            'total_amount' => '100.00',
            'orphan_share' => '90.00',
            'association_share' => '10.00',
            'is_active' => true,
        ];
    }
}
