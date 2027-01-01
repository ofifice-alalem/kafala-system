<?php

namespace App\Services;

use App\Models\Orphan;
use Illuminate\Support\Facades\DB;

/**
 * Central Phase 04 service for orphan entitlements, disbursements, and reversals.
 *
 * S1 provides the authoritative read contract entitlements():
 * - allocated_total              = SUM(receipt_items.orphan_share) for active base + top_up lines
 * - disbursed_total              = SUM(disbursement_items.amount) for active lines of posted non-reversal disbursements
 * - available_restricted_balance = bcsub(allocated_total, disbursed_total, 2) [never clamped to zero]
 *
 * Calling write operations (S2) own DB::transaction() and MUST lock the orphan row via lockForUpdate() first.
 */
class DisbursementService
{
    /**
     * @return array{allocated_total: string, disbursed_total: string, available_restricted_balance: string}
     */
    public function entitlements(int|Orphan $orphan): array
    {
        $orphanId = $orphan instanceof Orphan ? $orphan->id : $orphan;

        $allocatedTotal = '0.00';
        $allocatedRows = DB::table('receipt_items')
            ->where('orphan_id', $orphanId)
            ->where('is_active', 1)
            ->orderBy('id')
            ->pluck('orphan_share');

        foreach ($allocatedRows as $share) {
            $allocatedTotal = bcadd($allocatedTotal, $this->normalizeDecimal($share), 2);
        }

        $disbursedTotal = '0.00';
        $disbursedRows = DB::table('disbursement_items')
            ->join('disbursements', 'disbursements.id', '=', 'disbursement_items.disbursement_id')
            ->where('disbursements.orphan_id', $orphanId)
            ->where('disbursements.status', 'posted')
            ->whereNull('disbursements.reversed_disbursement_id')
            ->where('disbursement_items.is_active', 1)
            ->orderBy('disbursement_items.id')
            ->pluck('disbursement_items.amount');

        foreach ($disbursedRows as $amount) {
            $disbursedTotal = bcadd($disbursedTotal, $this->normalizeDecimal($amount), 2);
        }

        // Return actual BCMath difference without clamping negative values (m-3).
        $availableRestrictedBalance = bcsub($allocatedTotal, $disbursedTotal, 2);

        return [
            'allocated_total' => $allocatedTotal,
            'disbursed_total' => $disbursedTotal,
            'available_restricted_balance' => $availableRestrictedBalance,
        ];
    }

    private function normalizeDecimal(mixed $value): string
    {
        $str = trim((string) $value);
        if ($str === '') {
            return '0.00';
        }

        return bcadd($str, '0.00', 2);
    }
}
