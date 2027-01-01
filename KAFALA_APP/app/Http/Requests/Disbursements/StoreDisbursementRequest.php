<?php

namespace App\Http\Requests\Disbursements;

use App\Models\Disbursement;
use App\Services\DisbursementService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDisbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Disbursement::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'orphan_id' => ['required', 'integer', Rule::exists('orphans', 'id')],
            'guardian_id' => ['required', 'integer', Rule::exists('guardians', 'id')],
            'payment_method_id' => ['required', 'integer', Rule::exists('payment_methods', 'id')->where('is_active', true)],
            'disbursement_date' => ['required', 'date'],
            'total_amount' => [
                'required',
                'string',
                'regex:/^\d+(\.\d{1,2})?$/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $normalized = bcadd(trim((string) $value), '0.00', 2);

                    if (bccomp($normalized, '0.00', 2) <= 0) {
                        $fail('قيمة الصرف يجب أن تكون أكبر من الصفر.');

                        return;
                    }

                    if (bccomp($normalized, DisbursementService::MAX_DECIMAL_AMOUNT, 2) > 0) {
                        $fail('قيمة الصرف تتجاوز الحد الأقصى المسموح به.');
                    }
                },
            ],
            'exception_note' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'disbursement_number' => ['prohibited'],
            'status' => ['prohibited'],
            'reversed_disbursement_id' => ['prohibited'],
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
