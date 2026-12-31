<?php

namespace App\Http\Controllers;

use App\Http\Requests\Alerts\UpdateAlertStatusRequest;
use App\Models\Alert;
use App\Services\AlertGenerationService;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AlertController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Alert::class);

        $status = trim((string) $request->query('status', ''));
        $alertType = trim((string) $request->query('alert_type', ''));

        $paginator = Alert::query()
            ->with([
                'orphan:id,orphan_code,full_name',
                'sponsorship:id,sponsor_id,status,start_date,end_date',
                'sponsorship.sponsor:id,sponsor_code,full_name',
            ])
            ->when(in_array($status, ['open', 'acknowledged', 'resolved'], true), fn ($q) => $q->where('status', $status))
            ->when(in_array($alertType, ['age_transition', 'sponsorship_end'], true), fn ($q) => $q->where('alert_type', $alertType))
            ->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'acknowledged' THEN 1 ELSE 2 END")
            ->orderBy('due_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $alerts = $paginator->through(fn (Alert $alert) => [
            'id' => $alert->id,
            'alert_type' => $alert->alert_type,
            'orphan_id' => $alert->orphan_id,
            'orphan' => $alert->orphan ? [
                'id' => $alert->orphan->id,
                'orphan_code' => $alert->orphan->orphan_code,
                'full_name' => $alert->orphan->full_name,
            ] : null,
            'sponsorship_id' => $alert->sponsorship_id,
            'sponsor_name' => $alert->sponsorship?->sponsor?->full_name,
            'title' => $alert->title,
            'message' => $alert->message,
            'due_date' => $alert->due_date?->format('Y-m-d'),
            'status' => $alert->status,
            'created_at' => $alert->created_at?->toISOString(),
        ]);

        return Inertia::render('Alerts/Index', [
            'alerts' => $alerts,
            'filters' => [
                'status' => $status,
                'alert_type' => $alertType,
            ],
        ]);
    }

    public function generate(Request $request, AlertGenerationService $service): RedirectResponse
    {
        Gate::authorize('manage', Alert::class);

        $result = $service->generate(
            actorId: $request->user()?->id,
            ipAddress: $request->ip(),
        );

        return back()->with(
            'success',
            "تم فحص التنبيهات: أُنشئ {$result['created']} وتُخطي {$result['skipped']}."
        );
    }

    public function updateStatus(UpdateAlertStatusRequest $request, Alert $alert): RedirectResponse
    {
        $validated = $request->validated();
        $targetStatus = $validated['status'];

        DB::transaction(function () use ($alert, $targetStatus, $validated, $request): void {
            $locked = Alert::query()
                ->whereKey($alert->id)
                ->lockForUpdate()
                ->firstOrFail();

            $allowed = match ($locked->status) {
                'open' => ['acknowledged', 'resolved'],
                'acknowledged' => ['resolved'],
                default => [],
            };

            if (! in_array($targetStatus, $allowed, true)) {
                throw ValidationException::withMessages([
                    'status' => 'انتقال حالة التنبيه غير مسموح به.',
                ]);
            }

            $oldValues = $locked->only(['status']);
            $locked->forceFill(['status' => $targetStatus])->save();

            AuditLogger::log(
                action: "alert.{$targetStatus}",
                entityType: 'alert',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: $locked->only(['status']),
                reason: $validated['reason'] ?? null,
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم تحديث حالة التنبيه بنجاح.');
    }
}
