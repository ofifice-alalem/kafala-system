<?php

namespace App\Http\Requests\Rates;

use App\Models\AgeBracket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAgeBracketRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var AgeBracket|null $ageBracket */
        $ageBracket = $this->route('ageBracket');

        return $ageBracket !== null && ($this->user()?->can('update', $ageBracket) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'min_age_years' => ['required', 'integer', 'min:0', 'max:100'],
            'max_age_years' => ['nullable', 'integer', 'min:0', 'max:100', 'gte:min_age_years'],
            'gender_scope' => ['required', Rule::in(['all', 'male', 'female'])],
            'ends_sponsorship_at_max' => ['nullable', 'boolean'],
            'alert_months_before' => ['required', 'integer', 'min:0', 'max:36'],
            'is_active' => ['nullable', 'boolean'],
            'rate_total_amount' => ['nullable', 'numeric', 'gt:0', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'rate_effective_from' => ['required_with:rate_total_amount', 'nullable', 'date'],
        ];
    }
}
