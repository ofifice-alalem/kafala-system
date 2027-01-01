<?php

namespace App\Services;

use App\Models\PaymentMethod;
use App\Models\Receipt;
use App\Models\Sponsor;
use App\Models\SponsorAccountTransaction;
use App\Models\TreasuryTransaction;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\BusinessTimezone;
use App\Support\ReceiptNumberGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SponsorDepositService
{
    public const MAX_ATTEMPTS = 5;

    public const MAX_DECIMAL_AMOUNT = '9999999999.99';

    public function __construct(
        private readonly ReceiptNumberGenerator $receiptNumberGenerator,
    ) {}

    /**
     * Record a sponsor cash deposit atomically into:
     * 1. receipts (orphan_share_total = NULL, association_share_total = NULL)
     * 2. sponsor_account_transactions (deposit / credit)
     * 3. treasury_transactions (in / sponsor_unallocated / deposit / is_internal_transfer = false)
     * 4. audit_logs (receipt.deposited)
     *
     * Never creates receipt_items or allocates funds to any orphan or billing month.
     *
     * @param  array<string, mixed>  $data
     */
    public function deposit(array $data, User $actor, ?string $ipAddress = null): Receipt
    {
        $amount = $this->normalizePositiveDecimal($data['total_amount'] ?? null);
        $paymentDate = CarbonImmutable::parse((string) $data['payment_date'], BusinessTimezone::get())->format('Y-m-d');
        $year = (int) CarbonImmutable::parse($paymentDate, BusinessTimezone::get())->year;
        $rawNotes = trim((string) ($data['notes'] ?? ''));

        $lastException = null;

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(function () use ($data, $actor, $ipAddress, $amount, $paymentDate, $year, $rawNotes, $attempt): Receipt {
                    // BR-34: Lock parent sponsor row FIRST.
                    $sponsor = Sponsor::query()
                        ->whereKey((int) $data['sponsor_id'])
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($sponsor->status !== 'active') {
                        throw ValidationException::withMessages([
                            'sponsor_id' => 'لا يمكن تسجيل إيداع لكفيل غير نشط.',
                        ]);
                    }

                    $paymentMethod = PaymentMethod::query()
                        ->whereKey((int) $data['payment_method_id'])
                        ->firstOrFail();

                    if (! $paymentMethod->is_active) {
                        throw ValidationException::withMessages([
                            'payment_method_id' => 'طريقة الدفع المحددة غير نشطة.',
                        ]);
                    }

                    $receiptNumber = $this->receiptNumberGenerator->next($year, $attempt);

                    $receipt = Receipt::create([
                        'receipt_number' => $receiptNumber,
                        'sponsor_id' => $sponsor->id,
                        'payment_method_id' => $paymentMethod->id,
                        'payment_date' => $paymentDate,
                        'total_amount' => $amount,
                        'orphan_share_total' => null,
                        'association_share_total' => null,
                        'status' => 'posted',
                        'reversed_receipt_id' => null,
                        'reversal_reason' => null,
                        'created_by' => $actor->id,
                        'notes' => $rawNotes !== '' ? $rawNotes : null,
                    ]);

                    SponsorAccountTransaction::create([
                        'sponsor_id' => $sponsor->id,
                        'transaction_type' => 'deposit',
                        'direction' => 'credit',
                        'amount' => $amount,
                        'reference_type' => 'receipt',
                        'reference_id' => $receipt->id,
                        'reason' => null,
                        'created_by' => $actor->id,
                    ]);

                    TreasuryTransaction::create([
                        'direction' => 'in',
                        'fund_bucket' => 'sponsor_unallocated',
                        'transaction_type' => 'deposit',
                        'is_internal_transfer' => false,
                        'transfer_group_id' => null,
                        'reversed_transfer_group_id' => null,
                        'reference_type' => 'receipt',
                        'reference_id' => $receipt->id,
                        'payment_method_id' => $paymentMethod->id,
                        'amount' => $amount,
                        'transaction_date' => $paymentDate,
                        'billing_year' => null,
                        'billing_month' => null,
                        'created_by' => $actor->id,
                        'notes' => $rawNotes !== '' ? $rawNotes : null,
                    ]);

                    AuditLogger::log(
                        action: 'receipt.deposited',
                        entityType: 'receipt',
                        entityId: $receipt->id,
                        oldValues: null,
                        newValues: [
                            'receipt_number' => $receipt->receipt_number,
                            'sponsor_id' => $receipt->sponsor_id,
                            'payment_method_id' => $receipt->payment_method_id,
                            'payment_date' => $paymentDate,
                            'total_amount' => $amount,
                            'status' => 'posted',
                            'created_by' => $actor->id,
                            'notes' => $receipt->notes,
                        ],
                        userId: $actor->id,
                        ipAddress: $ipAddress,
                    );

                    return $receipt;
                });
            } catch (QueryException $e) {
                if ($this->receiptNumberGenerator->isUniqueReceiptNumberViolation($e)) {
                    $lastException = $e;

                    continue;
                }

                // Rethrow FK, CHECK, and all unrelated integrity violations immediately.
                throw $e;
            }
        }

        throw new RuntimeException('Failed to generate a unique receipt number after maximum retry attempts.', 0, $lastException);
    }

    private function normalizePositiveDecimal(mixed $value): string
    {
        $raw = trim((string) $value);

        if ($raw === '' || preg_match('/^\d+(\.\d{1,2})?$/', $raw) !== 1) {
            throw ValidationException::withMessages([
                'total_amount' => 'قيمة الإيداع يجب أن تكون رقماً عشرياً موجباً بحد أقصى منزلتين عشريتين.',
            ]);
        }

        $normalized = bcadd($raw, '0.00', 2);

        if (bccomp($normalized, '0.00', 2) <= 0) {
            throw ValidationException::withMessages([
                'total_amount' => 'قيمة الإيداع يجب أن تكون أكبر من الصفر.',
            ]);
        }

        if (bccomp($normalized, self::MAX_DECIMAL_AMOUNT, 2) > 0) {
            throw ValidationException::withMessages([
                'total_amount' => 'قيمة الإيداع تتجاوز الحد الأقصى المسموح به.',
            ]);
        }

        return $normalized;
    }
}
