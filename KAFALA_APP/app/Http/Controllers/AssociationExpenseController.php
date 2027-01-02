<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReverseAssociationExpenseRequest;
use App\Http\Requests\StoreAssociationExpenseRequest;
use App\Models\AssociationExpense;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Services\AssociationExpenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AssociationExpenseController extends Controller
{
    public function __construct(
        private readonly AssociationExpenseService $expenseService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AssociationExpense::class);

        $query = AssociationExpense::query()
            ->with([
                'category:id,code,name,is_aggregate_salary,is_active',
                'paymentMethod:id,name,is_active',
                'creator:id,name',
                'reversedExpense:id,voucher_number',
                'reversal:id,reversed_expense_id,voucher_number',
            ])
            ->orderByDesc('billing_year')
            ->orderByDesc('billing_month')
            ->orderByDesc('id');

        if ($request->filled('billing_year')) {
            $query->where('billing_year', (int) $request->input('billing_year'));
        }

        if ($request->filled('billing_month')) {
            $query->where('billing_month', (int) $request->input('billing_month'));
        }

        if ($request->filled('expense_category_id')) {
            $query->where('expense_category_id', (int) $request->input('expense_category_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        $expenses = $query->paginate(20)->withQueryString();

        return Inertia::render('Expenses/Index', [
            'expenses' => $expenses,
            'categories' => ExpenseCategory::query()
                ->orderBy('name')
                ->limit(200)
                ->get(['id', 'code', 'name', 'is_aggregate_salary', 'is_active']),
            'paymentMethods' => PaymentMethod::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->limit(100)
                ->get(['id', 'name']),
            'availableBalance' => $this->expenseService->availableAssociationGeneralBalance(),
            'filters' => $request->only(['billing_year', 'billing_month', 'expense_category_id', 'status']),
        ]);
    }

    public function store(StoreAssociationExpenseRequest $request): RedirectResponse
    {
        Gate::authorize('create', AssociationExpense::class);

        $expense = $this->expenseService->record(
            data: $request->validated(),
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        return back()->with('success', "تم تسجيل المصروف برقم سند {$expense->voucher_number}.");
    }

    public function reverse(ReverseAssociationExpenseRequest $request, AssociationExpense $expense): RedirectResponse
    {
        Gate::authorize('reverse', $expense);

        $reversal = $this->expenseService->reverse(
            expense: $expense,
            reason: (string) $request->validated('reversal_reason'),
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        return back()->with('success', "تم عكس المصروف بنجاح بسند رقم {$reversal->voucher_number}.");
    }
}
