<?php

namespace App\Http\Controllers;

use App\Http\Requests\Sponsors\StoreSponsorRequest;
use App\Http\Requests\Sponsors\UpdateSponsorRequest;
use App\Models\PaymentMethod;
use App\Models\Receipt;
use App\Models\Sponsor;
use App\Models\SponsorAccountTransaction;
use App\Models\SponsorBalanceDisposition;
use App\Models\Sponsorship;
use App\Models\SponsorshipAllocation;
use App\Services\SponsorAccountBalance;
use App\Support\AuditLogger;
use App\Support\CoverageTimelineBuilder;
use App\Support\DecimalHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SponsorController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Sponsor::class);

        $search = trim((string) $request->query('search', ''));
        $sponsorType = trim((string) $request->query('sponsor_type', ''));
        $status = trim((string) $request->query('status', ''));
        $sort = trim((string) $request->query('sort', ''));
        $canViewAccount = $request->user()?->can('viewAny', SponsorBalanceDisposition::class) ?? false;

        $query = Sponsor::query()
            ->select('sponsors.*')
            ->when(in_array($sponsorType, ['individual', 'organization', 'group'], true), fn ($q) => $q->where('sponsors.sponsor_type', $sponsorType))
            ->when(in_array($status, ['active', 'inactive'], true), fn ($q) => $q->where('sponsors.status', $status))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('sponsors.sponsor_code', 'like', "%{$search}%")
                        ->orWhere('sponsors.full_name', 'like', "%{$search}%")
                        ->orWhere('sponsors.national_id', 'like', "%{$search}%")
                        ->orWhere('sponsors.phone', 'like', "%{$search}%")
                        ->orWhere('sponsors.secondary_phone', 'like', "%{$search}%")
                        ->orWhere('sponsors.email', 'like', "%{$search}%");
                });
            });

        if ($canViewAccount) {
            $ledgerSub = DB::table('sponsor_account_transactions')
                ->selectRaw("
                    sponsor_id,
                    COALESCE(SUM(CASE WHEN direction = 'credit' THEN amount ELSE -amount END), 0) AS ledger_balance
                ")
                ->groupBy('sponsor_id');

            $pendingSub = DB::table('sponsor_balance_dispositions')
                ->where('status', 'pending')
                ->selectRaw('sponsor_id, COALESCE(SUM(amount), 0) AS pending_reserved')
                ->groupBy('sponsor_id');

            $query->leftJoinSub($ledgerSub, 'sal', 'sal.sponsor_id', '=', 'sponsors.id')
                ->leftJoinSub($pendingSub, 'sap', 'sap.sponsor_id', '=', 'sponsors.id')
                ->selectRaw('(COALESCE(sal.ledger_balance, 0) - COALESCE(sap.pending_reserved, 0)) AS available_to_spend');
        }

        if ($canViewAccount && $sort === 'balance_desc') {
            $query->orderByRaw('(COALESCE(sal.ledger_balance, 0) - COALESCE(sap.pending_reserved, 0)) DESC')
                ->orderByDesc('sponsors.id');
        } elseif ($canViewAccount && $sort === 'balance_asc') {
            $query->orderByRaw('(COALESCE(sal.ledger_balance, 0) - COALESCE(sap.pending_reserved, 0)) ASC')
                ->orderByDesc('sponsors.id');
        } else {
            $sort = '';
            $query->orderByDesc('sponsors.id');
        }

        $paginator = $query->paginate(30)->withQueryString();

        $sponsors = $paginator->through(function (Sponsor $sponsor) use ($canViewAccount) {
            $row = [
                'id' => $sponsor->id,
                'sponsor_code' => $sponsor->sponsor_code,
                'full_name' => $sponsor->full_name,
                'sponsor_type' => $sponsor->sponsor_type,
                'national_id' => $sponsor->national_id,
                'phone' => $sponsor->phone,
                'secondary_phone' => $sponsor->secondary_phone,
                'email' => $sponsor->email,
                'status' => $sponsor->status,
            ];

            if ($canViewAccount) {
                $row['available_to_spend'] = DecimalHelper::normalize($sponsor->getAttribute('available_to_spend') ?? '0.00');
            }

            return $row;
        });

        return Inertia::render('Sponsors/Index', [
            'sponsors' => $sponsors,
            'canViewAccount' => $canViewAccount,
            'filters' => [
                'search' => $search,
                'sponsor_type' => $sponsorType,
                'status' => $status,
                'sort' => $sort,
            ],
        ]);
    }

    public function show(
        Request $request,
        Sponsor $sponsor,
        SponsorAccountBalance $balanceService,
        CoverageTimelineBuilder $timelineBuilder,
    ): Response {
        Gate::authorize('view', $sponsor);

        $user = $request->user();
        $canViewSponsorships = $user?->can('viewAny', Sponsorship::class) ?? false;
        $canViewAllocations = $user?->can('viewAny', SponsorshipAllocation::class) ?? false;
        $canViewCoverageTimeline = $canViewSponsorships && $canViewAllocations;
        $canViewSponsorAccount = $user?->can('viewAny', SponsorBalanceDisposition::class) ?? false;
        $canViewReceipts = $user?->can('viewAny', Receipt::class) ?? false;
        $canCreateReceipt = $user?->can('create', Receipt::class) ?? false;
        $canRefund = $user?->can('refund', SponsorBalanceDisposition::class) ?? false;

        $sponsorships = [];
        $coverageTimelines = [];

        if ($canViewSponsorships) {
            $sponsor->load([
                'sponsorships.orphan:id,orphan_code,full_name,birth_date,gender,benefit_status,benefit_start_date,benefit_end_date',
                'sponsorships.ageBracket:id,name',
                'sponsorships.rate:id,total_amount',
            ]);

            $sponsorships = $sponsor->sponsorships->map(fn (Sponsorship $s) => [
                'id' => $s->id,
                'orphan_id' => $s->orphan_id,
                'orphan_code' => $s->orphan?->orphan_code,
                'orphan_name' => $s->orphan?->full_name,
                'orphan_age' => $s->orphan?->age,
                'age_bracket_name' => $s->ageBracket?->name,
                'rate_total' => $s->rate?->total_amount,
                'sponsorship_type' => $s->sponsorship_type,
                'duration_label' => $s->duration_label,
                'start_date' => $s->start_date?->format('Y-m-d'),
                'end_date' => $s->end_date?->format('Y-m-d'),
                'start_billing_year' => $s->start_billing_year,
                'start_billing_month' => $s->start_billing_month,
                'status' => $s->status,
                'end_reason' => $s->end_reason,
                'notes' => $s->notes,
            ])->values()->all();

            // M-3: Only query receipt_items / BillingMonthEligibilityService when BOTH sponsorships.view and allocations.view are granted.
            if ($canViewCoverageTimeline) {
                $coverageTimelines = $timelineBuilder->forSponsorships($sponsor->sponsorships);
            }
        }

        $account = null;
        $transactions = [];
        $dispositions = [];

        // M-3: Only query sponsor ledger & dispositions when sponsor_accounts.view is granted.
        if ($canViewSponsorAccount) {
            $account = $balanceService->forSponsor($sponsor);

            $transactions = SponsorAccountTransaction::query()
                ->where('sponsor_id', $sponsor->id)
                ->with('creator:id,name')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(25)
                ->get()
                ->map(fn (SponsorAccountTransaction $tx) => [
                    'id' => $tx->id,
                    'transaction_type' => $tx->transaction_type,
                    'direction' => $tx->direction,
                    'amount' => $tx->amount,
                    'reference_type' => $tx->reference_type,
                    'reference_id' => $tx->reference_id,
                    'reason' => $tx->reason,
                    'created_by_name' => $tx->creator?->name,
                    'created_at' => $tx->created_at?->toIso8601String(),
                ])
                ->values()
                ->all();

            $dispositions = SponsorBalanceDisposition::query()
                ->where('sponsor_id', $sponsor->id)
                ->with(['paymentMethod:id,name', 'creator:id,name', 'executor:id,name'])
                ->orderByDesc('decision_date')
                ->orderByDesc('id')
                ->limit(25)
                ->get()
                ->map(fn (SponsorBalanceDisposition $d) => [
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
                ])
                ->values()
                ->all();
        }

        // M-3: Only query receipts when receipts.view is granted.
        $receipts = $canViewReceipts
            ? Receipt::query()
                ->where('sponsor_id', $sponsor->id)
                ->with('paymentMethod:id,name')
                ->orderByDesc('payment_date')
                ->orderByDesc('id')
                ->limit(15)
                ->get()
                ->map(fn (Receipt $r) => [
                    'id' => $r->id,
                    'receipt_number' => $r->receipt_number,
                    'payment_method_name' => $r->paymentMethod?->name,
                    'payment_date' => $r->payment_date?->format('Y-m-d'),
                    'total_amount' => $r->total_amount,
                    'status' => $r->status,
                    'reversed_receipt_id' => $r->reversed_receipt_id,
                ])
                ->values()
                ->all()
            : [];

        $paymentMethods = ($canCreateReceipt || $canRefund)
            ? PaymentMethod::query()->where('is_active', true)->orderBy('name')->limit(100)->get(['id', 'name'])
                ->map(fn (PaymentMethod $m) => ['id' => $m->id, 'name' => $m->name])
                ->values()
                ->all()
            : [];

        return Inertia::render('Sponsors/Show', [
            'sponsor' => [
                'id' => $sponsor->id,
                'sponsor_code' => $sponsor->sponsor_code,
                'full_name' => $sponsor->full_name,
                'sponsor_type' => $sponsor->sponsor_type,
                'national_id' => $sponsor->national_id,
                'phone' => $sponsor->phone,
                'secondary_phone' => $sponsor->secondary_phone,
                'email' => $sponsor->email,
                'address' => $sponsor->address,
                'status' => $sponsor->status,
                'notes' => $sponsor->notes,
                'sponsorships' => $sponsorships,
            ],
            'canViewSponsorships' => $canViewSponsorships,
            'canViewCoverageTimeline' => $canViewCoverageTimeline,
            'coverageTimelines' => $coverageTimelines,
            'canViewSponsorAccount' => $canViewSponsorAccount,
            'account' => $account,
            'transactions' => $transactions,
            'dispositions' => $dispositions,
            'canViewReceipts' => $canViewReceipts,
            'receipts' => $receipts,
            'paymentMethods' => $paymentMethods,
        ]);
    }

    public function store(StoreSponsorRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $data = Arr::only($validated, [
            'full_name',
            'sponsor_type',
            'national_id',
            'phone',
            'secondary_phone',
            'email',
            'address',
            'notes',
        ]);
        $data['status'] = $validated['status'] ?? 'active';

        $sponsor = DB::transaction(function () use ($data, $request): Sponsor {
            $sponsor = Sponsor::create($data);

            AuditLogger::log(
                action: 'sponsor.created',
                entityType: 'sponsor',
                entityId: $sponsor->id,
                oldValues: null,
                newValues: $sponsor->only(array_unique(array_merge(['sponsor_code'], array_keys($data)))),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );

            return $sponsor;
        });

        return redirect()
            ->route('sponsors.show', $sponsor)
            ->with('success', 'تم تسجيل الكفيل بنجاح.');
    }

    public function update(UpdateSponsorRequest $request, Sponsor $sponsor): RedirectResponse
    {
        $validated = $request->validated();

        $updateData = Arr::only($validated, [
            'full_name',
            'sponsor_type',
            'national_id',
            'phone',
            'secondary_phone',
            'email',
            'address',
            'notes',
        ]);

        if (array_key_exists('status', $validated)) {
            $updateData['status'] = $validated['status'];
        }

        $auditKeys = array_keys($updateData);

        DB::transaction(function () use ($sponsor, $updateData, $auditKeys, $request): void {
            $locked = Sponsor::query()
                ->whereKey($sponsor->id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldValues = $locked->only($auditKeys);

            $locked->fill($updateData)->save();

            AuditLogger::log(
                action: 'sponsor.updated',
                entityType: 'sponsor',
                entityId: $locked->id,
                oldValues: $oldValues,
                newValues: $locked->only($auditKeys),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم تحديث بيانات الكفيل بنجاح.');
    }
}
