<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreExpenseCategoryRequest;
use App\Http\Requests\UpdateExpenseCategoryRequest;
use App\Models\ExpenseCategory;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseCategoryController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ExpenseCategory::class);

        $categories = ExpenseCategory::query()
            ->orderBy('name')
            ->paginate(30, [
                'id',
                'code',
                'name',
                'description',
                'is_aggregate_salary',
                'deduct_from_sponsorship',
                'sponsorship_deduction_amount',
                'is_active',
                'created_at',
                'updated_at',
            ])
            ->withQueryString();

        return Inertia::render('Expenses/Categories', [
            'categories' => $categories,
            'activeDeductionTotal' => ExpenseCategory::activeSponsorshipDeductionTotal(),
        ]);
    }

    public function store(StoreExpenseCategoryRequest $request): RedirectResponse
    {
        Gate::authorize('create', ExpenseCategory::class);

        $validated = $request->validated();
        $user = $request->user();

        DB::transaction(function () use ($validated, $user, $request): void {
            $deduct = (bool) ($validated['deduct_from_sponsorship'] ?? false);
            $category = ExpenseCategory::create([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'is_aggregate_salary' => (bool) ($validated['is_aggregate_salary'] ?? false),
                'deduct_from_sponsorship' => $deduct,
                'sponsorship_deduction_amount' => $deduct ? ($validated['sponsorship_deduction_amount'] ?? null) : null,
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);

            AuditLogger::log(
                action: 'expense_category.created',
                entityType: 'expense_category',
                entityId: $category->id,
                oldValues: null,
                newValues: $category->only([
                    'code',
                    'name',
                    'description',
                    'is_aggregate_salary',
                    'deduct_from_sponsorship',
                    'sponsorship_deduction_amount',
                    'is_active',
                ]),
                userId: $user->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم إضافة بند المصروف بنجاح.');
    }

    public function update(UpdateExpenseCategoryRequest $request, ExpenseCategory $expenseCategory): RedirectResponse
    {
        Gate::authorize('update', $expenseCategory);

        $validated = $request->validated();
        $user = $request->user();

        DB::transaction(function () use ($expenseCategory, $validated, $user, $request): void {
            $locked = ExpenseCategory::query()
                ->whereKey($expenseCategory->id)
                ->lockForUpdate()
                ->firstOrFail();

            $auditFields = [
                'name',
                'description',
                'is_aggregate_salary',
                'deduct_from_sponsorship',
                'sponsorship_deduction_amount',
                'is_active',
            ];
            $oldValues = $locked->only($auditFields);

            $updates = $validated;
            if (array_key_exists('deduct_from_sponsorship', $updates) && ! (bool) $updates['deduct_from_sponsorship']) {
                $updates['sponsorship_deduction_amount'] = null;
            }

            $locked->fill($updates)->save();

            AuditLogger::log(
                action: 'expense_category.updated',
                entityType: 'expense_category',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: $locked->only($auditFields),
                userId: $user->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم تحديث بند المصروف بنجاح.');
    }
}
