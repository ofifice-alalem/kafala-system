<?php

namespace App\Http\Requests\Receipts;

use App\Models\Receipt;
use App\Services\SponsorDepositService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDepositRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Receipt::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'sponsor_id' => ['required', 'integer', Rule::exists('sponsors', 'id')],
            'payment_method_id' => ['required', 'integer', Rule::exists('payment_methods', 'id')],
            'payment_date' => ['required', 'date'],
            'total_amount' => [
                'required',
                'string',
                'regex:/^\d+(\.\d{1,2})?$/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $normalized = bcadd(trim((string) $value), '0.00', 2);

                    if (bccomp($normalized, '0.00', 2) <= 0) {
                        $fail('قيمة الإيداع يجب أن تكون أكبر من الصفر.');

                        return;
                    }

                    if (bccomp($normalized, SponsorDepositService::MAX_DECIMAL_AMOUNT, 2) > 0) {
                        $fail('قيمة الإيداع تتجاوز الحد الأقصى المسموح به.');
                    }
                },
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
            'receipt_number' => ['prohibited'],
            'status' => ['prohibited'],
            'orphan_share_total' => ['prohibited'],
            'association_share_total' => ['prohibited'],
            'reversed_receipt_id' => ['prohibited'],
            'reversal_reason' => ['prohibited'],
            'created_by' => ['prohibited'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('total_amount') && is_numeric($this->input('total_amount')) && ! is_string($this->input('total_amount'))) {
            $this->merge([
                'total_amount' => (string) $this->input('total_amount'),
            ]);
        }
    }
}
