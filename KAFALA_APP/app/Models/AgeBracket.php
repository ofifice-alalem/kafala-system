<?php

namespace App\Models;

use Database\Factories\AgeBracketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'min_age_years',
    'max_age_years',
    'gender_scope',
    'ends_sponsorship_at_max',
    'alert_months_before',
    'is_active',
    'is_fallback',
])]
class AgeBracket extends Model
{
    /** @use HasFactory<AgeBracketFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_age_years' => 'integer',
            'max_age_years' => 'integer',
            'ends_sponsorship_at_max' => 'boolean',
            'alert_months_before' => 'integer',
            'is_active' => 'boolean',
            'is_fallback' => 'boolean',
        ];
    }

    /**
     * @return HasMany<SponsorshipRate, $this>
     */
    public function rates(): HasMany
    {
        return $this->hasMany(SponsorshipRate::class);
    }

    /**
     * @return HasMany<Orphan, $this>
     */
    public function orphans(): HasMany
    {
        return $this->hasMany(Orphan::class, 'current_age_bracket_id');
    }
}
