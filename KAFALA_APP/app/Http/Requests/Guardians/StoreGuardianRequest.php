<?php

namespace App\Http\Requests\Guardians;

use App\Models\Guardian;
use Illuminate\Foundation\Http\FormRequest;

class StoreGuardianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Guardian::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'orphan_id' => ['prohibited'],
            'is_current' => ['prohibited'],
            'effective_to' => ['prohibited'],
            'full_name' => ['required', 'string', 'max:255'],
            'relationship' => ['required', 'string', 'max:80'],
            'national_id' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string'],
            'effective_from' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
