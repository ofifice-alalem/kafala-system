<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class ExpenseVoucherNumberGenerator
{
    public const PREFIX = 'EXP';

    public function next(?int $year = null, int $attempt = 0): string
    {
        $resolvedYear = $year ?? BusinessTimezone::now()->year;
        $prefix = self::PREFIX."-{$resolvedYear}-";

        $lastNumber = DB::table('association_expenses')
            ->where('voucher_number', 'like', "{$prefix}%")
            ->orderByDesc('voucher_number')
            ->value('voucher_number');

        $baseSequence = 1;
        if (is_string($lastNumber) && preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', $lastNumber, $matches) === 1) {
            $baseSequence = ((int) $matches[1]) + 1;
        }

        $candidateSequence = $baseSequence + max(0, $attempt);

        do {
            $candidate = $prefix.str_pad((string) $candidateSequence, 6, '0', STR_PAD_LEFT);
            $exists = DB::table('association_expenses')->where('voucher_number', $candidate)->exists();
            $candidateSequence++;
        } while ($exists);

        return $candidate;
    }

    public function isUniqueVoucherNumberViolation(QueryException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;
        $message = $exception->getMessage();

        if ($driverCode === 1062 && str_contains($message, 'association_expenses_voucher_number_unique')) {
            return true;
        }

        if (
            in_array($driverCode, [19, 2067], true)
            && str_contains($message, 'UNIQUE constraint failed: association_expenses.voucher_number')
        ) {
            return true;
        }

        return false;
    }

    public function isUniqueReversedExpenseViolation(QueryException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;
        $message = $exception->getMessage();

        if ($driverCode === 1062 && str_contains($message, 'association_expenses_reversed_expense_id_unique')) {
            return true;
        }

        if (
            in_array($driverCode, [19, 2067], true)
            && str_contains($message, 'UNIQUE constraint failed: association_expenses.reversed_expense_id')
        ) {
            return true;
        }

        return false;
    }
}
