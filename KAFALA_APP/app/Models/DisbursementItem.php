<?php

namespace App\Models;

use Database\Factories\DisbursementItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'disbursement_id',
    'receipt_item_id',
    'billing_year',
    'billing_month',
    'amount',
    'is_active',
])]
class DisbursementItem extends Model
{
    /** @use HasFactory<DisbursementItemFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'billing_year' => 'integer',
            'billing_month' => 'integer',
            'amount' => 'decimal:2',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Disbursement, $this>
     */
    public function disbursement(): BelongsTo
    {
        return $this->belongsTo(Disbursement::class);
    }

    /**
     * @return BelongsTo<ReceiptItem, $this>
     */
    public function receiptItem(): BelongsTo
    {
        return $this->belongsTo(ReceiptItem::class);
    }
}
