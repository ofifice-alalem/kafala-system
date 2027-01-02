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

        $ledgerTotals = DB::table('sponsor_account_transactions')
            ->where('sponsor_id', $sponsorId)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN direction = 'credit' THEN amount ELSE 0 END), 0) AS total_credit,
                COALESCE(SUM(CASE WHEN direction = 'debit' THEN amount ELSE 0 END), 0) AS total_debit
            ")
            ->first();

        $totalCredit = $this->normalizeDecimal($ledgerTotals?->total_credit ?? '0.00');
        $totalDebit = $this->normalizeDecimal($ledgerTotals?->total_debit ?? '0.00');
        $ledgerBalance = bcsub($totalCredit, $totalDebit, 2);

        $pendingSum = DB::table('sponsor_balance_dispositions')
            ->where('sponsor_id', $sponsorId)
            ->where('status', 'pending')
            ->selectRaw('COALESCE(SUM(amount), 0) AS total_pending')
            ->value('total_pending');

        $pendingReserved = $this->normalizeDecimal($pendingSum ?? '0.00');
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

        if (str_contains($str, 'E') || str_contains($str, 'e')) {
            return number_format((float) $str, 2, '.', '');
        }

        return bcadd($str, '0.00', 2);
    }
}
