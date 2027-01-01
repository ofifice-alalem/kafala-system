<?php

namespace App\Models;

use Database\Factories\ReceiptItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'allocation_id',
    'sponsor_id',
    'receipt_id',
    'sponsorship_id',
    'orphan_id',
    'sponsorship_rate_id',
    'billing_year',
    'billing_month',
    'is_retroactive',
    'total_amount',
    'orphan_share',
    'association_share',
    'is_active',
    'line_kind',
    'base_item_id',
])]
class ReceiptItem extends Model
{
    /** @use HasFactory<ReceiptItemFactory> */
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
            'is_retroactive' => 'boolean',
            'total_amount' => 'decimal:2',
            'orphan_share' => 'decimal:2',
            'association_share' => 'decimal:2',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SponsorshipAllocation, $this>
     */
    public function allocation(): BelongsTo
    {
        return $this->belongsTo(SponsorshipAllocation::class, 'allocation_id');
    }

    /**
     * @return BelongsTo<Sponsor, $this>
     */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }

    /**
     * @return BelongsTo<Receipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    /**
     * @return BelongsTo<Sponsorship, $this>
     */
    public function sponsorship(): BelongsTo
    {
        return $this->belongsTo(Sponsorship::class);
    }

    /**
     * @return BelongsTo<Orphan, $this>
     */
    public function orphan(): BelongsTo
    {
        return $this->belongsTo(Orphan::class);
    }

    /**
     * @return BelongsTo<SponsorshipRate, $this>
     */
    public function rate(): BelongsTo
    {
        return $this->belongsTo(SponsorshipRate::class, 'sponsorship_rate_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function baseItem(): BelongsTo
    {
        return $this->belongsTo(self::class, 'base_item_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function topUpItems(): HasMany
    {
        return $this->hasMany(self::class, 'base_item_id');
    }

    /**
     * @return HasMany<DisbursementItem, $this>
     */
    public function disbursementItems(): HasMany
    {
        return $this->hasMany(DisbursementItem::class);
    }
}
