<?php

namespace App\Http\Controllers;

use App\Http\Requests\Rates\StoreAgeBracketRequest;
use App\Http\Requests\Rates\UpdateAgeBracketRequest;
use App\Models\AgeBracket;
use App\Models\ExpenseCategory;
use App\Models\SponsorshipRate;
use App\Services\SponsorshipRateService;
use App\Support\AuditLogger;
use App\Support\BusinessTimezone;
use App\Support\DecimalHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AgeBracketController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AgeBracket::class);

        $search = trim((string) $request->query('search', ''));
        $genderScope = trim((string) $request->query('gender_scope', ''));

        $paginator = AgeBracket::query()
            ->when(in_array($genderScope, ['all', 'male', 'female'], true), fn ($q) => $q->where('gender_scope', $genderScope))
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('min_age_years')
            ->orderBy('id')
            ->paginate(30)
            ->withQueryString();

        $bracketIds = $paginator->getCollection()->pluck('id')->all();
        $today = BusinessTimezone::now()->format('Y-m-d');
        $activeRatesByBracket = [];
        $pendingRatesByBracket = [];

        if ($bracketIds !== []) {
            $activeRows = SponsorshipRate::query()
                ->whereIn('age_bracket_id', $bracketIds)
                ->whereNotNull('approved_by')
                ->whereDate('effective_from', '<=', $today)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today))
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->limit(200)
                ->get(['id', 'age_bracket_id', 'total_amount', 'orphan_share', 'association_share', 'effective_from']);

            foreach ($activeRows as $rate) {
                if (! isset($activeRatesByBracket[$rate->age_bracket_id])) {
                    $activeRatesByBracket[$rate->age_bracket_id] = [
                        'id' => $rate->id,
                        'total_amount' => $rate->total_amount,
                        'orphan_share' => $rate->orphan_share,
                        'association_share' => $rate->association_share,
                        'effective_from' => $rate->effective_from?->format('Y-m-d'),
                    ];
                }
            }

            $pendingRows = SponsorshipRate::query()
                ->whereIn('age_bracket_id', $bracketIds)
                ->whereNull('approved_by')
                ->whereNull('cancelled_at')
                ->orderByDesc('id')
                ->limit(200)
                ->get(['id', 'age_bracket_id', 'total_amount', 'effective_from']);

            foreach ($pendingRows as $rate) {
                if (! isset($pendingRatesByBracket[$rate->age_bracket_id])) {
                    $pendingRatesByBracket[$rate->age_bracket_id] = [
                        'id' => $rate->id,
                        'total_amount' => $rate->total_amount,
                        'effective_from' => $rate->effective_from?->format('Y-m-d'),
                    ];
                }
            }
        }

        $brackets = $paginator->through(fn (AgeBracket $bracket) => [
            'id' => $bracket->id,
            'name' => $bracket->name,
            'min_age_years' => $bracket->min_age_years,
            'max_age_years' => $bracket->max_age_years,
            'gender_scope' => $bracket->gender_scope,
            'ends_sponsorship_at_max' => $bracket->ends_sponsorship_at_max,
            'alert_months_before' => $bracket->alert_months_before,
            'is_active' => $bracket->is_active,
            'current_rate' => $activeRatesByBracket[$bracket->id] ?? null,
            'pending_rate' => $pendingRatesByBracket[$bracket->id] ?? null,
        ]);

        return Inertia::render('AgeBrackets/Index', [
            'brackets' => $brackets,
            'activeDeductionTotal' => ExpenseCategory::activeSponsorshipDeductionTotal(),
            'canManageRates' => $request->user()?->hasPermission('rates.manage') ?? false,
            'filters' => [
                'search' => $search,
                'gender_scope' => $genderScope,
            ],
        ]);
    }

    public function store(StoreAgeBracketRequest $request, SponsorshipRateService $rateService): RedirectResponse
    {
        $validated = $request->validated();
        $hasRate = isset($validated['rate_total_amount']) && $validated['rate_total_amount'] !== null && $validated['rate_total_amount'] !== '';

        if ($hasRate) {
            Gate::authorize('create', SponsorshipRate::class);
        }

        $data = [
            'name' => $validated['name'],
            'min_age_years' => (int) $validated['min_age_years'],
            'max_age_years' => $validated['max_age_years'] !== null ? (int) $validated['max_age_years'] : null,
            'gender_scope' => $validated['gender_scope'],
            'ends_sponsorship_at_max' => (bool) ($validated['ends_sponsorship_at_max'] ?? false),
            'alert_months_before' => (int) $validated['alert_months_before'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ];

        $rateCreated = false;

        DB::transaction(function () use ($data, $validated, $hasRate, $rateService, $request, &$rateCreated): void {
            $bracket = AgeBracket::create($data);

            AuditLogger::log(
                action: 'age_bracket.created',
                entityType: 'age_bracket',
                entityId: $bracket->id,
                oldValues: null,
                newValues: $bracket->only(array_keys($data)),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );

            if ($hasRate) {
                $this->createRateDraftForBracket(
                    bracket: $bracket,
                    totalRaw: $validated['rate_total_amount'],
                    effectiveFrom: (string) $validated['rate_effective_from'],
                    rateService: $rateService,
                    request: $request,
                );
                $rateCreated = true;
            }
        });

        return back()->with(
            'success',
            $rateCreated
                ? 'تم إنشاء الفئة العمرية وتسعيرتها (مسودة بانتظار الاعتماد).'
                : 'تم إنشاء الفئة العمرية بنجاح.',
        );
    }

    public function update(UpdateAgeBracketRequest $request, AgeBracket $ageBracket, SponsorshipRateService $rateService): RedirectResponse
    {
        $validated = $request->validated();
        $hasRate = isset($validated['rate_total_amount']) && $validated['rate_total_amount'] !== null && $validated['rate_total_amount'] !== '';

        if ($hasRate) {
            Gate::authorize('create', SponsorshipRate::class);
        }

        $data = Arr::only($validated, ['name', 'gender_scope']);
        $data['min_age_years'] = (int) $validated['min_age_years'];
        $data['max_age_years'] = array_key_exists('max_age_years', $validated) && $validated['max_age_years'] !== null
            ? (int) $validated['max_age_years']
            : null;
        $data['ends_sponsorship_at_max'] = (bool) ($validated['ends_sponsorship_at_max'] ?? $ageBracket->ends_sponsorship_at_max);
        $data['alert_months_before'] = (int) $validated['alert_months_before'];
        $data['is_active'] = (bool) ($validated['is_active'] ?? $ageBracket->is_active);

        $auditKeys = array_keys($data);
        $rateCreated = false;

        DB::transaction(function () use ($ageBracket, $data, $auditKeys, $validated, $hasRate, $rateService, $request, &$rateCreated): void {
            $locked = AgeBracket::query()
                ->whereKey($ageBracket->id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldValues = $locked->only($auditKeys);

            $locked->fill($data)->save();

            AuditLogger::log(
                action: 'age_bracket.updated',
                entityType: 'age_bracket',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: $locked->only($auditKeys),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );

            if ($hasRate) {
                $this->createRateDraftForBracket(
                    bracket: $locked,
                    totalRaw: $validated['rate_total_amount'],
                    effectiveFrom: (string) $validated['rate_effective_from'],
                    rateService: $rateService,
                    request: $request,
                );
                $rateCreated = true;
            }
        });

        return back()->with(
            'success',
            $rateCreated
                ? 'تم تحديث الفئة العمرية وإنشاء إصدار تسعيرة جديد بانتظار الاعتماد.'
                : 'تم تحديث الفئة العمرية بنجاح.',
        );
    }

    private function createRateDraftForBracket(
        AgeBracket $bracket,
        mixed $totalRaw,
        string $effectiveFrom,
        SponsorshipRateService $rateService,
        Request $request,
    ): SponsorshipRate {
        $total = DecimalHelper::normalize($totalRaw);
        $association = ExpenseCategory::activeSponsorshipDeductionTotal();

        if (bccomp($association, $total, 2) > 0) {
            throw ValidationException::withMessages([
                'rate_total_amount' => "إجمالي الكفالة ({$total}) يجب أن يكون أكبر من أو يساوي إجمالي استقطاع الجمعية النشط ({$association}).",
            ]);
        }

        $orphan = bcsub($total, $association, 2);

        return $rateService->createPending(
            data: [
                'age_bracket_id' => $bracket->id,
                'total_amount' => $total,
                'orphan_share' => $orphan,
                'association_share' => $association,
                'effective_from' => $effectiveFrom,
                'notes' => 'تم الإنشاء من صفحة الفئات العمرية',
            ],
            actor: $request->user(),
            ipAddress: $request->ip(),
        );
    }
}
