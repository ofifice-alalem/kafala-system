<?php

namespace App\Models;

use Database\Factories\ReceiptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'receipt_number',
    'sponsor_id',
    'payment_method_id',
    'payment_date',
    'total_amount',
    'orphan_share_total',
    'association_share_total',
    'status',
    'reversed_receipt_id',
    'reversal_reason',
    'created_by',
    'notes',
])]
class Receipt extends Model
{
    /** @use HasFactory<ReceiptFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'total_amount' => 'decimal:2',
            'orphan_share_total' => 'decimal:2',
            'association_share_total' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Sponsor, $this>
     */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }

    /**
     * @return BelongsTo<PaymentMethod, $this>
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<Receipt, $this>
     */
    public function reversedReceipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class, 'reversed_receipt_id');
    }

    /**
     * @return HasOne<Receipt, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(Receipt::class, 'reversed_receipt_id');
    }

    /**
     * Legacy compatibility relation only; new allocations link via ReceiptItem::allocation().
     *
     * @return HasMany<ReceiptItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ReceiptItem::class);
    }
}
