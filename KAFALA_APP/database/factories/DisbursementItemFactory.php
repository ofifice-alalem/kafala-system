<?php

namespace Database\Factories;

use App\Models\Disbursement;
use App\Models\DisbursementItem;
use App\Models\ReceiptItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DisbursementItem>
 */
class DisbursementItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'disbursement_id' => Disbursement::factory(),
            'receipt_item_id' => ReceiptItem::factory(),
            'billing_year' => (int) date('Y'),
            'billing_month' => (int) date('n'),
            'amount' => '100.00',
            'is_active' => true,
        ];
    }
}
