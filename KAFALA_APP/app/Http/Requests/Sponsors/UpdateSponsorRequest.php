<?php

namespace App\Http\Requests\Sponsors;

use App\Models\Sponsor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSponsorRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Sponsor|null $sponsor */
        $sponsor = $this->route('sponsor');

        return $sponsor !== null && ($this->user()?->can('update', $sponsor) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'sponsor_code' => ['prohibited'],
            'full_name' => ['required', 'string', 'max:255'],
            'sponsor_type' => ['required', Rule::in(['individual', 'organization', 'group'])],
            'national_id' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:30'],
            'secondary_phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
            'notes' => ['nullable', 'string'],
        ];
    }
}
