<?php

namespace App\Http\Requests\Dispositions;

use App\Models\SponsorBalanceDisposition;
use Illuminate\Foundation\Http\FormRequest;

class CancelPendingDispositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('disposePending', SponsorBalanceDisposition::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }
}
