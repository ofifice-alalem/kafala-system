<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class FamilyCodeGenerator
{
    public const PREFIX = 'FAM-';

    public static function next(): string
    {
        $maxId = (int) (DB::table('families')->max('id') ?? 0);
        $nextNumber = $maxId + 1;

        do {
            $candidate = self::PREFIX.str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
            $exists = DB::table('families')->where('family_code', $candidate)->exists();
            $nextNumber++;
        } while ($exists);

        return $candidate;
    }
}
