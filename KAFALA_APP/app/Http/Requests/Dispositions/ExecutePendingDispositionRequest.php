<?php

namespace App\Http\Requests\Dispositions;

use App\Models\SponsorBalanceDisposition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExecutePendingDispositionRequest extends FormRequest
{
    /**
     * m-2: Check exact target permission when disposition_type is known; when missing or invalid,
     * require refund OR donate permission so unauthorized callers always receive 403
     * while authorized callers with bad input receive 422.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        return match ($this->input('disposition_type')) {
            'refund' => $user->can('refund', SponsorBalanceDisposition::class),
            'donation' => $user->can('donate', SponsorBalanceDisposition::class),
            default => $user->can('refund', SponsorBalanceDisposition::class)
                || $user->can('donate', SponsorBalanceDisposition::class),
        };
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'disposition_type' => ['required', Rule::in(['refund', 'donation'])],
            'payment_method_id' => [
                'nullable',
                'required_if:disposition_type,refund',
                'integer',
                Rule::exists('payment_methods', 'id'),
            ],
            'transaction_reference' => ['nullable', 'string', 'max:120'],
            'reason' => ['nullable', 'string', 'min:3', 'max:2000'],
            'evidence_note' => [
                'nullable',
                'required_if:disposition_type,donation',
                'string',
                'max:2000',
            ],
        ];
    }
}
