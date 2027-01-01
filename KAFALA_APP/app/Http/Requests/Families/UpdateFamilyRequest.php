<?php

namespace App\Http\Requests\Families;

use App\Models\Family;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFamilyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        /** @var Family|null $family */
        $family = $this->route('family');

        if ($user === null || $family === null || ! $user->can('update', $family)) {
            return false;
        }

        if ($this->exists('notes') && ! $user->can('updateNotes', $family)) {
            return false;
        }

        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'family_code' => ['prohibited'],
            'family_book_number' => ['nullable', 'string', 'max:60'],
            'family_name' => ['required', 'string', 'max:255'],
            'deceased_father_name' => ['nullable', 'string', 'max:255'],
            'father_death_date' => ['nullable', 'date'],
            'mother_name' => ['nullable', 'string', 'max:255'],
            'mother_status' => ['nullable', 'string', 'max:80'],
            'orphan_type' => ['sometimes', 'required', Rule::in(['father_deceased', 'both_parents_deceased'])],
            'members_count' => ['nullable', 'integer', 'min:1', 'max:255'],
            'primary_phone' => ['nullable', 'string', 'max:30'],
            'secondary_phone' => ['nullable', 'string', 'max:30'],
            'area' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'benefit_ended'])],
            'benefit_ended_at' => ['nullable', 'date'],
            'benefit_end_reason' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
