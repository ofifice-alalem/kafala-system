<?php

namespace App\Services;

use App\Models\Sponsor;
use Illuminate\Support\Facades\DB;

/**
 * Shared authoritative sponsor account balance contract (Phase 03 S1).
 *
 * Formulas (all exact BCMath decimal strings with scale 2):
 * - ledger_balance     = SUM(credit) - SUM(debit) from sponsor_account_transactions
 * - pending_reserved   = SUM(amount) from sponsor_balance_dispositions WHERE status = 'pending'
 * - available_to_spend = ledger_balance - pending_reserved
 *
 * Concurrency contract:
 * Calling services (S2-S5) own DB::transaction() and MUST lock the sponsors row
 * via lockForUpdate() BEFORE invoking forSponsor(). This service never opens a
 * transaction or alters lock ordering.
 */
class SponsorAccountBalance
{
    /**
     * @return array{ledger_balance: string, pending_reserved: string, available_to_spend: string}
     */
    public function forSponsor(int|Sponsor $sponsor): array
    {
        $sponsorId = $sponsor instanceof Sponsor ? $sponsor->id : $sponsor;

        $ledgerBalance = '0.00';

        $ledgerRows = DB::table('sponsor_account_transactions')
            ->where('sponsor_id', $sponsorId)
            ->orderBy('id')
            ->get(['direction', 'amount']);

        foreach ($ledgerRows as $row) {
            $amount = $this->normalizeDecimal($row->amount);
            $ledgerBalance = $row->direction === 'credit'
                ? bcadd($ledgerBalance, $amount, 2)
                : bcsub($ledgerBalance, $amount, 2);
        }

        $pendingReserved = '0.00';

        $pendingAmounts = DB::table('sponsor_balance_dispositions')
            ->where('sponsor_id', $sponsorId)
            ->where('status', 'pending')
            ->orderBy('id')
            ->pluck('amount');

        foreach ($pendingAmounts as $amount) {
            $pendingReserved = bcadd($pendingReserved, $this->normalizeDecimal($amount), 2);
        }

        $availableToSpend = bcsub($ledgerBalance, $pendingReserved, 2);

        return [
            'ledger_balance' => $ledgerBalance,
            'pending_reserved' => $pendingReserved,
            'available_to_spend' => $availableToSpend,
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
