<?php

namespace App\Http\Controllers;

use App\Http\Requests\Rates\SaveAgeBracketTrackRequest;
use App\Http\Requests\Rates\StoreAgeBracketRequest;
use App\Http\Requests\Rates\UpdateAgeBracketRequest;
use App\Models\AgeBracket;
use App\Models\ExpenseCategory;
use App\Models\Orphan;
use App\Models\Sponsorship;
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

        $maleRows = AgeBracket::query()
            ->where('gender_scope', 'male')
            ->orderBy('min_age_years')
            ->orderBy('is_fallback')
            ->orderBy('id')
            ->limit(200)
            ->get();

        $femaleRows = AgeBracket::query()
            ->where('gender_scope', 'female')
            ->orderBy('min_age_years')
            ->orderBy('is_fallback')
            ->orderBy('id')
            ->limit(200)
            ->get();

        $bracketIds = array_values(array_unique(array_merge(
            $paginator->getCollection()->pluck('id')->all(),
            $maleRows->pluck('id')->all(),
            $femaleRows->pluck('id')->all(),
        )));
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
                ->get(['id', 'age_bracket_id', 'total_amount', 'effective_from', 'created_by', 'last_modified_by']);

            foreach ($pendingRows as $rate) {
                if (! isset($pendingRatesByBracket[$rate->age_bracket_id])) {
                    $pendingRatesByBracket[$rate->age_bracket_id] = [
                        'id' => $rate->id,
                        'total_amount' => $rate->total_amount,
                        'effective_from' => $rate->effective_from?->format('Y-m-d'),
                        'created_by' => $rate->created_by,
                        'last_modified_by' => $rate->last_modified_by,
                    ];
                }
            }
        }

        $formatBracket = fn (AgeBracket $bracket): array => [
            'id' => $bracket->id,
            'name' => $bracket->name,
            'min_age_years' => $bracket->min_age_years,
            'max_age_years' => $bracket->max_age_years,
            'gender_scope' => $bracket->gender_scope,
            'ends_sponsorship_at_max' => $bracket->ends_sponsorship_at_max,
            'alert_months_before' => $bracket->alert_months_before,
            'is_active' => $bracket->is_active,
            'is_fallback' => (bool) $bracket->is_fallback,
            'current_rate' => $activeRatesByBracket[$bracket->id] ?? null,
            'pending_rate' => $pendingRatesByBracket[$bracket->id] ?? null,
        ];

        $brackets = $paginator->through($formatBracket);

        return Inertia::render('AgeBrackets/Index', [
            'brackets' => $brackets,
            'maleTrack' => $maleRows->map($formatBracket)->values()->all(),
            'femaleTrack' => $femaleRows->map($formatBracket)->values()->all(),
            'activeDeductionTotal' => ExpenseCategory::activeSponsorshipDeductionTotal(),
            'canManageRates' => $request->user()?->hasPermission('rates.manage') ?? false,
            'canApproveRates' => $request->user()?->hasPermission('rates.approve') ?? false,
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

            if ($locked->is_fallback) {
                $data['max_age_years'] = null;
                $data['gender_scope'] = $locked->gender_scope;
                $data['is_active'] = true;
            }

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

    public function saveTrack(SaveAgeBracketTrackRequest $request, string $gender, SponsorshipRateService $rateService): RedirectResponse
    {
        if (! in_array($gender, ['male', 'female'], true)) {
            throw ValidationException::withMessages([
                'gender' => 'المسار غير صالح؛ يجب أن يكون للذكور أو الإناث.',
            ]);
        }

        $segments = array_values($request->validated('segments'));
        $lastIndex = count($segments) - 1;

        $hasAnyRate = collect($segments)->contains(
            fn (array $s) => isset($s['rate_total_amount']) && $s['rate_total_amount'] !== null && $s['rate_total_amount'] !== ''
        );

        if ($hasAnyRate) {
            Gate::authorize('create', SponsorshipRate::class);
        }

        DB::transaction(function () use ($segments, $lastIndex, $gender, $request, $rateService): void {
            $existing = AgeBracket::query()
                ->where('gender_scope', $gender)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $existingFallback = $existing->firstWhere('is_fallback', true);

            if ((int) $segments[0]['min_age_years'] !== 0) {
                throw ValidationException::withMessages([
                    'segments' => 'يجب أن يبدأ المسار من العمر 0 سنة.',
                ]);
            }

            $seenIds = [];

            foreach ($segments as $i => $segment) {
                $min = (int) $segment['min_age_years'];
                $max = $segment['max_age_years'] !== null ? (int) $segment['max_age_years'] : null;
                $isFallback = (bool) $segment['is_fallback'];
                $id = isset($segment['id']) && $segment['id'] !== null ? (int) $segment['id'] : null;

                if ($id !== null) {
                    if (in_array($id, $seenIds, true)) {
                        throw ValidationException::withMessages([
                            'segments' => 'تم تكرار معرّف إحدى الفئات في المسار.',
                        ]);
                    }
                    $seenIds[] = $id;

                    if (! $existing->has($id)) {
                        throw ValidationException::withMessages([
                            'segments' => 'إحدى الفئات المرسلة لا تنتمي إلى هذا المسار.',
                        ]);
                    }
                }

                if ($i === $lastIndex) {
                    if (! $isFallback || $max !== null) {
                        throw ValidationException::withMessages([
                            'segments' => 'يجب أن ينتهي المسار بالفئة العليا المفتوحة (بدون حد أقصى).',
                        ]);
                    }
                } else {
                    if ($isFallback) {
                        throw ValidationException::withMessages([
                            'segments' => 'الفئة العليا يجب أن تكون في نهاية المسار فقط.',
                        ]);
                    }

                    if ($max === null || $max < $min) {
                        throw ValidationException::withMessages([
                            'segments' => 'يجب تحديد عمر أقصى صالح لكل فئة قبل الفئة العليا.',
                        ]);
                    }
                }

                if ($i > 0) {
                    $prevMax = (int) $segments[$i - 1]['max_age_years'];
                    if ($min !== $prevMax + 1) {
                        throw ValidationException::withMessages([
                            'segments' => 'يجب أن تكون الفئات متصلة بدون فجوات أو تداخل (بداية كل فئة تساوي نهاية السابقة + 1).',
                        ]);
                    }
                }
            }

            if ($existingFallback !== null) {
                $lastSubmittedId = isset($segments[$lastIndex]['id']) && $segments[$lastIndex]['id'] !== null
                    ? (int) $segments[$lastIndex]['id']
                    : null;

                if ($lastSubmittedId !== $existingFallback->id) {
                    throw ValidationException::withMessages([
                        'segments' => 'لا يمكن حذف الفئة العليا المحمية أو استبدالها.',
                    ]);
                }
            }

            // Delete removed non-fallback brackets if unreferenced.
            $toDelete = $existing->filter(fn (AgeBracket $b) => ! in_array($b->id, $seenIds, true));
            foreach ($toDelete as $removed) {
                if ($removed->is_fallback) {
                    throw ValidationException::withMessages([
                        'segments' => 'لا يمكن حذف الفئة العليا المحمية.',
                    ]);
                }

                $hasOrphans = Orphan::query()->where('current_age_bracket_id', $removed->id)->exists();
                $hasSponsorships = Sponsorship::query()->where('age_bracket_id', $removed->id)->exists();
                $hasRates = SponsorshipRate::query()->where('age_bracket_id', $removed->id)->exists();

                if ($hasOrphans || $hasSponsorships || $hasRates) {
                    throw ValidationException::withMessages([
                        'segments' => "لا يمكن حذف الفئة «{$removed->name}» لوجود سجلات مرتبطة بها.",
                    ]);
                }

                $oldValues = $removed->only([
                    'name', 'min_age_years', 'max_age_years', 'gender_scope',
                    'ends_sponsorship_at_max', 'alert_months_before', 'is_active', 'is_fallback',
                ]);
                $removedId = $removed->id;
                $removed->delete();

                AuditLogger::log(
                    action: 'age_bracket.deleted',
                    entityType: 'age_bracket',
                    entityId: $removedId,
                    oldValues: $oldValues,
                    newValues: null,
                    userId: $request->user()?->id,
                    ipAddress: $request->ip(),
                );
            }

            // Create or update segments in order.
            foreach ($segments as $i => $segment) {
                $isFallback = $i === $lastIndex;
                $payload = [
                    'name' => trim((string) $segment['name']),
                    'min_age_years' => (int) $segment['min_age_years'],
                    'max_age_years' => $isFallback ? null : (int) $segment['max_age_years'],
                    'gender_scope' => $gender,
                    'ends_sponsorship_at_max' => (bool) ($segment['ends_sponsorship_at_max'] ?? false),
                    'alert_months_before' => (int) ($segment['alert_months_before'] ?? 3),
                    'is_active' => true,
                    'is_fallback' => $isFallback,
                ];

                $id = isset($segment['id']) && $segment['id'] !== null ? (int) $segment['id'] : null;

                $targetBracket = null;

                if ($id !== null) {
                    /** @var AgeBracket $model */
                    $model = $existing->get($id);
                    $oldValues = $model->only(array_keys($payload));
                    $model->fill($payload)->save();
                    $targetBracket = $model;

                    if ($oldValues !== $model->only(array_keys($payload))) {
                        AuditLogger::log(
                            action: 'age_bracket.updated',
                            entityType: 'age_bracket',
                            entityId: $model->id,
                            oldValues: $oldValues,
                            newValues: $model->only(array_keys($payload)),
                            userId: $request->user()?->id,
                            ipAddress: $request->ip(),
                        );
                    }
                } else {
                    $created = AgeBracket::create($payload);
                    $targetBracket = $created;

                    AuditLogger::log(
                        action: 'age_bracket.created',
                        entityType: 'age_bracket',
                        entityId: $created->id,
                        oldValues: null,
                        newValues: $created->only(array_keys($payload)),
                        userId: $request->user()?->id,
                        ipAddress: $request->ip(),
                    );
                }

                $rateTotalRaw = $segment['rate_total_amount'] ?? null;
                if ($rateTotalRaw !== null && $rateTotalRaw !== '') {
                    $effectiveFrom = ! empty($segment['rate_effective_from'])
                        ? (string) $segment['rate_effective_from']
                        : BusinessTimezone::now()->format('Y-m-d');

                    $this->createRateDraftForBracket(
                        bracket: $targetBracket,
                        totalRaw: $rateTotalRaw,
                        effectiveFrom: $effectiveFrom,
                        rateService: $rateService,
                        request: $request,
                    );
                }
            }
        });

        return back()->with('success', 'تم حفظ خط الفئات العمرية بنجاح.');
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
