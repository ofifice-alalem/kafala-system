<?php

namespace App\Http\Requests\Orphans;

use App\Models\Orphan;
use Illuminate\Foundation\Http\FormRequest;

class TerminateOrphanBenefitRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Orphan|null $orphan */
        $orphan = $this->route('orphan');

        return $orphan !== null && ($this->user()?->can('terminateBenefit', $orphan) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'benefit_end_date' => ['required', 'date'],
            'benefit_end_reason' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }
}
