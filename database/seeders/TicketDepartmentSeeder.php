<?php

namespace Database\Seeders;

use App\Models\TicketDepartment;
use Illuminate\Database\Seeder;

class TicketDepartmentSeeder extends Seeder
{
    public function run(): void
    {
        $departments = [
            [
                'name' => 'پشتیبانی فنی',
                'description' => 'مشکلات فنی سایت، ورود و ثبت‌نام، بارگذاری فایل و خطاهای سیستمی',
            ],
            [
                'name' => 'امور هنرمندان و آثار',
                'description' => 'سوالات مربوط به پروفایل هنرمندان، تأیید حساب و بررسی آثار هنری',
            ],
            [
                'name' => 'فراخوان‌ها و همکاری',
                'description' => 'پرسش‌های مرتبط با فراخوان‌ها، رویدادها و همکاری‌های هنری',
            ],
            [
                'name' => 'پیشنهادات و انتقادات',
                'description' => 'دیدگاه‌ها، پیشنهادها و گزارش مشکلات محتوایی',
            ],
        ];

        foreach ($departments as $department) {
            TicketDepartment::firstOrCreate(
                ['name' => $department['name']],
                [
                    'description' => $department['description'],
                    'is_active' => true,
                ]
            );
        }
    }
}
