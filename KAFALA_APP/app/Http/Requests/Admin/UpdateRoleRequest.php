<?php

namespace App\Http\Requests\Admin;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateRoleRequest extends FormRequest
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
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(StoreRoleRequest::ALLOWED_PERMISSIONS)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var Role|null $role */
            $role = $this->route('role');
            if ($role?->code === 'system_admin' && ! in_array('*', (array) $this->input('permissions', []), true)) {
                $validator->errors()->add(
                    'permissions',
                    'لا يمكن إزالة صلاحية الوصول الكامل (*) من دور مدير النظام.'
                );
            }
        });
    }
}
