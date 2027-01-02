<?php

namespace App\Http\Controllers;

use App\Services\DashboardSummaryService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardSummaryService $summaryService,
    ) {}

    public function index(Request $request): Response
    {
        $canViewSummary = $request->user()?->hasPermission('dashboard.view') ?? false;

        return Inertia::render('Dashboard/Index', [
            'canViewSummary' => $canViewSummary,
            'summary' => $canViewSummary ? $this->summaryService->summary() : null,
        ]);
    }
}
