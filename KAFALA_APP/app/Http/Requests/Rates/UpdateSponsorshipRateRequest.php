<?php

namespace App\Http\Requests\Rates;

use App\Models\SponsorshipRate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateSponsorshipRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var SponsorshipRate|null $rate */
        $rate = $this->route('rate');

        return $rate !== null && ($this->user()?->hasPermission('rates.manage') ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'age_bracket_id' => ['required', 'integer', Rule::exists('age_brackets', 'id')],
            'total_amount' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'orphan_share' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'association_share' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['prohibited'],
            'created_by' => ['prohibited'],
            'last_modified_by' => ['prohibited'],
            'approved_by' => ['prohibited'],
            'approved_at' => ['prohibited'],
            'notes' => ['nullable', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $total = number_format((float) $this->input('total_amount'), 2, '.', '');
            $orphan = number_format((float) $this->input('orphan_share'), 2, '.', '');
            $association = number_format((float) $this->input('association_share'), 2, '.', '');

            if (bccomp(bcadd($orphan, $association, 2), $total, 2) !== 0) {
                $validator->errors()->add(
                    'total_amount',
                    'يجب أن يساوي إجمالي الكفالة مجموع حصة اليتيم وحصة الجمعية بدقة.'
                );
            }
        });
    }
}
