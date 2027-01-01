<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class DispositionNumberGenerator
{
    public const PREFIX = 'DSP';

    public function next(?int $year = null, int $attempt = 0): string
    {
        $resolvedYear = $year ?? BusinessTimezone::now()->year;
        $prefix = self::PREFIX."-{$resolvedYear}-";

        $lastNumber = DB::table('sponsor_balance_dispositions')
            ->where('disposition_number', 'like', "{$prefix}%")
            ->orderByDesc('disposition_number')
            ->value('disposition_number');

        $baseSequence = 1;
        if (is_string($lastNumber) && preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', $lastNumber, $matches) === 1) {
            $baseSequence = ((int) $matches[1]) + 1;
        }

        $candidateSequence = $baseSequence + max(0, $attempt);

        do {
            $candidate = $prefix.str_pad((string) $candidateSequence, 6, '0', STR_PAD_LEFT);
            $exists = DB::table('sponsor_balance_dispositions')->where('disposition_number', $candidate)->exists();
            $candidateSequence++;
        } while ($exists);

        return $candidate;
    }

    public function isUniqueDispositionNumberViolation(QueryException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;
        $message = $exception->getMessage();

        if ($driverCode === 1062 && str_contains($message, 'sponsor_balance_dispositions_disposition_number_unique')) {
            return true;
        }

        if (
            in_array($driverCode, [19, 2067], true)
            && str_contains($message, 'UNIQUE constraint failed: sponsor_balance_dispositions.disposition_number')
        ) {
            return true;
        }

        return false;
    }
}
