<?php

namespace Database\Seeders\HR;

use App\Modules\HR\Models\FormAssignment;
use Illuminate\Database\Seeder;

class MpHrFrm0037Seeder extends Seeder
{
    public function run(): void
    {
        $title = 'فرم اطلاعات پرسنلی (MP-HR-FRM-0037)';

        $adminId = null;
        try {
            $admin = \App\Models\User::where('email', 'admin@sima.local')->first();
            $adminId = $admin?->id;
        } catch (\Throwable $e) {
            $adminId = null;
        }

        $assignedIds = [];
        $envIds = env('MP_HR_FRM_0037_ASSIGNED_USER_IDS');
        if ($envIds) {
            $assignedIds = array_values(array_filter(array_map('trim', explode(',', $envIds))));
        } else {
            foreach (['recruiter@sima.local', 'hm@sima.local'] as $email) {
                $u = \App\Modules\HR\Models\User::where('email', $email)->first();
                if ($u) {
                    $assignedIds[] = $u->id;
                }
            }
        }

        $items = [
            ['key' => 'full_name', 'label' => 'نام و نام خانوادگی', 'required' => true],
            ['key' => 'national_id', 'label' => 'کد ملی', 'required' => true],
            ['key' => 'birth_date', 'label' => 'تاریخ تولد', 'required' => true],
            ['key' => 'birth_place', 'label' => 'محل تولد', 'required' => false],
            ['key' => 'father_name', 'label' => 'نام پدر', 'required' => false],
            ['key' => 'mobile', 'label' => 'تلفن همراه', 'required' => true],
            ['key' => 'email', 'label' => 'ایمیل', 'required' => false],
            ['key' => 'address', 'label' => 'آدرس', 'required' => false],
            ['key' => 'spouse_full_name', 'label' => 'نام و نام خانوادگی همسر', 'required' => false],
            ['key' => 'spouse_national_id', 'label' => 'کد ملی همسر', 'required' => false],
            ['key' => 'spouse_birth_date', 'label' => 'تاریخ تولد همسر', 'required' => false],
            ['key' => 'spouse_job', 'label' => 'شغل همسر', 'required' => false],
        ];
        for ($i = 1; $i <= 5; $i++) {
            $items[] = ['key' => "child_{$i}_full_name", 'label' => "فرزند {$i} - نام و نام خانوادگی", 'required' => false];
            $items[] = ['key' => "child_{$i}_birth_date", 'label' => "فرزند {$i} - تاریخ تولد", 'required' => false];
            $items[] = ['key' => "child_{$i}_national_id", 'label' => "فرزند {$i} - کد ملی", 'required' => false];
        }
        for ($i = 1; $i <= 2; $i++) {
            $items[] = ['key' => "dependent_{$i}_full_name", 'label' => "تابع {$i} - نام و نام خانوادگی", 'required' => false];
            $items[] = ['key' => "dependent_{$i}_relation", 'label' => "تابع {$i} - نسبت", 'required' => false];
        }
        $items[] = ['key' => 'completion_date', 'label' => 'تاریخ تکمیل', 'required' => true];
        $items[] = ['key' => 'signature', 'label' => 'امضا / اثر انگشت', 'required' => true];

        FormAssignment::updateOrCreate(
            ['title' => $title],
            [
                'description' => 'فرم اطلاعات پرسنلی MP-HR-FRM-0037',
                'type' => FormAssignment::TYPE_CHECKLIST,
                'checklist_items' => $items,
                'created_by' => $adminId ?? \App\Models\User::first()?->id,
                'assigned_to_type' => FormAssignment::ASSIGNEE_USER,
                'assigned_to_ids' => $assignedIds,
                'status' => FormAssignment::STATUS_ACTIVE,
            ]
        );
    }
}
