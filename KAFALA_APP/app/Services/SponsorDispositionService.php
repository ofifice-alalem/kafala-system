<?php

namespace App\Services;

use App\Models\PaymentMethod;
use App\Models\Sponsor;
use App\Models\SponsorAccountTransaction;
use App\Models\SponsorBalanceDisposition;
use App\Models\Sponsorship;
use App\Models\TreasuryTransaction;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\BusinessTimezone;
use App\Support\DispositionNumberGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SponsorDispositionService
{
    public const MAX_ATTEMPTS = 5;

    public const MAX_DECIMAL_AMOUNT = '9999999999.99';

    public function __construct(
        private readonly DispositionNumberGenerator $dispositionNumberGenerator,
        private readonly SponsorAccountBalance $balanceService,
    ) {}

    /**
     * Create a new explicit sponsor balance disposition: pending (reservation only),
     * direct refund (cash out), or direct donation (balanced internal transfer).
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor, ?string $ipAddress = null): SponsorBalanceDisposition
    {
        $type = (string) $data['disposition_type'];
        $amount = $this->normalizePositiveDecimal($data['amount'] ?? null);
        $decisionDate = CarbonImmutable::parse((string) $data['decision_date'], BusinessTimezone::get())->format('Y-m-d');
        $year = (int) CarbonImmutable::parse($decisionDate, BusinessTimezone::get())->year;
        $reason = trim((string) $data['reason']);
        $evidenceNote = $this->nullableTrim($data['evidence_note'] ?? null);
        $transactionReference = $this->nullableTrim($data['transaction_reference'] ?? null);
        $sponsorshipId = isset($data['sponsorship_id']) ? (int) $data['sponsorship_id'] : null;

        $lastException = null;

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(function () use ($data, $type, $amount, $decisionDate, $year, $reason, $evidenceNote, $transactionReference, $sponsorshipId, $actor, $ipAddress, $attempt): SponsorBalanceDisposition {
                    // BR-34: Lock parent sponsor row FIRST.
                    $sponsor = Sponsor::query()
                        ->whereKey((int) $data['sponsor_id'])
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($sponsorshipId !== null) {
                        $sponsorship = Sponsorship::query()->findOrFail($sponsorshipId);
                        if ($sponsorship->sponsor_id !== $sponsor->id) {
                            throw ValidationException::withMessages([
                                'sponsorship_id' => 'عقد الكفالة المحدد لا يعود لنفس الكفيل.',
                            ]);
                        }
                    }

                    $balance = $this->balanceService->forSponsor($sponsor);
                    if (bccomp($balance['available_to_spend'], $amount, 2) < 0) {
                        throw ValidationException::withMessages([
                            'amount' => "الرصيد المتاح للتصرف ({$balance['available_to_spend']}) لا يكفي للمبلغ المطلوب ({$amount}).",
                        ]);
                    }

                    $paymentMethod = null;
                    if ($type === 'refund') {
                        $paymentMethod = $this->requireActivePaymentMethod((int) ($data['payment_method_id'] ?? 0));
                    }

                    $dispositionNumber = $this->dispositionNumberGenerator->next($year, $attempt);

                    if ($type === 'pending') {
                        $disposition = SponsorBalanceDisposition::create([
                            'disposition_number' => $dispositionNumber,
                            'sponsor_id' => $sponsor->id,
                            'sponsorship_id' => $sponsorshipId,
                            'disposition_type' => 'pending',
                            'amount' => $amount,
                            'status' => 'pending',
                            'decision_date' => $decisionDate,
                            'payment_method_id' => null,
                            'transaction_reference' => null,
                            'reason' => $reason,
                            'evidence_note' => $evidenceNote,
                            'created_by' => $actor->id,
                            'executed_at' => null,
                            'executed_by' => null,
                        ]);

                        AuditLogger::log(
                            action: 'sponsor_disposition.pending_recorded',
                            entityType: 'sponsor_balance_disposition',
                            entityId: $disposition->id,
                            oldValues: null,
                            newValues: [
                                'disposition_number' => $disposition->disposition_number,
                                'sponsor_id' => $sponsor->id,
                                'disposition_type' => 'pending',
                                'status' => 'pending',
                                'amount' => $amount,
                            ],
                            reason: $reason,
                            userId: $actor->id,
                            ipAddress: $ipAddress,
                        );

                        return $disposition;
                    }

                    $disposition = SponsorBalanceDisposition::create([
                        'disposition_number' => $dispositionNumber,
                        'sponsor_id' => $sponsor->id,
                        'sponsorship_id' => $sponsorshipId,
                        'disposition_type' => $type,
                        'amount' => $amount,
                        'status' => 'executed',
                        'decision_date' => $decisionDate,
                        'payment_method_id' => $type === 'refund' ? $paymentMethod?->id : null,
                        'transaction_reference' => $type === 'refund' ? $transactionReference : null,
                        'reason' => $reason,
                        'evidence_note' => $evidenceNote,
                        'created_by' => $actor->id,
                        'executed_at' => now(),
                        'executed_by' => $actor->id,
                    ]);

                    $this->postFinancialExecution(
                        disposition: $disposition,
                        sponsor: $sponsor,
                        targetType: $type,
                        amount: $amount,
                        transactionDate: $decisionDate,
                        paymentMethod: $paymentMethod,
                        reason: $reason,
                        actor: $actor,
                        ipAddress: $ipAddress,
                        fromPending: false,
                    );

                    return $disposition;
                });
            } catch (QueryException $e) {
                if ($this->dispositionNumberGenerator->isUniqueDispositionNumberViolation($e)) {
                    $lastException = $e;

                    continue;
                }

                throw $e;
            }
        }

        throw new RuntimeException('Failed to generate a unique disposition number after maximum retry attempts.', 0, $lastException);
    }

    /**
     * Execute a pending disposition as refund or donation (NM-1, C-1, m-1).
     * Atomically transitions disposition_type from 'pending' -> 'refund'|'donation',
     * status -> 'executed', and consumes ONLY its own reservation exactly once while
     * preserving full coverage for all remaining pending reservations.
     *
     * @param  array<string, mixed>  $data
     */
    public function executePending(
        SponsorBalanceDisposition $disposition,
        array $data,
        User $actor,
        ?string $ipAddress = null,
    ): SponsorBalanceDisposition {
        $targetType = (string) $data['disposition_type'];
        $transactionDate = BusinessTimezone::now()->format('Y-m-d');
        $reason = trim((string) ($data['reason'] ?? ''));
        $evidenceNote = $this->nullableTrim($data['evidence_note'] ?? null);
        $transactionReference = $this->nullableTrim($data['transaction_reference'] ?? null);

        return DB::transaction(function () use ($disposition, $data, $targetType, $transactionDate, $reason, $evidenceNote, $transactionReference, $actor, $ipAddress): SponsorBalanceDisposition {
            // BR-34: Lock parent sponsor row FIRST, then disposition row.
            $sponsor = Sponsor::query()
                ->whereKey($disposition->sponsor_id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked = SponsorBalanceDisposition::query()
                ->whereKey($disposition->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'pending' || $locked->disposition_type !== 'pending') {
                throw new HttpException(409, 'لا يمكن تنفيذ هذا القرار لأن حالته ليست معلّقة.');
            }

            $amount = bcadd(trim((string) $locked->amount), '0.00', 2);

            // m-1: Ensure ledger covers this reservation AND all remaining pending reservations.
            $balance = $this->balanceService->forSponsor($sponsor);
            if (
                bccomp($balance['available_to_spend'], '0.00', 2) < 0
                || bccomp($balance['ledger_balance'], $amount, 2) < 0
            ) {
                throw new HttpException(
                    409,
                    'رصيد الكفيل لا يكفي لتنفيذ هذا الحجز مع الحفاظ على تغطية باقي الحجوزات المعلّقة.',
                );
            }

            $paymentMethod = null;
            if ($targetType === 'refund') {
                $paymentMethod = $this->requireActivePaymentMethod((int) ($data['payment_method_id'] ?? 0));
            }

            $effectiveReason = $reason !== '' ? $reason : $locked->reason;
            $effectiveEvidence = $evidenceNote ?? $locked->evidence_note;

            if ($targetType === 'donation' && ($effectiveEvidence === null || $effectiveEvidence === '')) {
                throw ValidationException::withMessages([
                    'evidence_note' => 'ملاحظة الإثبات إلزامية عند تنفيذ التبرع.',
                ]);
            }

            $locked->forceFill([
                'disposition_type' => $targetType,
                'status' => 'executed',
                'payment_method_id' => $targetType === 'refund' ? $paymentMethod?->id : null,
                'transaction_reference' => $targetType === 'refund' ? ($transactionReference ?? $locked->transaction_reference) : null,
                'reason' => $effectiveReason,
                'evidence_note' => $effectiveEvidence,
                'executed_at' => now(),
                'executed_by' => $actor->id,
            ])->save();

            $this->postFinancialExecution(
                disposition: $locked,
                sponsor: $sponsor,
                targetType: $targetType,
                amount: $amount,
                transactionDate: $transactionDate,
                paymentMethod: $paymentMethod,
                reason: $effectiveReason,
                actor: $actor,
                ipAddress: $ipAddress,
                fromPending: true,
            );

            return $locked;
        });
    }

    /**
     * Cancel a pending disposition, releasing its reservation exactly once with
     * zero ledger or treasury movement.
     */
    public function cancelPending(
        SponsorBalanceDisposition $disposition,
        string $reason,
        User $actor,
        ?string $ipAddress = null,
    ): SponsorBalanceDisposition {
        $trimmedReason = trim($reason);

        return DB::transaction(function () use ($disposition, $trimmedReason, $actor, $ipAddress): SponsorBalanceDisposition {
            // BR-34: Lock parent sponsor row FIRST, then disposition row.
            Sponsor::query()
                ->whereKey($disposition->sponsor_id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked = SponsorBalanceDisposition::query()
                ->whereKey($disposition->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'pending' || $locked->disposition_type !== 'pending') {
                throw new HttpException(409, 'لا يمكن إلغاء هذا القرار لأن حالته ليست معلّقة.');
            }

            $locked->forceFill([
                'status' => 'cancelled',
                'reason' => $trimmedReason,
            ])->save();

            AuditLogger::log(
                action: 'sponsor_disposition.pending_cancelled',
                entityType: 'sponsor_balance_disposition',
                entityId: $locked->id,
                oldValues: ['status' => 'pending', 'disposition_type' => 'pending'],
                newValues: ['status' => 'cancelled', 'disposition_type' => 'pending', 'amount' => bcadd(trim((string) $locked->amount), '0.00', 2)],
                reason: $trimmedReason,
                userId: $actor->id,
                ipAddress: $ipAddress,
            );

            return $locked;
        });
    }

    private function postFinancialExecution(
        SponsorBalanceDisposition $disposition,
        Sponsor $sponsor,
        string $targetType,
        string $amount,
        string $transactionDate,
        ?PaymentMethod $paymentMethod,
        string $reason,
        User $actor,
        ?string $ipAddress,
        bool $fromPending,
    ): void {
        if ($targetType === 'refund') {
            SponsorAccountTransaction::create([
                'sponsor_id' => $sponsor->id,
                'transaction_type' => 'refund',
                'direction' => 'debit',
                'amount' => $amount,
                'reference_type' => 'sponsor_balance_disposition',
                'reference_id' => $disposition->id,
                'reason' => $reason,
                'created_by' => $actor->id,
            ]);

            TreasuryTransaction::create([
                'direction' => 'out',
                'fund_bucket' => 'sponsor_unallocated',
                'transaction_type' => 'sponsor_refund',
                'is_internal_transfer' => false,
                'transfer_group_id' => null,
                'reversed_transfer_group_id' => null,
                'reference_type' => 'sponsor_balance_disposition',
                'reference_id' => $disposition->id,
                'payment_method_id' => $paymentMethod?->id,
                'amount' => $amount,
                'transaction_date' => $transactionDate,
                'billing_year' => null,
                'billing_month' => null,
                'created_by' => $actor->id,
                'notes' => $reason,
            ]);

            AuditLogger::log(
                action: 'sponsor_disposition.refund_executed',
                entityType: 'sponsor_balance_disposition',
                entityId: $disposition->id,
                oldValues: $fromPending ? ['status' => 'pending', 'disposition_type' => 'pending'] : null,
                newValues: [
                    'disposition_number' => $disposition->disposition_number,
                    'sponsor_id' => $sponsor->id,
                    'disposition_type' => 'refund',
                    'status' => 'executed',
                    'amount' => $amount,
                    'payment_method_id' => $paymentMethod?->id,
                ],
                reason: $reason,
                userId: $actor->id,
                ipAddress: $ipAddress,
            );

            return;
        }

        // Donation: debit sponsor ledger + balanced internal treasury transfer (sponsor_unallocated -> association_general).
        SponsorAccountTransaction::create([
            'sponsor_id' => $sponsor->id,
            'transaction_type' => 'donation',
            'direction' => 'debit',
            'amount' => $amount,
            'reference_type' => 'sponsor_balance_disposition',
            'reference_id' => $disposition->id,
            'reason' => $reason,
            'created_by' => $actor->id,
        ]);

        $transferGroupId = (string) Str::uuid();

        TreasuryTransaction::create([
            'direction' => 'out',
            'fund_bucket' => 'sponsor_unallocated',
            'transaction_type' => 'sponsor_donation',
            'is_internal_transfer' => true,
            'transfer_group_id' => $transferGroupId,
            'reversed_transfer_group_id' => null,
            'reference_type' => 'sponsor_balance_disposition',
            'reference_id' => $disposition->id,
            'payment_method_id' => null,
            'amount' => $amount,
            'transaction_date' => $transactionDate,
            'billing_year' => null,
            'billing_month' => null,
            'created_by' => $actor->id,
            'notes' => $reason,
        ]);

        TreasuryTransaction::create([
            'direction' => 'in',
            'fund_bucket' => 'association_general',
            'transaction_type' => 'sponsor_donation',
            'is_internal_transfer' => true,
            'transfer_group_id' => $transferGroupId,
            'reversed_transfer_group_id' => null,
            'reference_type' => 'sponsor_balance_disposition',
            'reference_id' => $disposition->id,
            'payment_method_id' => null,
            'amount' => $amount,
            'transaction_date' => $transactionDate,
            'billing_year' => null,
            'billing_month' => null,
            'created_by' => $actor->id,
            'notes' => $reason,
        ]);

        AuditLogger::log(
            action: 'sponsor_disposition.donation_executed',
            entityType: 'sponsor_balance_disposition',
            entityId: $disposition->id,
            oldValues: $fromPending ? ['status' => 'pending', 'disposition_type' => 'pending'] : null,
            newValues: [
                'disposition_number' => $disposition->disposition_number,
                'sponsor_id' => $sponsor->id,
                'disposition_type' => 'donation',
                'status' => 'executed',
                'amount' => $amount,
                'transfer_group_id' => $transferGroupId,
            ],
            reason: $reason,
            userId: $actor->id,
            ipAddress: $ipAddress,
        );
    }

    private function requireActivePaymentMethod(int $paymentMethodId): PaymentMethod
    {
        $method = PaymentMethod::query()->find($paymentMethodId);
        if ($method === null || ! $method->is_active) {
            throw ValidationException::withMessages([
                'payment_method_id' => 'طريقة الدفع المطلوبة للاسترداد غير نشطة أو غير موجودة.',
            ]);
        }

        return $method;
    }

    private function normalizePositiveDecimal(mixed $value): string
    {
        $raw = trim((string) $value);

        if ($raw === '' || preg_match('/^\d+(\.\d{1,2})?$/', $raw) !== 1) {
            throw ValidationException::withMessages([
                'amount' => 'المبلغ يجب أن يكون رقماً عشرياً موجباً بحد أقصى منزلتين عشريتين.',
            ]);
        }

        $normalized = bcadd($raw, '0.00', 2);

        if (bccomp($normalized, '0.00', 2) <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'المبلغ يجب أن يكون أكبر من الصفر.',
            ]);
        }

        if (bccomp($normalized, self::MAX_DECIMAL_AMOUNT, 2) > 0) {
            throw ValidationException::withMessages([
                'amount' => 'المبلغ يتجاوز الحد الأقصى المسموح به.',
            ]);
        }

        return $normalized;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
