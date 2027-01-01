<?php

namespace App\Models;

use Database\Factories\TreasuryTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only three-bucket treasury ledger model.
 *
 * NOTE: Eloquent-level guards below prevent updates/deletes through ORM instances,
 * but do not prevent direct SQL, Query Builder (DB::table), or bulk Eloquent
 * mutations. All application services MUST treat this table as strictly append-only
 * and never issue bulk updates or deletes.
 */
#[Fillable([
    'direction',
    'fund_bucket',
    'transaction_type',
    'is_internal_transfer',
    'transfer_group_id',
    'reversed_transfer_group_id',
    'reference_type',
    'reference_id',
    'payment_method_id',
    'amount',
    'transaction_date',
    'billing_year',
    'billing_month',
    'created_by',
    'notes',
])]
class TreasuryTransaction extends Model
{
    /** @use HasFactory<TreasuryTransactionFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Treasury transactions are immutable and cannot be updated.');
        });

        static::deleting(function (): never {
            throw new LogicException('Treasury transactions are immutable and cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_internal_transfer' => 'boolean',
            'reference_id' => 'integer',
            'amount' => 'decimal:2',
            'transaction_date' => 'date',
            'billing_year' => 'integer',
            'billing_month' => 'integer',
            'created_at' => 'datetime',
        ];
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
}
