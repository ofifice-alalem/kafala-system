<?php

namespace App\Http\Requests\Sponsorships;

use App\Models\Sponsorship;
use Illuminate\Foundation\Http\FormRequest;

class PauseSponsorshipRequest extends FormRequest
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
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
