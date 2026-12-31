<?php

namespace App\Models;

use Database\Factories\GuardianFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'orphan_id',
    'full_name',
    'relationship',
    'national_id',
    'phone',
    'address',
    'effective_from',
    'effective_to',
    'is_current',
    'notes',
])]
class Guardian extends Model
{
    /** @use HasFactory<GuardianFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_current' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Orphan, $this>
     */
    public function orphan(): BelongsTo
    {
        return $this->belongsTo(Orphan::class);
    }
}
