<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'unit',
    'is_active',
])]
class InKindAidType extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<InKindAidDisbursement, $this>
     */
    public function disbursements(): HasMany
    {
        return $this->hasMany(InKindAidDisbursement::class, 'aid_type_id');
    }
}
