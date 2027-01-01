<?php

namespace App\Models;

use Database\Factories\SponsorAccountTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only sponsor unallocated account ledger model.
 *
 * NOTE: Eloquent-level guards below prevent updates/deletes through ORM instances,
 * but do not prevent direct SQL, Query Builder (DB::table), or bulk Eloquent
 * mutations. All application services MUST treat this table as strictly append-only
 * and never issue bulk updates or deletes.
 */
#[Fillable([
    'sponsor_id',
    'transaction_type',
    'direction',
    'amount',
    'reference_type',
    'reference_id',
    'reason',
    'created_by',
])]
class SponsorAccountTransaction extends Model
{
    /** @use HasFactory<SponsorAccountTransactionFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Sponsor account ledger transactions are immutable and cannot be updated.');
        });

        static::deleting(function (): never {
            throw new LogicException('Sponsor account ledger transactions are immutable and cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'reference_id' => 'integer',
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
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
