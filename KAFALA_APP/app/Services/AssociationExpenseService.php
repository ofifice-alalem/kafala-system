<?php

namespace App\Services;

use App\Models\AssociationExpense;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Models\TreasuryTransaction;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\BusinessTimezone;
use App\Support\ExpenseVoucherNumberGenerator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AssociationExpenseService
{
    public const LOCK_SETTING_KEY = 'treasury_association_general_lock';

    private const MAX_ATTEMPTS = 5;

    private const MAX_DECIMAL_AMOUNT = '9999999999.99';

    public function __construct(
        private readonly ExpenseVoucherNumberGenerator $numberGenerator,
    ) {}

    /**
     * Compute available balance in association_general bucket using exact BCMath.
     * Callers mutating association_general MUST hold acquireAssociationGeneralLock() first.
     */
    public function availableAssociationGeneralBalance(): string
    {
        $inflow = '0.00';
        $inRows = DB::table('treasury_transactions')
            ->where('fund_bucket', 'association_general')
            ->where('direction', 'in')
            ->pluck('amount');

        foreach ($inRows as $amount) {
            $inflow = bcadd($inflow, $this->normalizeDecimal($amount), 2);
        }

        $outflow = '0.00';
        $outRows = DB::table('treasury_transactions')
            ->where('fund_bucket', 'association_general')
            ->where('direction', 'out')
            ->pluck('amount');

        foreach ($outRows as $amount) {
            $outflow = bcadd($outflow, $this->normalizeDecimal($amount), 2);
        }

        return bcsub($inflow, $outflow, 2);
    }

    /**
     * Record an independent actual association expense (BR-19, BR-20, BR-21, BR-25, BR-35).
     *
     * Lock order: system_settings anchor -> expense_categories row -> payment_methods row.
     *
     * @param  array<string, mixed>  $data
     */
    public function record(array $data, User $actor, ?string $ipAddress = null): AssociationExpense
    {
        $amount = $this->validatePositiveDecimal($data['amount'] ?? null, 'amount', 'مبلغ المصروف');
        $billingYear = (int) ($data['billing_year'] ?? 0);
        $billingMonth = (int) ($data['billing_month'] ?? 0);
        $paymentDate = (string) ($data['payment_date'] ?? '');
        $categoryId = (int) ($data['expense_category_id'] ?? 0);
        $paymentMethodId = (int) ($data['payment_method_id'] ?? 0);
        $notes = isset($data['notes']) && trim((string) $data['notes']) !== ''
            ? trim((string) $data['notes'])
            : null;

        if ($billingYear < 2000 || $billingMonth < 1 || $billingMonth > 12) {
            throw ValidationException::withMessages([
                'billing_month' => 'الفترة المالية غير صالحة.',
            ]);
        }

        $lastException = null;
        $voucherYear = (int) BusinessTimezone::now()->year;

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(function () use (
                    $amount,
                    $billingYear,
                    $billingMonth,
                    $paymentDate,
                    $categoryId,
                    $paymentMethodId,
                    $notes,
                    $actor,
                    $ipAddress,
                    $voucherYear,
                    $attempt,
                ): AssociationExpense {
                    // 1. Serialize all concurrent deductions against association_general.
                    $this->acquireAssociationGeneralLock();

                    // 2. Lock category row so deactivation cannot race with expense posting.
                    $category = ExpenseCategory::query()
                        ->whereKey($categoryId)
                        ->lockForUpdate()
                        ->first();

                    if ($category === null || ! $category->is_active) {
                        throw ValidationException::withMessages([
                            'expense_category_id' => 'بند المصروف غير موجود أو غير مفعّل.',
                        ]);
                    }

                    // 3. Lock payment method row and ensure it is active.
                    $paymentMethod = PaymentMethod::query()
                        ->whereKey($paymentMethodId)
                        ->lockForUpdate()
                        ->first();

                    if ($paymentMethod === null || ! $paymentMethod->is_active) {
                        throw ValidationException::withMessages([
                            'payment_method_id' => 'طريقة الدفع غير موجودة أو غير مفعّلة.',
                        ]);
                    }

                    // 4. Strictly enforce non-negative association_general balance.
                    $available = $this->availableAssociationGeneralBalance();
                    if (bccomp($amount, $available, 2) > 0) {
                        throw ValidationException::withMessages([
                            'amount' => "الرصيد المتاح في حساب الجمعية العام ({$available}) غير كافٍ لتسجيل هذا المصروف ({$amount}).",
                        ]);
                    }

                    $voucherNumber = $this->numberGenerator->next($voucherYear, $attempt);

                    $expense = AssociationExpense::create([
                        'voucher_number' => $voucherNumber,
                        'expense_category_id' => $category->id,
                        'payment_method_id' => $paymentMethod->id,
                        'billing_year' => $billingYear,
                        'billing_month' => $billingMonth,
                        'payment_date' => $paymentDate,
                        'amount' => $amount,
                        'status' => 'posted',
                        'reversed_expense_id' => null,
                        'reversal_reason' => null,
                        'created_by' => $actor->id,
                        'notes' => $notes,
                    ]);

                    TreasuryTransaction::create([
                        'direction' => 'out',
                        'fund_bucket' => 'association_general',
                        'transaction_type' => 'expense',
                        'is_internal_transfer' => false,
                        'transfer_group_id' => null,
                        'reversed_transfer_group_id' => null,
                        'reference_type' => 'association_expense',
                        'reference_id' => $expense->id,
                        'payment_method_id' => $paymentMethod->id,
                        'amount' => $amount,
                        'transaction_date' => $paymentDate,
                        'billing_year' => $billingYear,
                        'billing_month' => $billingMonth,
                        'created_by' => $actor->id,
                        'notes' => $notes,
                    ]);

                    AuditLogger::log(
                        action: 'expense.recorded',
                        entityType: 'association_expense',
                        entityId: $expense->id,
                        oldValues: null,
                        newValues: [
                            'voucher_number' => $expense->voucher_number,
                            'expense_category_id' => $category->id,
                            'payment_method_id' => $paymentMethod->id,
                            'billing_year' => $billingYear,
                            'billing_month' => $billingMonth,
                            'payment_date' => $paymentDate,
                            'amount' => $amount,
                            'notes' => $notes,
                        ],
                        userId: $actor->id,
                        ipAddress: $ipAddress,
                    );

                    return $expense;
                });
            } catch (QueryException $e) {
                if ($this->numberGenerator->isUniqueVoucherNumberViolation($e)) {
                    $lastException = $e;

                    continue;
                }

                throw $e;
            }
        }

        throw new RuntimeException('Failed to generate a unique expense voucher number after maximum retry attempts.', 0, $lastException);
    }

    /**
     * Full non-destructive single-user reversal of a posted association expense (BR-18, BR-25).
     *
     * Lock order: system_settings anchor -> original association_expenses row.
     */
    public function reverse(
        AssociationExpense $expense,
        string $reason,
        User $actor,
        ?string $ipAddress = null,
    ): AssociationExpense {
        $trimmedReason = trim($reason);
        $voucherYear = (int) BusinessTimezone::now()->year;
        $lastException = null;

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(function () use ($expense, $trimmedReason, $actor, $ipAddress, $voucherYear, $attempt): AssociationExpense {
                    // 1. Serialize with concurrent expense postings.
                    $this->acquireAssociationGeneralLock();

                    // 2. Lock original expense row.
                    $original = AssociationExpense::query()
                        ->whereKey($expense->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($original->reversed_expense_id !== null) {
                        throw new HttpException(409, 'لا يمكن عكس سجل عكس؛ يجب تحديد المصروف الأصلي.');
                    }

                    if ($original->status !== 'posted') {
                        throw new HttpException(409, 'هذا المصروف معكوس مسبقاً.');
                    }

                    $alreadyHasReversal = AssociationExpense::query()
                        ->where('reversed_expense_id', $original->id)
                        ->exists();

                    if ($alreadyHasReversal) {
                        throw new HttpException(409, 'هذا المصروف معكوس مسبقاً.');
                    }

                    $amount = $this->normalizeDecimal($original->amount);
                    $paymentDate = $original->payment_date->format('Y-m-d');

                    $original->forceFill([
                        'status' => 'reversed',
                        'reversal_reason' => $trimmedReason,
                    ])->save();

                    $reversalNumber = $this->numberGenerator->next($voucherYear, $attempt);

                    $reversal = AssociationExpense::create([
                        'voucher_number' => $reversalNumber,
                        'expense_category_id' => $original->expense_category_id,
                        'payment_method_id' => $original->payment_method_id,
                        'billing_year' => $original->billing_year,
                        'billing_month' => $original->billing_month,
                        'payment_date' => $paymentDate,
                        'amount' => $amount,
                        'status' => 'posted',
                        'reversed_expense_id' => $original->id,
                        'reversal_reason' => $trimmedReason,
                        'created_by' => $actor->id,
                        'notes' => null,
                    ]);

                    TreasuryTransaction::create([
                        'direction' => 'in',
                        'fund_bucket' => 'association_general',
                        'transaction_type' => 'expense_reversal',
                        'is_internal_transfer' => false,
                        'transfer_group_id' => null,
                        'reversed_transfer_group_id' => null,
                        'reference_type' => 'association_expense',
                        'reference_id' => $reversal->id,
                        'payment_method_id' => $original->payment_method_id,
                        'amount' => $amount,
                        'transaction_date' => $paymentDate,
                        'billing_year' => $original->billing_year,
                        'billing_month' => $original->billing_month,
                        'created_by' => $actor->id,
                        'notes' => $trimmedReason,
                    ]);

                    AuditLogger::log(
                        action: 'expense.reversed',
                        entityType: 'association_expense',
                        entityId: $reversal->id,
                        oldValues: [
                            'original_expense_id' => $original->id,
                            'original_status' => 'posted',
                        ],
                        newValues: [
                            'reversal_voucher_number' => $reversal->voucher_number,
                            'reversed_expense_id' => $original->id,
                            'expense_category_id' => $original->expense_category_id,
                            'billing_year' => $original->billing_year,
                            'billing_month' => $original->billing_month,
                            'amount' => $amount,
                            'reversal_reason' => $trimmedReason,
                        ],
                        reason: $trimmedReason,
                        userId: $actor->id,
                        ipAddress: $ipAddress,
                    );

                    return $reversal;
                });
            } catch (QueryException $e) {
                // Never retry duplicate reversal violations -> HTTP 409 immediately.
                if ($this->numberGenerator->isUniqueReversedExpenseViolation($e)) {
                    throw new HttpException(409, 'هذا المصروف معكوس مسبقاً في عملية متزامنة.', $e);
                }

                // Retry strictly for voucher_number collisions.
                if ($this->numberGenerator->isUniqueVoucherNumberViolation($e)) {
                    $lastException = $e;

                    continue;
                }

                throw $e;
            }
        }

        throw new RuntimeException('Failed to generate a unique reversal voucher number after maximum retry attempts.', 0, $lastException);
    }

    /**
     * Ensure the dedicated anchor row exists safely, then lock it for update.
     */
    private function acquireAssociationGeneralLock(): void
    {
        DB::table('system_settings')->insertOrIgnore([
            'key' => self::LOCK_SETTING_KEY,
            'value' => json_encode(['locked_bucket' => 'association_general']),
            'description' => 'سجل قفل تسلسلي لحماية رصيد صندوق الجمعية العام عند تسجيل المصروفات المتزامنة',
        ]);

        DB::table('system_settings')
            ->where('key', self::LOCK_SETTING_KEY)
            ->lockForUpdate()
            ->first();
    }

    private function validatePositiveDecimal(mixed $rawValue, string $field, string $label): string
    {
        if (! is_string($rawValue) && ! is_numeric($rawValue)) {
            throw ValidationException::withMessages([
                $field => "{$label} يجب أن يكون رقماً عشرياً صالحاً.",
            ]);
        }

        $trimmed = trim((string) $rawValue);
        if (preg_match('/^\d+(\.\d{1,2})?$/', $trimmed) !== 1) {
            throw ValidationException::withMessages([
                $field => "{$label} يجب أن يكون رقماً موجباً بحد أقصى خانتين عشريتين.",
            ]);
        }

        $normalized = bcadd($trimmed, '0.00', 2);

        if (bccomp($normalized, '0.00', 2) <= 0) {
            throw ValidationException::withMessages([
                $field => "{$label} يجب أن يكون أكبر من الصفر.",
            ]);
        }

        if (bccomp($normalized, self::MAX_DECIMAL_AMOUNT, 2) > 0) {
            throw ValidationException::withMessages([
                $field => "{$label} يتجاوز الحد الأقصى المسموح به.",
            ]);
        }

        return $normalized;
    }

    private function normalizeDecimal(mixed $value): string
    {
        $str = trim((string) $value);
        if ($str === '') {
            return '0.00';
        }

        return bcadd($str, '0.00', 2);
    }
}
