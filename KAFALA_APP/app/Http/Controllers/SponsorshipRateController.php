<?php

namespace App\Http\Controllers;

use App\Http\Requests\Rates\StoreSponsorshipRateRequest;
use App\Http\Requests\Rates\UpdateSponsorshipRateRequest;
use App\Models\AgeBracket;
use App\Models\ExpenseCategory;
use App\Models\SponsorshipRate;
use App\Services\SponsorshipRateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SponsorshipRateController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', SponsorshipRate::class);

        $bracketId = $request->query('age_bracket_id');
        $approvalStatus = trim((string) $request->query('approval_status', ''));

        $paginator = SponsorshipRate::query()
            ->with([
                'ageBracket:id,name,min_age_years,max_age_years,gender_scope',
                'creator:id,name',
                'lastModifier:id,name',
                'approver:id,name',
                'canceller:id,name',
                'items.expenseCategory:id,name',
            ])
            ->when(is_numeric($bracketId), fn ($q) => $q->where('age_bracket_id', (int) $bracketId))
            ->when($approvalStatus === 'approved', fn ($q) => $q->whereNotNull('approved_by'))
            ->when($approvalStatus === 'pending', fn ($q) => $q->whereNull('approved_by')->whereNull('cancelled_at'))
            ->when($approvalStatus === 'cancelled', fn ($q) => $q->whereNotNull('cancelled_at'))
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $rates = $paginator->through(fn (SponsorshipRate $rate) => [
            'id' => $rate->id,
            'age_bracket_id' => $rate->age_bracket_id,
            'age_bracket' => $rate->ageBracket ? [
                'id' => $rate->ageBracket->id,
                'name' => $rate->ageBracket->name,
                'min_age_years' => $rate->ageBracket->min_age_years,
                'max_age_years' => $rate->ageBracket->max_age_years,
                'gender_scope' => $rate->ageBracket->gender_scope,
            ] : null,
            'total_amount' => $rate->total_amount,
            'orphan_share' => $rate->orphan_share,
            'association_share' => $rate->association_share,
            'effective_from' => $rate->effective_from?->format('Y-m-d'),
            'effective_to' => $rate->effective_to?->format('Y-m-d'),
            'created_by' => $rate->created_by,
            'creator_name' => $rate->creator?->name,
            'last_modified_by' => $rate->last_modified_by,
            'last_modifier_name' => $rate->lastModifier?->name,
            'approved_by' => $rate->approved_by,
            'approver_name' => $rate->approver?->name,
            'approved_at' => $rate->approved_at?->toISOString(),
            'is_approved' => $rate->isApproved(),
            'is_cancelled' => $rate->isCancelled(),
            'cancelled_by_name' => $rate->canceller?->name,
            'cancel_reason' => $rate->cancel_reason,
            'superseded_by_rate_id' => $rate->superseded_by_rate_id,
            'notes' => $rate->notes,
            'items' => $rate->items->map(fn ($item) => [
                'expense_category_id' => $item->expense_category_id,
                'category_name' => $item->expenseCategory?->name,
                'amount' => $item->amount,
            ])->values()->all(),
        ]);

        $ageBrackets = AgeBracket::query()
            ->orderBy('min_age_years')
            ->orderBy('id')
            ->limit(100)
            ->get(['id', 'name', 'min_age_years', 'max_age_years', 'is_active'])
            ->map(fn (AgeBracket $bracket) => [
                'id' => $bracket->id,
                'name' => $bracket->name,
                'min_age_years' => $bracket->min_age_years,
                'max_age_years' => $bracket->max_age_years,
                'is_active' => $bracket->is_active,
            ])
            ->values()
            ->all();

        $expenseCategories = ExpenseCategory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name'])
            ->map(fn (ExpenseCategory $cat) => [
                'id' => $cat->id,
                'name' => $cat->name,
            ])
            ->values()
            ->all();

        return Inertia::render('SponsorshipRates/Index', [
            'rates' => $rates,
            'ageBrackets' => $ageBrackets,
            'expenseCategories' => $expenseCategories,
            'filters' => [
                'age_bracket_id' => is_numeric($bracketId) ? (string) (int) $bracketId : '',
                'approval_status' => $approvalStatus,
            ],
        ]);
    }

    public function store(StoreSponsorshipRateRequest $request, SponsorshipRateService $service): RedirectResponse
    {
        $service->createPending(
            data: $request->validated(),
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        return back()->with('success', 'تم إنشاء مسودة التسعيرة بنجاح بانتظار الاعتماد.');
    }

    public function update(UpdateSponsorshipRateRequest $request, SponsorshipRate $rate, SponsorshipRateService $service): RedirectResponse
    {
        $service->updatePending(
            rate: $rate,
            data: $request->validated(),
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        return back()->with('success', 'تم تحديث مسودة التسعيرة بنجاح.');
    }

    public function approve(Request $request, SponsorshipRate $rate, SponsorshipRateService $service): RedirectResponse
    {
        Gate::authorize('approve', $rate);

        $service->approve(
            rate: $rate,
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        return back()->with('success', 'تم اعتماد التسعيرة بنجاح وإلغاء أي مسودات أخرى لنفس الفئة.');
    }

    public function cancel(Request $request, SponsorshipRate $rate, SponsorshipRateService $service): RedirectResponse
    {
        $user = $request->user();
        if ($user === null || (! $user->hasPermission('rates.approve') && ! $user->hasPermission('rates.manage'))) {
            abort(403);
        }

        $validated = $request->validate([
            'cancel_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $service->cancel(
            rate: $rate,
            reason: $validated['cancel_reason'] ?? null,
            actor: $user,
            ipAddress: $request->ip(),
        );

        return back()->with('success', 'تم رفض / إلغاء مسودة التسعيرة بنجاح.');
    }
}
