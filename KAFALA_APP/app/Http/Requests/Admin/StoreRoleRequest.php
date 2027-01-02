<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRoleRequest extends FormRequest
{
    /**
     * @var array<int, string>
     */
    public const ALLOWED_PERMISSIONS = [
        '*',
        'view',
        'create',
        'update',
        'approve',
        'reverse',
        'print',
        'export',
        'families.view',
        'families.create',
        'families.update',
        'families.notes.view',
        'families.notes.update',
        'orphans.view',
        'orphans.create',
        'orphans.update',
        'orphans.terminate_benefit',
        'guardians.view',
        'guardians.create',
        'guardians.update',
        'age_brackets.view',
        'age_brackets.manage',
        'rates.view',
        'rates.manage',
        'rates.approve',
        'sponsors.view',
        'sponsors.create',
        'sponsors.update',
        'sponsorships.view',
        'sponsorships.create',
        'sponsorships.update',
        'alerts.view',
        'alerts.manage',
        'receipts.view',
        'receipts.create',
        'receipts.reverse',
        'receipts.print',
        'allocations.view',
        'allocations.create',
        'allocations.reverse',
        'sponsor_accounts.view',
        'sponsor_accounts.dispose_pending',
        'sponsor_accounts.refund',
        'sponsor_accounts.donate',
        'disbursements.view',
        'disbursements.create',
        'disbursements.reverse',
        'disbursements.print',
        'disbursements.approve_exception',
        'expense_categories.view',
        'expense_categories.manage',
        'expenses.view',
        'expenses.create',
        'expenses.reverse',
        'treasury.view',
        'aid.view',
        'aid.manage',
        'aid.create',
        'aid.update',
        'dashboard.view',
        'reports.view',
        'reports.export',
        'attachments.view',
        'attachments.create',
    ];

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
            'code' => ['required', 'string', 'max:60', 'alpha_dash', Rule::unique('roles', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(self::ALLOWED_PERMISSIONS)],
        ];
    }
}
