<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateInKindAidDisbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('aid.update') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'aid_type_id' => ['sometimes', 'required', 'integer', 'exists:in_kind_aid_types,id'],
            'family_id' => ['sometimes', 'required', 'integer', 'exists:families,id'],
            'orphan_id' => ['nullable', 'integer', 'exists:orphans,id'],
            'quantity' => ['sometimes', 'required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'disbursement_date' => ['sometimes', 'required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
