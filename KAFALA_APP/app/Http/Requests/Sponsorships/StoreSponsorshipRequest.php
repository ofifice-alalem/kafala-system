<?php

namespace App\Http\Requests\Sponsorships;

use App\Models\Sponsorship;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSponsorshipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Sponsorship::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'orphan_id' => ['required', 'integer', Rule::exists('orphans', 'id')],
            'sponsor_id' => ['required', 'integer', Rule::exists('sponsors', 'id')],
            'age_bracket_id' => ['required', 'integer', Rule::exists('age_brackets', 'id')],
            'sponsorship_rate_id' => ['required', 'integer', Rule::exists('sponsorship_rates', 'id')],
            'sponsorship_type' => ['required', Rule::in(['private', 'general'])],
            'duration_label' => ['nullable', 'string', 'max:40'],
            'legacy_serial' => ['nullable', 'integer', 'min:1'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'start_billing_year' => ['required', 'integer', 'min:2000', 'max:9999'],
            'start_billing_month' => ['required', 'integer', 'between:1,12'],
            'notes' => ['nullable', 'string'],
            'created_by' => ['prohibited'],
            'overlap_override_by' => ['prohibited'],
            'status' => ['prohibited'],
            'end_reason' => ['prohibited'],
        ];
    }
}
