<?php

namespace App\Models;

use App\Support\OrphanCodeGenerator;
use Database\Factories\OrphanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

#[Fillable([
    'orphan_code',
    'legacy_serial',
    'family_id',
    'current_age_bracket_id',
    'full_name',
    'national_id',
    'is_foreign',
    'gender',
    'birth_date',
    'birth_order',
    'benefit_status',
    'benefit_start_date',
    'benefit_end_date',
    'benefit_end_reason',
    'sponsorship_status',
    'exception_notes',
    'notes',
])]
class Orphan extends Model
{
    /** @use HasFactory<OrphanFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Orphan $orphan): void {
            if (empty($orphan->orphan_code)) {
                $orphan->orphan_code = OrphanCodeGenerator::next();
            }
        });

        static::updating(function (Orphan $orphan): void {
            if ($orphan->isDirty('orphan_code')) {
                throw new LogicException('orphan_code is immutable and cannot be changed.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'legacy_serial' => 'integer',
            'is_foreign' => 'boolean',
            'birth_date' => 'date',
            'birth_order' => 'integer',
            'benefit_start_date' => 'date',
            'benefit_end_date' => 'date',
        ];
    }

    /**
     * Dynamically computed age in full years (never hardcoded in DB).
     *
     * @return Attribute<int|null, never>
     */
    protected function age(): Attribute
    {
        return Attribute::get(fn (): ?int => $this->birth_date?->age);
    }

    /**
     * @return BelongsTo<Family, $this>
     */
    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    /**
     * @return HasMany<Guardian, $this>
     */
    public function guardians(): HasMany
    {
        return $this->hasMany(Guardian::class)->orderByDesc('effective_from')->orderByDesc('id');
    }

    /**
     * @return HasOne<Guardian, $this>
     */
    public function currentGuardian(): HasOne
    {
        return $this->hasOne(Guardian::class)->where('is_current', true);
    }

    /**
     * @return HasMany<Sponsorship, $this>
     */
    public function sponsorships(): HasMany
    {
        return $this->hasMany(Sponsorship::class)->orderByDesc('start_date')->orderByDesc('id');
    }

    /**
     * @return HasMany<Disbursement, $this>
     */
    public function disbursements(): HasMany
    {
        return $this->hasMany(Disbursement::class)->orderByDesc('disbursement_date')->orderByDesc('id');
    }
}
