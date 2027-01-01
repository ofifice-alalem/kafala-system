<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class AllocationNumberGenerator
{
    public const PREFIX = 'ALC';

    public function next(?int $year = null, int $attempt = 0): string
    {
        $resolvedYear = $year ?? BusinessTimezone::now()->year;
        $prefix = self::PREFIX."-{$resolvedYear}-";

        $lastNumber = DB::table('sponsorship_allocations')
            ->where('allocation_number', 'like', "{$prefix}%")
            ->orderByDesc('allocation_number')
            ->value('allocation_number');

        $baseSequence = 1;
        if (is_string($lastNumber) && preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', $lastNumber, $matches) === 1) {
            $baseSequence = ((int) $matches[1]) + 1;
        }

        $candidateSequence = $baseSequence + max(0, $attempt);

        do {
            $candidate = $prefix.str_pad((string) $candidateSequence, 6, '0', STR_PAD_LEFT);
            $exists = DB::table('sponsorship_allocations')->where('allocation_number', $candidate)->exists();
            $candidateSequence++;
        } while ($exists);

        return $candidate;
    }

    public function isUniqueAllocationNumberViolation(QueryException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;
        $message = $exception->getMessage();

        if ($driverCode === 1062 && str_contains($message, 'sponsorship_allocations_allocation_number_unique')) {
            return true;
        }

        if (
            in_array($driverCode, [19, 2067], true)
            && str_contains($message, 'UNIQUE constraint failed: sponsorship_allocations.allocation_number')
        ) {
            return true;
        }

        return false;
    }

    public function isUniqueActiveCollectionViolation(QueryException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;
        $message = $exception->getMessage();

        if ($driverCode === 1062 && str_contains($message, 'receipt_items_unique_active_collection')) {
            return true;
        }

        if (
            in_array($driverCode, [19, 2067], true)
            && str_contains($message, 'UNIQUE constraint failed: receipt_items.orphan_id, receipt_items.billing_year, receipt_items.billing_month, receipt_items.active_collection_key')
        ) {
            return true;
        }

        return false;
    }

    public function isUniqueReversedAllocationViolation(QueryException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;
        $message = $exception->getMessage();

        if ($driverCode === 1062 && str_contains($message, 'sponsorship_allocations_reversed_unique')) {
            return true;
        }

        if (
            in_array($driverCode, [19, 2067], true)
            && str_contains($message, 'UNIQUE constraint failed: sponsorship_allocations.reversed_allocation_id')
        ) {
            return true;
        }

        return false;
    }
}
