<?php

namespace App\Http\Controllers;

use App\Services\ReportQueryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportQueryService $reportService,
    ) {}

    public function index(): RedirectResponse
    {
        return redirect()->route('reports.show', ['reportKey' => 'orphans']);
    }

    public function show(Request $request, string $reportKey): Response
    {
        $this->assertValidKey($reportKey);
        $filters = $this->validateFilters($request);

        $data = $this->reportService->paginate($reportKey, $filters, 25);

        return Inertia::render('Reports/Index', [
            'reportKey' => $reportKey,
            'allowedKeys' => ReportQueryService::ALLOWED_KEYS,
            'rows' => $data['rows'],
            'summary' => $data['summary'],
            'filters' => $filters,
            'canExport' => $request->user()?->hasPermission('reports.export') ?? false,
        ]);
    }

    public function print(Request $request, string $reportKey): Response
    {
        $this->assertValidKey($reportKey);
        $filters = $this->validateFilters($request);

        $data = $this->reportService->paginate($reportKey, $filters, 100);

        return Inertia::render('Reports/Print', [
            'reportKey' => $reportKey,
            'rows' => $data['rows']->items(),
            'summary' => $data['summary'],
            'filters' => $filters,
            'generatedAt' => now()->toIso8601String(),
        ]);
    }

    private function assertValidKey(string $reportKey): void
    {
        if (! in_array($reportKey, ReportQueryService::ALLOWED_KEYS, true)) {
            abort(404);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validateFilters(Request $request): array
    {
        return $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'status' => ['nullable', 'string', 'max:40'],
            'sponsorship_status' => ['nullable', 'string', Rule::in(['sponsored', 'unsponsored', 'ended'])],
            'benefit_status' => ['nullable', 'string', Rule::in(['active', 'paused', 'terminated'])],
            'has_restricted_balance' => ['nullable', 'boolean'],
            'has_balance' => ['nullable', 'boolean'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);
    }
}
