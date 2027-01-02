<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'aid_type_id',
    'family_id',
    'orphan_id',
    'quantity',
    'disbursement_date',
    'created_by',
    'notes',
])]
class InKindAidDisbursement extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'disbursement_date' => 'date',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<InKindAidType, $this>
     */
    public function aidType(): BelongsTo
    {
        return $this->belongsTo(InKindAidType::class, 'aid_type_id');
    }

    /**
     * @return BelongsTo<Family, $this>
     */
    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    /**
     * @return BelongsTo<Orphan, $this>
     */
    public function orphan(): BelongsTo
    {
        return $this->belongsTo(Orphan::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
