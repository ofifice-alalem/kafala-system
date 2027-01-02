<?php

namespace App\Services;

use App\Support\BusinessTimezone;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Authoritative read-only query service for all 8 Phase 07 reports.
 *
 * - Strictly obeys bounded reads (paginate / chunkById).
 * - Never exposes permission-gated families.notes.
 * - Active-only totals exclude reversed originals and reversal rows.
 */
class ReportQueryService
{
    public const ALLOWED_KEYS = [
        'orphans',
        'sponsors',
        'sponsor-accounts',
        'allocations',
        'deposits',
        'uncovered-months',
        'expenses',
        'in-kind',
    ];

    /**
     * @param  array<string, mixed>  $filters
     * @return array{rows: LengthAwarePaginator, summary: array<string, string|int>}
     */
    public function paginate(string $reportKey, array $filters = [], int $perPage = 25): array
    {
        return match ($reportKey) {
            'orphans' => $this->orphansReport($filters, $perPage),
            'sponsors' => $this->sponsorsReport($filters, $perPage),
            'sponsor-accounts' => $this->sponsorAccountsReport($filters, $perPage),
            'allocations' => $this->allocationsReport($filters, $perPage),
            'deposits' => $this->depositsReport($filters, $perPage),
            'uncovered-months' => $this->uncoveredMonthsReport($filters, $perPage),
            'expenses' => $this->expensesReport($filters, $perPage),
            'in-kind' => $this->inKindReport($filters, $perPage),
            default => abort(404),
        };
    }

    /**
     * Build the underlying query builder for bounded export streaming (used in S3).
     *
     * @param  array<string, mixed>  $filters
     */
    public function queryForExport(string $reportKey, array $filters = []): Builder
    {
        return match ($reportKey) {
            'orphans' => $this->orphansQuery($filters),
            'sponsors' => $this->sponsorsQuery($filters),
            'sponsor-accounts' => $this->sponsorAccountsQuery($filters),
            'allocations' => $this->allocationsQuery($filters),
            'deposits' => $this->depositsQuery($filters),
            'uncovered-months' => $this->uncoveredMonthsQuery($filters),
            'expenses' => $this->expensesQuery($filters),
            'in-kind' => $this->inKindQuery($filters),
            default => abort(404),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function orphansQuery(array $filters): Builder
    {
        $allocSub = DB::table('receipt_items')
            ->where('is_active', 1)
            ->selectRaw('orphan_id, COALESCE(SUM(orphan_share), 0) AS allocated_total')
            ->groupBy('orphan_id');

        $disbSub = DB::table('disbursement_items')
            ->join('disbursements', 'disbursements.id', '=', 'disbursement_items.disbursement_id')
            ->where('disbursements.status', 'posted')
            ->whereNull('disbursements.reversed_disbursement_id')
            ->where('disbursement_items.is_active', 1)
            ->selectRaw('disbursements.orphan_id, COALESCE(SUM(disbursement_items.amount), 0) AS disbursed_total')
            ->groupBy('disbursements.orphan_id');

        $query = DB::table('orphans')
            ->join('families', 'families.id', '=', 'orphans.family_id')
            ->leftJoinSub($allocSub, 'a', 'a.orphan_id', '=', 'orphans.id')
            ->leftJoinSub($disbSub, 'd', 'd.orphan_id', '=', 'orphans.id')
            ->selectRaw('
                orphans.id,
                orphans.orphan_code,
                orphans.full_name,
                orphans.gender,
                orphans.benefit_status,
                orphans.sponsorship_status,
                families.family_code,
                families.family_name,
                COALESCE(a.allocated_total, 0) AS allocated_total,
                COALESCE(d.disbursed_total, 0) AS disbursed_total,
                (COALESCE(a.allocated_total, 0) - COALESCE(d.disbursed_total, 0)) AS restricted_balance
            ')
            ->orderBy('orphans.id');

        if (! empty($filters['sponsorship_status'])) {
            $query->where('orphans.sponsorship_status', (string) $filters['sponsorship_status']);
        }

        if (! empty($filters['benefit_status'])) {
            $query->where('orphans.benefit_status', (string) $filters['benefit_status']);
        }

        if (! empty($filters['has_restricted_balance'])) {
            $query->whereRaw('(COALESCE(a.allocated_total, 0) - COALESCE(d.disbursed_total, 0)) > 0');
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{rows: LengthAwarePaginator, summary: array<string, string|int>}
     */
    private function orphansReport(array $filters, int $perPage): array
    {
        $base = $this->orphansQuery($filters);
        $totals = DB::query()
            ->fromSub(clone $base, 'sub')
            ->selectRaw('COUNT(*) AS total_count, COALESCE(SUM(restricted_balance), 0) AS total_restricted')
            ->first();

        $paginator = $base->paginate($perPage)->withQueryString();
        $paginator->through(function ($row) {
            $row->allocated_total = $this->normalizeDecimal($row->allocated_total);
            $row->disbursed_total = $this->normalizeDecimal($row->disbursed_total);
            $row->restricted_balance = $this->normalizeDecimal($row->restricted_balance);

            return $row;
        });

        return [
            'rows' => $paginator,
            'summary' => [
                'total_count' => (int) ($totals?->total_count ?? 0),
                'total_restricted' => $this->normalizeDecimal($totals?->total_restricted ?? '0.00'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function sponsorsQuery(array $filters): Builder
    {
        $activeSponsorshipsSub = DB::table('sponsorships')
            ->where('status', 'active')
            ->selectRaw('sponsor_id, COUNT(*) AS active_sponsorships_count')
            ->groupBy('sponsor_id');

        $query = DB::table('sponsors')
            ->leftJoinSub($activeSponsorshipsSub, 'sp', 'sp.sponsor_id', '=', 'sponsors.id')
            ->selectRaw('
                sponsors.id,
                sponsors.sponsor_code,
                sponsors.full_name,
                sponsors.sponsor_type,
                sponsors.phone,
                sponsors.status,
                COALESCE(sp.active_sponsorships_count, 0) AS active_sponsorships_count
            ')
            ->orderBy('sponsors.id');

        if (! empty($filters['status'])) {
            $query->where('sponsors.status', (string) $filters['status']);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{rows: LengthAwarePaginator, summary: array<string, string|int>}
     */
    private function sponsorsReport(array $filters, int $perPage): array
    {
        $base = $this->sponsorsQuery($filters);
        $totals = DB::query()
            ->fromSub(clone $base, 'sub')
            ->selectRaw('COUNT(*) AS total_count, COALESCE(SUM(active_sponsorships_count), 0) AS total_active_sponsorships')
            ->first();

        return [
            'rows' => $base->paginate($perPage)->withQueryString(),
            'summary' => [
                'total_count' => (int) ($totals?->total_count ?? 0),
                'total_active_sponsorships' => (int) ($totals?->total_active_sponsorships ?? 0),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function sponsorAccountsQuery(array $filters): Builder
    {
        $ledgerSub = DB::table('sponsor_account_transactions')
            ->selectRaw("
                sponsor_id,
                COALESCE(SUM(CASE WHEN direction = 'credit' THEN amount ELSE 0 END), 0) -
                COALESCE(SUM(CASE WHEN direction = 'debit' THEN amount ELSE 0 END), 0) AS ledger_balance
            ")
            ->groupBy('sponsor_id');

        $pendingSub = DB::table('sponsor_balance_dispositions')
            ->where('status', 'pending')
            ->selectRaw('sponsor_id, COALESCE(SUM(amount), 0) AS pending_reserved')
            ->groupBy('sponsor_id');

        $query = DB::table('sponsors')
            ->leftJoinSub($ledgerSub, 'l', 'l.sponsor_id', '=', 'sponsors.id')
            ->leftJoinSub($pendingSub, 'p', 'p.sponsor_id', '=', 'sponsors.id')
            ->selectRaw('
                sponsors.id,
                sponsors.sponsor_code,
                sponsors.full_name,
                sponsors.status,
                COALESCE(l.ledger_balance, 0) AS ledger_balance,
                COALESCE(p.pending_reserved, 0) AS pending_reserved,
                (COALESCE(l.ledger_balance, 0) - COALESCE(p.pending_reserved, 0)) AS available_to_spend
            ')
            ->orderBy('sponsors.id');

        if (! empty($filters['has_balance'])) {
            $query->whereRaw('COALESCE(l.ledger_balance, 0) > 0');
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{rows: LengthAwarePaginator, summary: array<string, string|int>}
     */
    private function sponsorAccountsReport(array $filters, int $perPage): array
    {
        $base = $this->sponsorAccountsQuery($filters);
        $totals = DB::query()
            ->fromSub(clone $base, 'sub')
            ->selectRaw('
                COUNT(*) AS total_count,
                COALESCE(SUM(ledger_balance), 0) AS total_ledger,
                COALESCE(SUM(pending_reserved), 0) AS total_pending,
                COALESCE(SUM(available_to_spend), 0) AS total_available
            ')
            ->first();

        $paginator = $base->paginate($perPage)->withQueryString();
        $paginator->through(function ($row) {
            $row->ledger_balance = $this->normalizeDecimal($row->ledger_balance);
            $row->pending_reserved = $this->normalizeDecimal($row->pending_reserved);
            $row->available_to_spend = $this->normalizeDecimal($row->available_to_spend);

            return $row;
        });

        return [
            'rows' => $paginator,
            'summary' => [
                'total_count' => (int) ($totals?->total_count ?? 0),
                'total_ledger' => $this->normalizeDecimal($totals?->total_ledger ?? '0.00'),
                'total_pending' => $this->normalizeDecimal($totals?->total_pending ?? '0.00'),
                'total_available' => $this->normalizeDecimal($totals?->total_available ?? '0.00'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function allocationsQuery(array $filters): Builder
    {
        $query = DB::table('sponsorship_allocations')
            ->join('sponsors', 'sponsors.id', '=', 'sponsorship_allocations.sponsor_id')
            ->whereNull('sponsorship_allocations.reversed_allocation_id')
            ->select([
                'sponsorship_allocations.id',
                'sponsorship_allocations.allocation_number',
                'sponsorship_allocations.posted_at',
                'sponsorship_allocations.total_amount',
                'sponsorship_allocations.orphan_share_total',
                'sponsorship_allocations.association_share_total',
                'sponsorship_allocations.status',
                'sponsors.sponsor_code',
                'sponsors.full_name AS sponsor_name',
            ])
            ->orderByDesc('sponsorship_allocations.id');

        if (! empty($filters['status'])) {
            $query->where('sponsorship_allocations.status', (string) $filters['status']);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('sponsorship_allocations.posted_at', '>=', (string) $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('sponsorship_allocations.posted_at', '<=', (string) $filters['date_to']);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{rows: LengthAwarePaginator, summary: array<string, string|int>}
     */
    private function allocationsReport(array $filters, int $perPage): array
    {
        $base = $this->allocationsQuery($filters);
        // Active posted allocations only count in totals (reversed rows have 0 effect on total).
        $totals = DB::query()
            ->fromSub(clone $base, 'sub')
            ->selectRaw("
                COUNT(*) AS total_count,
                COALESCE(SUM(CASE WHEN status = 'posted' THEN total_amount ELSE 0 END), 0) AS active_total,
                COALESCE(SUM(CASE WHEN status = 'posted' THEN orphan_share_total ELSE 0 END), 0) AS active_orphan_share,
                COALESCE(SUM(CASE WHEN status = 'posted' THEN association_share_total ELSE 0 END), 0) AS active_association_share
            ")
            ->first();

        $paginator = $base->paginate($perPage)->withQueryString();
        $paginator->through(function ($row) {
            $row->total_amount = $this->normalizeDecimal($row->total_amount);
            $row->orphan_share_total = $this->normalizeDecimal($row->orphan_share_total);
            $row->association_share_total = $this->normalizeDecimal($row->association_share_total);

            return $row;
        });

        return [
            'rows' => $paginator,
            'summary' => [
                'total_count' => (int) ($totals?->total_count ?? 0),
                'active_total' => $this->normalizeDecimal($totals?->active_total ?? '0.00'),
                'active_orphan_share' => $this->normalizeDecimal($totals?->active_orphan_share ?? '0.00'),
                'active_association_share' => $this->normalizeDecimal($totals?->active_association_share ?? '0.00'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function depositsQuery(array $filters): Builder
    {
        $query = DB::table('receipts')
            ->join('sponsors', 'sponsors.id', '=', 'receipts.sponsor_id')
            ->join('payment_methods', 'payment_methods.id', '=', 'receipts.payment_method_id')
            ->whereNull('receipts.reversed_receipt_id')
            ->select([
                'receipts.id',
                'receipts.receipt_number',
                'receipts.payment_date',
                'receipts.total_amount',
                'receipts.status',
                'sponsors.sponsor_code',
                'sponsors.full_name AS sponsor_name',
                'payment_methods.name AS payment_method_name',
            ])
            ->orderByDesc('receipts.payment_date')
            ->orderByDesc('receipts.id');

        if (! empty($filters['status'])) {
            $query->where('receipts.status', (string) $filters['status']);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('receipts.payment_date', '>=', (string) $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('receipts.payment_date', '<=', (string) $filters['date_to']);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{rows: LengthAwarePaginator, summary: array<string, string|int>}
     */
    private function depositsReport(array $filters, int $perPage): array
    {
        $base = $this->depositsQuery($filters);
        // Reversed deposits show in the table for auditability but contribute 0.00 to active_total.
        $totals = DB::query()
            ->fromSub(clone $base, 'sub')
            ->selectRaw("
                COUNT(*) AS total_count,
                COALESCE(SUM(CASE WHEN status = 'posted' THEN total_amount ELSE 0 END), 0) AS active_total
            ")
            ->first();

        $paginator = $base->paginate($perPage)->withQueryString();
        $paginator->through(function ($row) {
            $row->total_amount = $this->normalizeDecimal($row->total_amount);

            return $row;
        });

        return [
            'rows' => $paginator,
            'summary' => [
                'total_count' => (int) ($totals?->total_count ?? 0),
                'active_total' => $this->normalizeDecimal($totals?->active_total ?? '0.00'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function uncoveredMonthsQuery(array $filters): Builder
    {
        $now = BusinessTimezone::now();
        $year = ! empty($filters['year']) ? (int) $filters['year'] : (int) $now->year;
        $month = ! empty($filters['month']) ? (int) $filters['month'] : (int) $now->month;
        $monthStart = sprintf('%04d-%02d-01', $year, $month);

        $paidMonthSub = DB::table('receipt_items')
            ->where('billing_year', $year)
            ->where('billing_month', $month)
            ->where('is_active', 1)
            ->selectRaw('orphan_id, COALESCE(SUM(total_amount), 0) AS paid_total')
            ->groupBy('orphan_id');

        $effectiveRateSql = '(
            SELECT sr.total_amount
            FROM sponsorship_rates sr
            WHERE sr.age_bracket_id = COALESCE(orphans.current_age_bracket_id, sponsorships.age_bracket_id)
              AND sr.approved_by IS NOT NULL
              AND DATE(sr.effective_from) <= ?
              AND (sr.effective_to IS NULL OR DATE(sr.effective_to) >= ?)
            ORDER BY DATE(sr.effective_from) DESC, sr.id DESC
            LIMIT 1
        )';

        return DB::table('sponsorships')
            ->join('orphans', 'orphans.id', '=', 'sponsorships.orphan_id')
            ->join('sponsors', 'sponsors.id', '=', 'sponsorships.sponsor_id')
            ->leftJoinSub($paidMonthSub, 'pm', 'pm.orphan_id', '=', 'sponsorships.orphan_id')
            ->where('sponsorships.status', 'active')
            ->where('orphans.benefit_status', '!=', 'terminated')
            ->where(function ($q) use ($year, $month): void {
                $q->whereNull('sponsorships.start_billing_year')
                    ->orWhere('sponsorships.start_billing_year', '<', $year)
                    ->orWhere(function ($sub) use ($year, $month): void {
                        $sub->where('sponsorships.start_billing_year', '=', $year)
                            ->where('sponsorships.start_billing_month', '<=', $month);
                    });
            })
            ->whereRaw("(COALESCE(pm.paid_total, 0) <= 0 OR COALESCE(pm.paid_total, 0) < COALESCE({$effectiveRateSql}, 0))", [$monthStart, $monthStart])
            ->selectRaw("
                sponsorships.id,
                orphans.orphan_code,
                orphans.full_name AS orphan_name,
                sponsors.sponsor_code,
                sponsors.full_name AS sponsor_name,
                sponsors.phone AS sponsor_phone,
                COALESCE(pm.paid_total, 0) AS paid_amount,
                COALESCE({$effectiveRateSql}, 0) AS required_amount,
                ? AS target_year,
                ? AS target_month
            ", [$monthStart, $monthStart, $year, $month])
            ->orderBy('sponsorships.id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{rows: LengthAwarePaginator, summary: array<string, string|int>}
     */
    private function uncoveredMonthsReport(array $filters, int $perPage): array
    {
        $now = BusinessTimezone::now();
        $year = ! empty($filters['year']) ? (int) $filters['year'] : (int) $now->year;
        $month = ! empty($filters['month']) ? (int) $filters['month'] : (int) $now->month;

        $base = $this->uncoveredMonthsQuery($filters);
        $totalCount = (int) (clone $base)->count();

        $paginator = $base->paginate($perPage)->withQueryString();
        $paginator->through(function ($row) {
            $row->paid_amount = $this->normalizeDecimal($row->paid_amount);
            $row->required_amount = $this->normalizeDecimal($row->required_amount);

            return $row;
        });

        return [
            'rows' => $paginator,
            'summary' => [
                'total_count' => $totalCount,
                'target_year' => $year,
                'target_month' => $month,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function expensesQuery(array $filters): Builder
    {
        $query = DB::table('association_expenses')
            ->join('expense_categories', 'expense_categories.id', '=', 'association_expenses.expense_category_id')
            ->join('payment_methods', 'payment_methods.id', '=', 'association_expenses.payment_method_id')
            ->where('association_expenses.status', 'posted')
            ->whereNull('association_expenses.reversed_expense_id')
            ->select([
                'association_expenses.id',
                'association_expenses.voucher_number',
                'association_expenses.billing_year',
                'association_expenses.billing_month',
                'association_expenses.payment_date',
                'association_expenses.amount',
                'association_expenses.notes',
                'expense_categories.name AS category_name',
                'payment_methods.name AS payment_method_name',
            ])
            ->orderByDesc('association_expenses.billing_year')
            ->orderByDesc('association_expenses.billing_month')
            ->orderByDesc('association_expenses.id');

        if (! empty($filters['year'])) {
            $query->where('association_expenses.billing_year', (int) $filters['year']);
        }

        if (! empty($filters['month'])) {
            $query->where('association_expenses.billing_month', (int) $filters['month']);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{rows: LengthAwarePaginator, summary: array<string, string|int>}
     */
    private function expensesReport(array $filters, int $perPage): array
    {
        $base = $this->expensesQuery($filters);
        $totals = DB::query()
            ->fromSub(clone $base, 'sub')
            ->selectRaw('COUNT(*) AS total_count, COALESCE(SUM(amount), 0) AS total_amount')
            ->first();

        $paginator = $base->paginate($perPage)->withQueryString();
        $paginator->through(function ($row) {
            $row->amount = $this->normalizeDecimal($row->amount);

            return $row;
        });

        return [
            'rows' => $paginator,
            'summary' => [
                'total_count' => (int) ($totals?->total_count ?? 0),
                'total_amount' => $this->normalizeDecimal($totals?->total_amount ?? '0.00'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function inKindQuery(array $filters): Builder
    {
        $query = DB::table('in_kind_aid_disbursements')
            ->join('in_kind_aid_types', 'in_kind_aid_types.id', '=', 'in_kind_aid_disbursements.aid_type_id')
            ->join('families', 'families.id', '=', 'in_kind_aid_disbursements.family_id')
            ->leftJoin('orphans', 'orphans.id', '=', 'in_kind_aid_disbursements.orphan_id')
            ->select([
                'in_kind_aid_disbursements.id',
                'in_kind_aid_disbursements.disbursement_date',
                'in_kind_aid_disbursements.quantity',
                'in_kind_aid_disbursements.notes',
                'in_kind_aid_types.name AS aid_type_name',
                'in_kind_aid_types.unit AS aid_type_unit',
                'families.family_code',
                'families.family_name',
                'orphans.orphan_code',
                'orphans.full_name AS orphan_name',
            ])
            ->orderByDesc('in_kind_aid_disbursements.disbursement_date')
            ->orderByDesc('in_kind_aid_disbursements.id');

        if (! empty($filters['year'])) {
            $y = (int) $filters['year'];
            $query->whereBetween('in_kind_aid_disbursements.disbursement_date', ["{$y}-01-01", "{$y}-12-31"]);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{rows: LengthAwarePaginator, summary: array<string, string|int>}
     */
    private function inKindReport(array $filters, int $perPage): array
    {
        $base = $this->inKindQuery($filters);
        $totals = DB::query()
            ->fromSub(clone $base, 'sub')
            ->selectRaw('COUNT(*) AS total_count, COALESCE(SUM(quantity), 0) AS total_quantity')
            ->first();

        $paginator = $base->paginate($perPage)->withQueryString();
        $paginator->through(function ($row) {
            $row->quantity = $this->normalizeDecimal($row->quantity);

            return $row;
        });

        return [
            'rows' => $paginator,
            'summary' => [
                'total_count' => (int) ($totals?->total_count ?? 0),
                'total_quantity' => $this->normalizeDecimal($totals?->total_quantity ?? '0.00'),
            ],
        ];
    }

    private function normalizeDecimal(mixed $value): string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return '0.00';
        }

        if (str_contains($raw, 'E') || str_contains($raw, 'e')) {
            return number_format((float) $raw, 2, '.', '');
        }

        return bcadd($raw, '0.00', 2);
    }
}
