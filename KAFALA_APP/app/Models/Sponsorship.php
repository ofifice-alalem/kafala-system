<?php

namespace App\Models;

use Database\Factories\SponsorshipFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'orphan_id',
    'sponsor_id',
    'age_bracket_id',
    'sponsorship_rate_id',
    'sponsorship_type',
    'duration_label',
    'legacy_serial',
    'start_date',
    'end_date',
    'status',
    'end_reason',
    'overlap_override_by',
    'created_by',
    'notes',
])]
class Sponsorship extends Model
{
    /** @use HasFactory<SponsorshipFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'legacy_serial' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Orphan, $this>
     */
    public function orphan(): BelongsTo
    {
        return $this->belongsTo(Orphan::class);
    }

    /**
     * @return BelongsTo<Sponsor, $this>
     */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }

    /**
     * @return BelongsTo<AgeBracket, $this>
     */
    public function ageBracket(): BelongsTo
    {
        return $this->belongsTo(AgeBracket::class);
    }

    /**
     * @return BelongsTo<SponsorshipRate, $this>
     */
    public function rate(): BelongsTo
    {
        return $this->belongsTo(SponsorshipRate::class, 'sponsorship_rate_id');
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
    public function overrideApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'overlap_override_by');
    }
}
