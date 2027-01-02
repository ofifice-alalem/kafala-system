<?php

namespace App\Http\Requests\Allocations;

use App\Models\SponsorshipAllocation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBatchAllocationRequest extends FormRequest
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
            'sponsor_id' => ['required', 'integer', Rule::exists('sponsors', 'id')],
            'items' => ['nullable', 'array'],
            'items.*.sponsorship_id' => ['required', 'integer', Rule::exists('sponsorships', 'id')],
            'items.*.billing_year' => ['required', 'integer', 'min:2000', 'max:9999'],
            'items.*.billing_month' => ['required', 'integer', 'between:1,12'],
            'top_ups' => ['nullable', 'array'],
            'top_ups.*.base_item_id' => ['required', 'integer', Rule::exists('receipt_items', 'id')],
            'top_ups.*.amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $items = $this->input('items', []);
            $topUps = $this->input('top_ups', []);
            if (empty($items) && empty($topUps)) {
                $validator->errors()->add('items', 'يجب اختيار شهر واحد على الأقل للتخصيص أو التكميل.');
            }
        });
    }
}
