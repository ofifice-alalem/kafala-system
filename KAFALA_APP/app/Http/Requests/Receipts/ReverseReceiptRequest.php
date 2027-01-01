<?php

namespace App\Http\Requests\Receipts;

use App\Models\Receipt;
use Illuminate\Foundation\Http\FormRequest;

class ReverseReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Receipt|null $receipt */
        $receipt = $this->route('receipt');

        return $receipt !== null && ($this->user()?->can('reverse', $receipt) ?? false);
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
