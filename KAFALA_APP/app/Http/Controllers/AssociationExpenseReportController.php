<?php

namespace App\Http\Controllers;

use App\Models\AssociationExpense;
use App\Models\ExpenseCategory;
use App\Support\BusinessTimezone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AssociationExpenseReportController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AssociationExpense::class);

        $defaultYear = (int) BusinessTimezone::now()->year;
        $year = $request->filled('year') ? (int) $request->input('year') : $defaultYear;

        if ($year < 2000 || $year > 2100) {
            $year = $defaultYear;
        }

        // Aggregate strictly in SQL: posted original expense rows only (never reversal rows or reversed originals).
        $aggregates = DB::table('association_expenses')
            ->where('billing_year', $year)
            ->where('status', 'posted')
            ->whereNull('reversed_expense_id')
            ->selectRaw('expense_category_id, billing_month, SUM(amount) AS total_amount, COUNT(*) AS entry_count')
            ->groupBy('expense_category_id', 'billing_month')
            ->get();

        $byCategoryMonth = [];
        $countByCategoryMonth = [];
        $categoryIdsWithData = [];

        foreach ($aggregates as $agg) {
            $catId = (int) $agg->expense_category_id;
            $month = (int) $agg->billing_month;
            $categoryIdsWithData[$catId] = true;

            $byCategoryMonth[$catId][$month] = $this->normalizeDecimal($agg->total_amount);
            $countByCategoryMonth[$catId][$month] = (int) $agg->entry_count;
        }

        $categories = ExpenseCategory::query()
            ->where(function ($query) use ($categoryIdsWithData): void {
                $query->where('is_active', true);
                if ($categoryIdsWithData !== []) {
                    $query->orWhereIn('id', array_keys($categoryIdsWithData));
                }
            })
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'code', 'name', 'is_aggregate_salary', 'is_active']);

        $monthlyTotals = array_fill(1, 12, '0.00');
        $grandTotal = '0.00';
        $grandCount = 0;
        $rows = [];

        foreach ($categories as $category) {
            $months = [];
            $counts = [];
            $annualTotal = '0.00';
            $annualCount = 0;

            for ($m = 1; $m <= 12; $m++) {
                $val = $byCategoryMonth[$category->id][$m] ?? '0.00';
                $cnt = $countByCategoryMonth[$category->id][$m] ?? 0;

                $months[$m] = $val;
                $counts[$m] = $cnt;
                $annualTotal = bcadd($annualTotal, $val, 2);
                $annualCount += $cnt;
                $monthlyTotals[$m] = bcadd($monthlyTotals[$m], $val, 2);
            }

            $rows[] = [
                'category_id' => $category->id,
                'code' => $category->code,
                'name' => $category->name,
                'is_aggregate_salary' => $category->is_aggregate_salary,
                'is_active' => $category->is_active,
                'months' => $months,
                'counts' => $counts,
                'annual_total' => $annualTotal,
                'annual_count' => $annualCount,
            ];

            $grandTotal = bcadd($grandTotal, $annualTotal, 2);
            $grandCount += $annualCount;
        }

        $availableYears = DB::table('association_expenses')
            ->where('status', 'posted')
            ->whereNull('reversed_expense_id')
            ->select('billing_year')
            ->distinct()
            ->orderByDesc('billing_year')
            ->limit(50)
            ->pluck('billing_year')
            ->map(fn ($y) => (int) $y)
            ->values()
            ->all();

        if (! in_array($year, $availableYears, true)) {
            $availableYears[] = $year;
            rsort($availableYears);
        }

        return Inertia::render('Expenses/Reports', [
            'year' => $year,
            'availableYears' => $availableYears,
            'rows' => $rows,
            'monthlyTotals' => $monthlyTotals,
            'grandTotal' => $grandTotal,
            'grandCount' => $grandCount,
        ]);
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
