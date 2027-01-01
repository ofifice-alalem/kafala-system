<?php

namespace App\Http\Requests\Allocations;

use App\Models\SponsorshipAllocation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTopUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', SponsorshipAllocation::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'base_item_id' => ['required', 'integer', Rule::exists('receipt_items', 'id')],
            'amount' => ['required', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'allocation_number' => ['prohibited'],
            'sponsor_id' => ['prohibited'],
            'status' => ['prohibited'],
            'created_by' => ['prohibited'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('amount') && is_numeric($this->input('amount')) && ! is_string($this->input('amount'))) {
            $this->merge([
                'amount' => (string) $this->input('amount'),
            ]);
        }
    }
}
