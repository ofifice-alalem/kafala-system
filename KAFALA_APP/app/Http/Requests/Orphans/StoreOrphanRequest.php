<?php

namespace App\Http\Requests\Orphans;

use App\Models\Orphan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrphanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Orphan::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'orphan_code' => ['prohibited'],
            'family_id' => ['required', 'integer', Rule::exists('families', 'id')],
            'current_age_bracket_id' => ['nullable', 'integer', Rule::exists('age_brackets', 'id')],
            'legacy_serial' => ['nullable', 'integer', 'min:1'],
            'full_name' => ['required', 'string', 'max:255'],
            'national_id' => ['nullable', 'string', 'max:60'],
            'is_foreign' => ['nullable', 'boolean'],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'birth_date' => ['required', 'date', 'before_or_equal:today'],
            'orphan_type' => ['prohibited'],
            'birth_order' => ['nullable', 'integer', 'min:1', 'max:255'],
            'benefit_status' => ['nullable', Rule::in(['active', 'paused'])],
            'benefit_start_date' => ['required', 'date'],
            'sponsorship_status' => ['nullable', Rule::in(['sponsored', 'unsponsored', 'ended'])],
            'exception_notes' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'guardian' => ['nullable', 'array'],
            'guardian.full_name' => ['nullable', 'string', 'max:255'],
            'guardian.relationship' => ['required_with:guardian.full_name', 'nullable', 'string', 'max:80'],
            'guardian.national_id' => ['nullable', 'string', 'max:60'],
            'guardian.phone' => ['nullable', 'string', 'max:30'],
            'guardian.address' => ['nullable', 'string'],
            'guardian.effective_from' => ['nullable', 'date'],
        ];
    }
}
