<?php

namespace App\Http\Requests\Dispositions;

use App\Models\SponsorBalanceDisposition;
use App\Services\SponsorDispositionService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDispositionRequest extends FormRequest
{
    /**
     * m-2: Check exact permission when disposition_type is known; when missing or invalid,
     * require any disposition action permission so unauthorized callers always receive 403
     * while authorized callers with bad input receive 422.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        return match ($this->input('disposition_type')) {
            'pending' => $user->can('disposePending', SponsorBalanceDisposition::class),
            'refund' => $user->can('refund', SponsorBalanceDisposition::class),
            'donation' => $user->can('donate', SponsorBalanceDisposition::class),
            default => $user->can('disposePending', SponsorBalanceDisposition::class)
                || $user->can('refund', SponsorBalanceDisposition::class)
                || $user->can('donate', SponsorBalanceDisposition::class),
        };
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'disposition_type' => ['required', Rule::in(['pending', 'refund', 'donation'])],
            'sponsorship_id' => ['nullable', 'integer', Rule::exists('sponsorships', 'id')],
            'decision_date' => ['required', 'date'],
            'amount' => [
                'required',
                'string',
                'regex:/^\d+(\.\d{1,2})?$/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $normalized = bcadd(trim((string) $value), '0.00', 2);

                    if (bccomp($normalized, '0.00', 2) <= 0) {
                        $fail('المبلغ يجب أن يكون أكبر من الصفر.');

                        return;
                    }

                    if (bccomp($normalized, SponsorDispositionService::MAX_DECIMAL_AMOUNT, 2) > 0) {
                        $fail('المبلغ يتجاوز الحد الأقصى المسموح به.');
                    }
                },
            ],
            'payment_method_id' => [
                'nullable',
                'required_if:disposition_type,refund',
                'integer',
                Rule::exists('payment_methods', 'id'),
            ],
            'transaction_reference' => ['nullable', 'string', 'max:120'],
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
            'evidence_note' => [
                'nullable',
                'required_if:disposition_type,donation',
                'string',
                'max:2000',
            ],
            'disposition_number' => ['prohibited'],
            'sponsor_id' => ['prohibited'],
            'status' => ['prohibited'],
            'created_by' => ['prohibited'],
            'executed_at' => ['prohibited'],
            'executed_by' => ['prohibited'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('amount') && is_numeric($this->input('amount')) && ! is_string($this->input('amount'))) {
            $this->merge([
                'amount' => (string) $this->input('amount'),
            ]);
        }
    }
}
