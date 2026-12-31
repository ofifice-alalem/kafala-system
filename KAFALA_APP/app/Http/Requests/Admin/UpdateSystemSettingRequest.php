<?php

namespace App\Http\Requests\Admin;

use App\Models\SystemSetting;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSystemSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('system_admin') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var SystemSetting|null $setting */
        $setting = $this->route('setting');
        $key = $setting?->key;

        $valueRules = match ($key) {
            'currency' => ['required', 'array'],
            'alert_months_before' => ['required', 'integer', 'min:1', 'max:12'],
            'receipt_prefix', 'disbursement_prefix' => ['required', 'string', 'max:20', 'alpha_num'],
            'association_name' => ['required', 'string', 'max:180'],
            default => ['present'],
        };

        $rules = [
            'value' => $valueRules,
            'description' => ['nullable', 'string', 'max:255'],
        ];

        if ($key === 'currency') {
            $rules['value.code'] = ['required', 'string', 'size:3'];
            $rules['value.symbol'] = ['required', 'string', 'max:10'];
        }

        return $rules;
    }
}
