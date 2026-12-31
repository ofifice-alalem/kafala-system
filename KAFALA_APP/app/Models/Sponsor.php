<?php

namespace App\Models;

use App\Support\SponsorCodeGenerator;
use Database\Factories\SponsorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

#[Fillable([
    'sponsor_code',
    'full_name',
    'sponsor_type',
    'national_id',
    'phone',
    'secondary_phone',
    'email',
    'address',
    'status',
    'notes',
])]
class Sponsor extends Model
{
    /** @use HasFactory<SponsorFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Sponsor $sponsor): void {
            if (empty($sponsor->sponsor_code)) {
                $sponsor->sponsor_code = SponsorCodeGenerator::next();
            }
        });

        static::updating(function (Sponsor $sponsor): void {
            if ($sponsor->isDirty('sponsor_code')) {
                throw new LogicException('sponsor_code is immutable and cannot be changed.');
            }
        });
    }
}
