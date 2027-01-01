<?php

namespace App\Http\Requests\Families;

use App\Models\Family;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFamilyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! $user->can('create', Family::class)) {
            return false;
        }

        if ($this->exists('notes') && ! $user->can('updateNotes', Family::class)) {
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
            'orphan_type' => ['required', Rule::in(['father_deceased', 'both_parents_deceased'])],
            'members_count' => ['nullable', 'integer', 'min:1', 'max:255'],
            'primary_phone' => ['nullable', 'string', 'max:30'],
            'secondary_phone' => ['nullable', 'string', 'max:30'],
            'area' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string'],
            'status' => ['nullable', Rule::in(['active', 'benefit_ended'])],
            'notes' => ['nullable', 'string'],

            'children' => ['nullable', 'array'],
            'children.*.orphan_code' => ['prohibited'],
            'children.*.full_name' => ['required', 'string', 'max:255'],
            'children.*.legacy_serial' => ['nullable', 'integer', 'min:1'],
            'children.*.national_id' => ['nullable', 'string', 'max:60'],
            'children.*.is_foreign' => ['nullable', 'boolean'],
            'children.*.gender' => ['required', Rule::in(['male', 'female'])],
            'children.*.birth_date' => ['required', 'date', 'before_or_equal:today'],
            'children.*.orphan_type' => ['prohibited'],
            'children.*.birth_order' => ['nullable', 'integer', 'min:1', 'max:255'],
            'children.*.benefit_start_date' => ['required', 'date'],
        ];
    }
}
