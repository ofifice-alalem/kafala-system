<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'code' => 'system_admin',
                'name' => 'مدير النظام',
                'description' => 'صلاحيات كاملة لإدارة النظام والمستخدمين والإعدادات والمراجعة.',
                'permissions' => ['*'],
                'is_system' => true,
            ],
            [
                'code' => 'management_auditor',
                'name' => 'إدارة / مراجع',
                'description' => 'مراجعة واعتماد الاستثناءات والعكس والتصدير والاطلاع الكامل على التقارير.',
                'permissions' => [
                    'view',
                    'approve',
                    'reverse',
                    'print',
                    'export',
                    'families.view',
                    'orphans.view',
                    'guardians.view',
                    'expense_categories.view',
                    'expenses.view',
                    'treasury.view',
                    'aid.view',
                    'dashboard.view',
                    'reports.view',
                    'reports.export',
                ],
                'is_system' => true,
            ],
            [
                'code' => 'orphan_registrar',
                'name' => 'مسجل الأيتام والأسر',
                'description' => 'إدارة ملفات الأسر والأيتام والمسؤولين والمرفقات.',
                'permissions' => [
                    'view',
                    'create',
                    'update',
                    'print',
                    'families.view',
                    'families.create',
                    'families.update',
                    'orphans.view',
                    'orphans.create',
                    'orphans.update',
                    'orphans.terminate_benefit',
                    'guardians.view',
                    'guardians.create',
                    'guardians.update',
                ],
                'is_system' => true,
            ],
            [
                'code' => 'sponsorship_coordinator',
                'name' => 'منسق الكفالات',
                'description' => 'إدارة ملفات الكفلاء وعقود الكفالة والتنبيهات.',
                'permissions' => ['view', 'create', 'update', 'print'],
                'is_system' => true,
            ],
            [
                'code' => 'cashier',
                'name' => 'أمين الصندوق / التحصيل',
                'description' => 'تحصيل الكفالات وإصدار وطباعة إيصالات القبض.',
                'permissions' => ['view', 'create', 'print'],
                'is_system' => true,
            ],
            [
                'code' => 'disbursement_officer',
                'name' => 'موظف الصرف',
                'description' => 'صرف مستحقات الأيتام والمساعدات العينية وإصدار سندات الصرف.',
                'permissions' => ['view', 'create', 'print'],
                'is_system' => true,
            ],
            [
                'code' => 'expenses_officer',
                'name' => 'موظف المصروفات',
                'description' => 'إدارة بنود المصروفات العامة وتسجيل مصروفات الجمعية وعرض تقاريرها.',
                'permissions' => [
                    'view',
                    'expense_categories.view',
                    'expense_categories.manage',
                    'expenses.view',
                    'expenses.create',
                    'expenses.reverse',
                    'treasury.view',
                ],
                'is_system' => true,
            ],
            [
                'code' => 'aid_officer',
                'name' => 'موظف المساعدات العينية',
                'description' => 'إدارة أصناف المساعدات العينية وتسجيل وتعديل صرفها للأسر والأيتام.',
                'permissions' => [
                    'view',
                    'aid.view',
                    'aid.manage',
                    'aid.create',
                    'aid.update',
                ],
                'is_system' => true,
            ],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(
                ['code' => $role['code']],
                [
                    'name' => $role['name'],
                    'description' => $role['description'],
                    'permissions' => $role['permissions'],
                    'is_system' => $role['is_system'],
                ],
            );
        }
    }
}
