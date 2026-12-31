<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class OrphanCodeGenerator
{
    public const PREFIX = 'ORP-';

    public static function next(): string
    {
        $maxId = (int) (DB::table('orphans')->max('id') ?? 0);
        $nextNumber = $maxId + 1;

        do {
            $candidate = self::PREFIX.str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
            $exists = DB::table('orphans')->where('orphan_code', $candidate)->exists();
            $nextNumber++;
        } while ($exists);

        return $candidate;
    }
}
