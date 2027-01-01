<?php

namespace App\Http\Controllers;

use App\Http\Requests\Dispositions\CancelPendingDispositionRequest;
use App\Http\Requests\Dispositions\ExecutePendingDispositionRequest;
use App\Http\Requests\Dispositions\StoreDispositionRequest;
use App\Models\Sponsor;
use App\Models\SponsorBalanceDisposition;
use App\Services\SponsorAccountBalance;
use App\Services\SponsorDispositionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SponsorDispositionController extends Controller
{
    public function index(
        Request $request,
        Sponsor $sponsor,
        SponsorAccountBalance $balanceService,
    ): JsonResponse {
        Gate::authorize('viewAny', SponsorBalanceDisposition::class);

        $balance = $balanceService->forSponsor($sponsor);

        $paginator = SponsorBalanceDisposition::query()
            ->where('sponsor_id', $sponsor->id)
            ->with([
                'paymentMethod:id,name',
                'creator:id,name',
                'executor:id,name',
            ])
            ->orderByDesc('decision_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $paginator->through(fn (SponsorBalanceDisposition $d) => $this->formatDisposition($d));

        return response()->json([
            'sponsor_id' => $sponsor->id,
            'balance' => $balance,
            'dispositions' => $paginator,
        ]);
    }

    public function store(
        StoreDispositionRequest $request,
        Sponsor $sponsor,
        SponsorDispositionService $service,
    ): JsonResponse|RedirectResponse {
        $validated = $request->validated();

        // Defensive controller-level authorization matching disposition_type (m-2).
        match ($validated['disposition_type']) {
            'pending' => Gate::authorize('disposePending', SponsorBalanceDisposition::class),
            'refund' => Gate::authorize('refund', SponsorBalanceDisposition::class),
            'donation' => Gate::authorize('donate', SponsorBalanceDisposition::class),
        };

        $disposition = $service->create(
            data: array_merge($validated, ['sponsor_id' => $sponsor->id]),
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        $disposition->load(['paymentMethod:id,name', 'creator:id,name', 'executor:id,name']);

        if ($request->expectsJson()) {
            return response()->json([
                'disposition' => $this->formatDisposition($disposition),
            ], 201);
        }

        return back()->with('success', "تم تسجيل قرار الرصيد برقم {$disposition->disposition_number}.");
    }

    public function execute(
        ExecutePendingDispositionRequest $request,
        SponsorBalanceDisposition $disposition,
        SponsorDispositionService $service,
    ): JsonResponse|RedirectResponse {
        $validated = $request->validated();

        // Defensive controller-level authorization matching target type (m-2).
        match ($validated['disposition_type']) {
            'refund' => Gate::authorize('refund', SponsorBalanceDisposition::class),
            'donation' => Gate::authorize('donate', SponsorBalanceDisposition::class),
        };

        $executed = $service->executePending(
            disposition: $disposition,
            data: $validated,
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        $executed->load(['paymentMethod:id,name', 'creator:id,name', 'executor:id,name']);

        if ($request->expectsJson()) {
            return response()->json([
                'disposition' => $this->formatDisposition($executed),
            ]);
        }

        return back()->with('success', "تم تنفيذ قرار الرصيد برقم {$executed->disposition_number}.");
    }

    public function cancel(
        CancelPendingDispositionRequest $request,
        SponsorBalanceDisposition $disposition,
        SponsorDispositionService $service,
    ): JsonResponse|RedirectResponse {
        Gate::authorize('disposePending', SponsorBalanceDisposition::class);

        $cancelled = $service->cancelPending(
            disposition: $disposition,
            reason: (string) $request->validated()['reason'],
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        $cancelled->load(['paymentMethod:id,name', 'creator:id,name', 'executor:id,name']);

        if ($request->expectsJson()) {
            return response()->json([
                'disposition' => $this->formatDisposition($cancelled),
            ]);
        }

        return back()->with('success', "تم إلغاء الحجز المعلّق برقم {$cancelled->disposition_number}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDisposition(SponsorBalanceDisposition $d): array
    {
        return [
            'id' => $d->id,
            'disposition_number' => $d->disposition_number,
            'sponsor_id' => $d->sponsor_id,
            'sponsorship_id' => $d->sponsorship_id,
            'disposition_type' => $d->disposition_type,
            'amount' => $d->amount,
            'status' => $d->status,
            'decision_date' => $d->decision_date?->format('Y-m-d'),
            'payment_method_id' => $d->payment_method_id,
            'payment_method_name' => $d->paymentMethod?->name,
            'transaction_reference' => $d->transaction_reference,
            'reason' => $d->reason,
            'evidence_note' => $d->evidence_note,
            'created_by_name' => $d->creator?->name,
            'executed_by_name' => $d->executor?->name,
            'executed_at' => $d->executed_at?->toIso8601String(),
        ];
    }
}
