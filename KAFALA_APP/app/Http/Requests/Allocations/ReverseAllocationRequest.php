<?php

namespace App\Http\Requests\Allocations;

use App\Models\SponsorshipAllocation;
use Illuminate\Foundation\Http\FormRequest;

class ReverseAllocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var SponsorshipAllocation|null $allocation */
        $allocation = $this->route('allocation');

        return $allocation !== null && ($this->user()?->can('reverse', $allocation) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reversal_reason' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }
}
