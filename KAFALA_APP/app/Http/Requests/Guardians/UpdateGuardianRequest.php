<?php

namespace App\Http\Requests\Guardians;

use App\Models\Guardian;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGuardianRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Guardian|null $guardian */
        $guardian = $this->route('guardian');

        return $guardian !== null && ($this->user()?->can('update', $guardian) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'orphan_id' => ['prohibited'],
            'is_current' => ['prohibited'],
            'effective_from' => ['prohibited'],
            'effective_to' => ['prohibited'],
            'full_name' => ['required', 'string', 'max:255'],
            'relationship' => ['required', 'string', 'max:80'],
            'national_id' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
