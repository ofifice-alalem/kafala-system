<?php

namespace App\Http\Requests\Disbursements;

use App\Models\Disbursement;
use Illuminate\Foundation\Http\FormRequest;

class ReverseDisbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Disbursement|null $disbursement */
        $disbursement = $this->route('disbursement');

        return $disbursement !== null && ($this->user()?->can('reverse', $disbursement) ?? false);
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
