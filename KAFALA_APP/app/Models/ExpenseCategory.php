<?php

namespace App\Models;

use App\Support\DecimalHelper;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'code',
    'name',
    'description',
    'is_aggregate_salary',
    'deduct_from_sponsorship',
    'sponsorship_deduction_amount',
    'is_active',
])]
class ExpenseCategory extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_aggregate_salary' => 'boolean',
            'deduct_from_sponsorship' => 'boolean',
            'sponsorship_deduction_amount' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Authoritative SQL sum of active fixed deduction amounts applied to future sponsorship allocations.
     */
    public static function activeSponsorshipDeductionTotal(): string
    {
        $sum = DB::table('expense_categories')
            ->where('is_active', true)
            ->where('deduct_from_sponsorship', true)
            ->whereNotNull('sponsorship_deduction_amount')
            ->selectRaw('COALESCE(SUM(sponsorship_deduction_amount), 0) AS total')
            ->value('total');

        return DecimalHelper::normalize($sum ?? '0.00');
    }

    /**
     * @return HasMany<AssociationExpense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(AssociationExpense::class);
    }
}
