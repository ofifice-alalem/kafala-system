<?php

namespace App\Http\Requests\Allocations;

use App\Models\SponsorshipAllocation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAllocationRequest extends FormRequest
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
            'items' => ['required', 'array', 'min:1'],
            'items.*.sponsorship_id' => ['required', 'integer', Rule::exists('sponsorships', 'id')],
            'items.*.billing_year' => ['required', 'integer', 'min:2000', 'max:9999'],
            'items.*.billing_month' => ['required', 'integer', 'between:1,12'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'allocation_number' => ['prohibited'],
            'total_amount' => ['prohibited'],
            'orphan_share_total' => ['prohibited'],
            'association_share_total' => ['prohibited'],
            'sponsorship_rate_id' => ['prohibited'],
            'status' => ['prohibited'],
            'reversed_allocation_id' => ['prohibited'],
            'reversal_reason' => ['prohibited'],
            'created_by' => ['prohibited'],
        ];
    }
}
