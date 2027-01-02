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
            ->paginate(30, ['id', 'code', 'name', 'description', 'is_aggregate_salary', 'is_active', 'created_at', 'updated_at'])
            ->withQueryString();

        return Inertia::render('Expenses/Categories', [
            'categories' => $categories,
        ]);
    }

    public function store(StoreExpenseCategoryRequest $request): RedirectResponse
    {
        Gate::authorize('create', ExpenseCategory::class);

        $validated = $request->validated();
        $user = $request->user();

        DB::transaction(function () use ($validated, $user, $request): void {
            $category = ExpenseCategory::create([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'is_aggregate_salary' => (bool) ($validated['is_aggregate_salary'] ?? false),
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);

            AuditLogger::log(
                action: 'expense_category.created',
                entityType: 'expense_category',
                entityId: $category->id,
                oldValues: null,
                newValues: $category->only(['code', 'name', 'description', 'is_aggregate_salary', 'is_active']),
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

            $oldValues = $locked->only(['name', 'description', 'is_aggregate_salary', 'is_active']);

            $locked->fill($validated)->save();

            AuditLogger::log(
                action: 'expense_category.updated',
                entityType: 'expense_category',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: $locked->only(['name', 'description', 'is_aggregate_salary', 'is_active']),
                userId: $user->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم تحديث بند المصروف بنجاح.');
    }
}
