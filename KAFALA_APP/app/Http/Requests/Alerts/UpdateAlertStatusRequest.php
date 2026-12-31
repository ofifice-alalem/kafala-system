<?php

namespace App\Http\Requests\Alerts;

use App\Models\Alert;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAlertStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Alert|null $alert */
        $alert = $this->route('alert');

        return $alert !== null && ($this->user()?->can('update', $alert) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['acknowledged', 'resolved'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
