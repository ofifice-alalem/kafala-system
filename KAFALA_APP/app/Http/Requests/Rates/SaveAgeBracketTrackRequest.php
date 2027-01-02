<?php

namespace App\Http\Requests\Rates;

use App\Models\AgeBracket;
use Illuminate\Foundation\Http\FormRequest;

class SaveAgeBracketTrackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AgeBracket::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'segments' => ['required', 'array', 'min:1'],
            'segments.*.id' => ['nullable', 'integer'],
            'segments.*.name' => ['required', 'string', 'max:100'],
            'segments.*.min_age_years' => ['required', 'integer', 'min:0', 'max:120'],
            'segments.*.max_age_years' => ['nullable', 'integer', 'min:0', 'max:120'],
            'segments.*.alert_months_before' => ['nullable', 'integer', 'min:0', 'max:36'],
            'segments.*.ends_sponsorship_at_max' => ['nullable', 'boolean'],
            'segments.*.is_fallback' => ['required', 'boolean'],
            'segments.*.rate_total_amount' => ['nullable', 'numeric', 'gt:0'],
            'segments.*.rate_effective_from' => ['nullable', 'date'],
        ];
    }
}
