<?php

namespace App\Http\Requests\Sponsorships;

use App\Models\Sponsorship;
use Illuminate\Foundation\Http\FormRequest;

class CompleteFirstBillingMonthRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Sponsorship|null $sponsorship */
        $sponsorship = $this->route('sponsorship');

        return $sponsorship !== null && ($this->user()?->can('update', $sponsorship) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'start_billing_year' => ['required', 'integer', 'min:2000', 'max:9999'],
            'start_billing_month' => ['required', 'integer', 'between:1,12'],
        ];
    }
}
