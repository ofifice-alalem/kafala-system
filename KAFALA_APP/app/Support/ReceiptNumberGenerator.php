<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class ReceiptNumberGenerator
{
    public const PREFIX = 'RCP';

    public function next(?int $year = null, int $attempt = 0): string
    {
        $resolvedYear = $year ?? BusinessTimezone::now()->year;
        $prefix = self::PREFIX."-{$resolvedYear}-";

        $lastNumber = DB::table('receipts')
            ->where('receipt_number', 'like', "{$prefix}%")
            ->orderByDesc('receipt_number')
            ->value('receipt_number');

        $baseSequence = 1;
        if (is_string($lastNumber) && preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', $lastNumber, $matches) === 1) {
            $baseSequence = ((int) $matches[1]) + 1;
        }

        $candidateSequence = $baseSequence + max(0, $attempt);

        do {
            $candidate = $prefix.str_pad((string) $candidateSequence, 6, '0', STR_PAD_LEFT);
            $exists = DB::table('receipts')->where('receipt_number', $candidate)->exists();
            $candidateSequence++;
        } while ($exists);

        return $candidate;
    }

    public function isUniqueReceiptNumberViolation(QueryException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;
        $message = $exception->getMessage();

        // MariaDB / MySQL duplicate key error 1062 referencing receipts_receipt_number_unique.
        if ($driverCode === 1062 && str_contains($message, 'receipts_receipt_number_unique')) {
            return true;
        }

        // SQLite constraint error 19 (SQLITE_CONSTRAINT) or 2067 (SQLITE_CONSTRAINT_UNIQUE)
        // specifically referencing receipts.receipt_number.
        if (
            in_array($driverCode, [19, 2067], true)
            && str_contains($message, 'UNIQUE constraint failed: receipts.receipt_number')
        ) {
            return true;
        }

        return false;
    }

    public function isUniqueReversedReceiptViolation(QueryException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;
        $message = $exception->getMessage();

        if ($driverCode === 1062 && str_contains($message, 'receipts_reversed_receipt_unique')) {
            return true;
        }

        if (
            in_array($driverCode, [19, 2067], true)
            && str_contains($message, 'UNIQUE constraint failed: receipts.reversed_receipt_id')
        ) {
            return true;
        }

        return false;
    }
}
