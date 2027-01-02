<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInKindAidTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('aid.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $aidTypeId = $this->route('inKindAidType')?->id;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:120', Rule::unique('in_kind_aid_types', 'name')->ignore($aidTypeId)],
            'unit' => ['sometimes', 'required', 'string', 'max:40'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
