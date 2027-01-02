<?php

namespace App\Models;

use Database\Factories\SponsorshipRateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable([
    'age_bracket_id',
    'total_amount',
    'orphan_share',
    'association_share',
    'effective_from',
    'effective_to',
    'created_by',
    'last_modified_by',
    'approved_by',
    'approved_at',
    'cancelled_at',
    'cancelled_by',
    'cancel_reason',
    'superseded_by_rate_id',
    'notes',
])]
class SponsorshipRate extends Model
{
    /** @use HasFactory<SponsorshipRateFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (SponsorshipRate $rate): void {
            if ($rate->getOriginal('created_by') !== null && $rate->isDirty('created_by')) {
                throw new LogicException('sponsorship_rates.created_by is immutable and cannot be changed.');
            }

            if ($rate->getOriginal('approved_by') !== null) {
                $financialFields = ['age_bracket_id', 'total_amount', 'orphan_share', 'association_share', 'effective_from'];
                foreach ($financialFields as $field) {
                    if ($rate->isDirty($field)) {
                        throw new LogicException("Approved sponsorship rate field [{$field}] is immutable.");
                    }
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'orphan_share' => 'decimal:2',
            'association_share' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'approved_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function isApproved(): bool
    {
        return $this->approved_by !== null;
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * @return BelongsTo<AgeBracket, $this>
     */
    public function ageBracket(): BelongsTo
    {
        return $this->belongsTo(AgeBracket::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function lastModifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_modified_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return BelongsTo<SponsorshipRate, $this>
     */
    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_rate_id');
    }

    /**
     * @return HasMany<SponsorshipRateItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SponsorshipRateItem::class);
    }
}
