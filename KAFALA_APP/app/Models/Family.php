<?php

namespace App\Models;

use App\Support\FamilyCodeGenerator;
use Database\Factories\FamilyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable([
    'family_code',
    'family_book_number',
    'family_name',
    'deceased_father_name',
    'father_death_date',
    'mother_name',
    'mother_status',
    'orphan_type',
    'members_count',
    'primary_phone',
    'secondary_phone',
    'area',
    'address',
    'status',
    'benefit_ended_at',
    'benefit_end_reason',
    'notes',
])]
class Family extends Model
{
    /** @use HasFactory<FamilyFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Family $family): void {
            if (empty($family->family_code)) {
                $family->family_code = FamilyCodeGenerator::next();
            }
        });

        static::updating(function (Family $family): void {
            if ($family->isDirty('family_code')) {
                throw new LogicException('family_code is immutable and cannot be changed.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'father_death_date' => 'date',
            'benefit_ended_at' => 'date',
            'members_count' => 'integer',
        ];
    }

    /**
     * @return HasMany<Orphan, $this>
     */
    public function orphans(): HasMany
    {
        return $this->hasMany(Orphan::class);
    }
}
