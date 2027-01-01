<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class DisbursementNumberGenerator
{
    public const PREFIX = 'DISB';

    public function next(?int $year = null, int $attempt = 0): string
    {
        $resolvedYear = $year ?? BusinessTimezone::now()->year;
        $prefix = self::PREFIX."-{$resolvedYear}-";

        $lastNumber = DB::table('disbursements')
            ->where('disbursement_number', 'like', "{$prefix}%")
            ->orderByDesc('disbursement_number')
            ->value('disbursement_number');

        $baseSequence = 1;
        if (is_string($lastNumber) && preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', $lastNumber, $matches) === 1) {
            $baseSequence = ((int) $matches[1]) + 1;
        }

        $candidateSequence = $baseSequence + max(0, $attempt);

        do {
            $candidate = $prefix.str_pad((string) $candidateSequence, 6, '0', STR_PAD_LEFT);
            $exists = DB::table('disbursements')->where('disbursement_number', $candidate)->exists();
            $candidateSequence++;
        } while ($exists);

        return $candidate;
    }

    public function isUniqueDisbursementNumberViolation(QueryException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;
        $message = $exception->getMessage();

        if ($driverCode === 1062 && str_contains($message, 'disbursements_disbursement_number_unique')) {
            return true;
        }

        if (
            in_array($driverCode, [19, 2067], true)
            && str_contains($message, 'UNIQUE constraint failed: disbursements.disbursement_number')
        ) {
            return true;
        }

        return false;
    }

    public function isUniqueReversedDisbursementViolation(QueryException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;
        $message = $exception->getMessage();

        if ($driverCode === 1062 && str_contains($message, 'disbursements_reversed_disbursement_id_unique')) {
            return true;
        }

        if (
            in_array($driverCode, [19, 2067], true)
            && str_contains($message, 'UNIQUE constraint failed: disbursements.reversed_disbursement_id')
        ) {
            return true;
        }

        return false;
    }
}
