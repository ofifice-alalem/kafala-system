<?php

namespace App\Models;

use Database\Factories\SponsorshipAllocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'allocation_number',
    'sponsor_id',
    'total_amount',
    'orphan_share_total',
    'association_share_total',
    'status',
    'reversed_allocation_id',
    'reversal_reason',
    'created_by',
    'posted_at',
    'reversed_at',
    'notes',
])]
class SponsorshipAllocation extends Model
{
    /** @use HasFactory<SponsorshipAllocationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'orphan_share_total' => 'decimal:2',
            'association_share_total' => 'decimal:2',
            'posted_at' => 'datetime',
            'reversed_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<SponsorshipAllocation, $this>
     */
    public function reversedAllocation(): BelongsTo
    {
        return $this->belongsTo(SponsorshipAllocation::class, 'reversed_allocation_id');
    }

    /**
     * @return HasOne<SponsorshipAllocation, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(SponsorshipAllocation::class, 'reversed_allocation_id');
    }

    /**
     * @return HasMany<ReceiptItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ReceiptItem::class, 'allocation_id');
    }
}
