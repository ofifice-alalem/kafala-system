<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code',
    'name',
    'description',
    'is_aggregate_salary',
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
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<AssociationExpense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(AssociationExpense::class);
    }
}
