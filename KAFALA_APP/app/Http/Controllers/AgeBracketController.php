<?php

namespace App\Http\Controllers;

use App\Http\Requests\Rates\StoreAgeBracketRequest;
use App\Http\Requests\Rates\UpdateAgeBracketRequest;
use App\Models\AgeBracket;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
            ->paginate(15)
            ->withQueryString();

        $brackets = $paginator->through(fn (AgeBracket $bracket) => [
            'id' => $bracket->id,
            'name' => $bracket->name,
            'min_age_years' => $bracket->min_age_years,
            'max_age_years' => $bracket->max_age_years,
            'gender_scope' => $bracket->gender_scope,
            'ends_sponsorship_at_max' => $bracket->ends_sponsorship_at_max,
            'alert_months_before' => $bracket->alert_months_before,
            'is_active' => $bracket->is_active,
        ]);

        return Inertia::render('AgeBrackets/Index', [
            'brackets' => $brackets,
            'filters' => [
                'search' => $search,
                'gender_scope' => $genderScope,
            ],
        ]);
    }

    public function store(StoreAgeBracketRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $data = [
            'name' => $validated['name'],
            'min_age_years' => (int) $validated['min_age_years'],
            'max_age_years' => $validated['max_age_years'] !== null ? (int) $validated['max_age_years'] : null,
            'gender_scope' => $validated['gender_scope'],
            'ends_sponsorship_at_max' => (bool) ($validated['ends_sponsorship_at_max'] ?? false),
            'alert_months_before' => (int) $validated['alert_months_before'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ];

        DB::transaction(function () use ($data, $request): void {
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
        });

        return back()->with('success', 'تم إنشاء الفئة العمرية بنجاح.');
    }

    public function update(UpdateAgeBracketRequest $request, AgeBracket $ageBracket): RedirectResponse
    {
        $validated = $request->validated();

        $data = Arr::only($validated, ['name', 'gender_scope']);
        $data['min_age_years'] = (int) $validated['min_age_years'];
        $data['max_age_years'] = array_key_exists('max_age_years', $validated) && $validated['max_age_years'] !== null
            ? (int) $validated['max_age_years']
            : null;
        $data['ends_sponsorship_at_max'] = (bool) ($validated['ends_sponsorship_at_max'] ?? $ageBracket->ends_sponsorship_at_max);
        $data['alert_months_before'] = (int) $validated['alert_months_before'];
        $data['is_active'] = (bool) ($validated['is_active'] ?? $ageBracket->is_active);

        $auditKeys = array_keys($data);

        DB::transaction(function () use ($ageBracket, $data, $auditKeys, $request): void {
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
        });

        return back()->with('success', 'تم تحديث الفئة العمرية بنجاح.');
    }
}
