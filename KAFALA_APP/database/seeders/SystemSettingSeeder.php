<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            [
                'key' => 'currency',
                'value' => ['code' => 'LYD', 'symbol' => 'د.ل'],
                'description' => 'العملة الافتراضية للنظام',
            ],
            [
                'key' => 'receipt_prefix',
                'value' => 'REC',
                'description' => 'بادئة أرقام إيصالات القبض',
            ],
            [
                'key' => 'disbursement_prefix',
                'value' => 'DIS',
                'description' => 'بادئة أرقام سندات الصرف',
            ],
            [
                'key' => 'alert_months_before',
                'value' => 3,
                'description' => 'عدد أشهر التنبيه المسبق قبل الانتقال لفئة عمرية جديدة',
            ],
            [
                'key' => 'association_name',
                'value' => 'منظومة كفالة الأيتام',
                'description' => 'اسم الجمعية في ترويسة التقارير والإيصالات',
            ],
        ];

        foreach ($settings as $setting) {
            SystemSetting::firstOrCreate(
                ['key' => $setting['key']],
                [
                    'value' => $setting['value'],
                    'description' => $setting['description'],
                ],
            );
        }
    }
}
