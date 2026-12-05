<?php

use App\Modules\HR\Models\FormAssignment;
use App\Modules\HR\Models\FormSubmission;

return [

    /*
    |--------------------------------------------------------------------------
    | Personnel Information Request — Category Map
    |--------------------------------------------------------------------------
    |
    | Canonical map of the 14 categories required by the personnel information
    | request (Req2), transcribed from the HR form and the sample folder
    | structure note. Used by the upload API, validation, and ZIP export.
    |
    | Each entry:
    |   key          — stable identifier used in DB and ZIP folder names
    |   label        — Persian display name
    |   subitems     — optional list of sub-keys within the category
    |   type         — "file" | "text" | "number" | "date"
    |   multiple     — whether multiple files are accepted
    |   required     — whether at least one file/response is required
    |   conditional  — if true, upload is optional (employee may not have this)
    |
    */

    'categories' => [
        [
            'key' => '1-رزومه کاری در فرمت شخصی',
            'label' => 'رزومه کاری',
            'type' => 'file',
            'multiple' => false,
            'required' => true,
            'conditional' => false,
            'subitems' => [],
            'mime_types' => ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'max_size_kb' => 5120,
        ],
        [
            'key' => '2-فرم پرسشنامه اطلاعات',
            'label' => 'فرم پرسشنامه اطلاعات',
            'type' => 'file',
            'multiple' => false,
            'required' => true,
            'conditional' => false,
            'subitems' => [],
            'mime_types' => ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'max_size_kb' => 5120,
        ],
        [
            'key' => '3-عکس پرسنلی',
            'label' => 'عکس پرسنلی',
            'type' => 'file',
            'multiple' => false,
            'required' => true,
            'conditional' => false,
            'subitems' => [],
            'mime_types' => ['image/jpeg', 'image/png'],
            'max_size_kb' => 2048,
        ],
        [
            'key' => '4-کلیه صفحات شناسنامه',
            'label' => 'کلیه صفحات شناسنامه',
            'type' => 'file',
            'multiple' => false,
            'required' => true,
            'conditional' => false,
            'subitems' => [],
            'mime_types' => ['image/jpeg', 'image/png', 'application/pdf'],
            'max_size_kb' => 10240,
        ],
        [
            'key' => '5-کارت ملی',
            'label' => 'کارت ملی',
            'type' => 'file',
            'multiple' => false,
            'required' => true,
            'conditional' => false,
            'subitems' => [
                ['key' => 'روی کارت', 'label' => 'روی کارت'],
                ['key' => 'پشت کارت', 'label' => 'پشت کارت'],
            ],
            'mime_types' => ['image/jpeg', 'image/png'],
            'max_size_kb' => 2048,
        ],
        [
            'key' => '6-کارت پایان خدمت',
            'label' => 'کارت پایان خدمت',
            'type' => 'file',
            'multiple' => false,
            'required' => false,
            'conditional' => true,
            'condition_field' => 'has_military_service',
            'subitems' => [
                ['key' => 'روی کارت', 'label' => 'روی کارت'],
                ['key' => 'پشت کارت', 'label' => 'پشت کارت'],
            ],
            'mime_types' => ['image/jpeg', 'image/png'],
            'max_size_kb' => 2048,
        ],
        [
            'key' => '7-تمامی مدارک تحصیلی',
            'label' => 'تمامی مدارک تحصیلی',
            'type' => 'file',
            'multiple' => true,
            'required' => true,
            'conditional' => false,
            'subitems' => [
                ['key' => '1-دیپلم', 'label' => 'دیپلم'],
                ['key' => '2-کاردانی', 'label' => 'کاردانی'],
                ['key' => '3-کارشناسی', 'label' => 'کارشناسی'],
                ['key' => '4-کارشناسی ارشد', 'label' => 'کارشناسی ارشد'],
                ['key' => '5-دکتری', 'label' => 'دکتری'],
                ['key' => '6-گواهی اشتغال به تحصیل برای دانشجو ها', 'label' => 'گواهی اشتغال به تحصیل'],
            ],
            'mime_types' => ['image/jpeg', 'image/png', 'application/pdf'],
            'max_size_kb' => 10240,
        ],
        [
            'key' => '8-کد رهگیری مدرک تحصیلی',
            'label' => 'کد رهگیری مدرک تحصیلی',
            'type' => 'text',
            'multiple' => false,
            'required' => true,
            'conditional' => false,
            'subitems' => [],
            'validation_rules' => 'regex:/^[0-9]{6,20}$/',
        ],
        [
            'key' => '9-سوابق بیمه',
            'label' => 'سوابق بیمه',
            'type' => 'file',
            'multiple' => false,
            'required' => true,
            'conditional' => false,
            'subitems' => [
                ['key' => 'به صورت تجمیعی', 'label' => 'به صورت تجمیعی'],
                ['key' => 'به صورت تلفیقی', 'label' => 'به صورت تلفیقی'],
                ['key' => 'کد رمز سوابق بیمه', 'label' => 'کد رمز سوابق بیمه'],
            ],
            'mime_types' => ['image/jpeg', 'image/png', 'application/pdf'],
            'max_size_kb' => 10240,
        ],
        [
            'key' => '10-شماره حساب',
            'label' => 'شماره حساب',
            'type' => 'text',
            'multiple' => false,
            'required' => true,
            'conditional' => false,
            'subitems' => [],
            'validation_rules' => 'regex:/^[0-9]{8,24}$/',
        ],
        [
            'key' => '11-گواهی کد پستی',
            'label' => 'گواهی کد پستی',
            'type' => 'file',
            'multiple' => false,
            'required' => true,
            'conditional' => false,
            'subitems' => [],
            'mime_types' => ['image/jpeg', 'image/png', 'application/pdf'],
            'max_size_kb' => 5120,
        ],
        [
            'key' => '12-گواهی نامه آموزشی',
            'label' => 'گواهی نامه آموزشی',
            'type' => 'file',
            'multiple' => true,
            'required' => false,
            'conditional' => true,
            'subitems' => [
                ['key' => 'New folder', 'label' => 'New folder'],
            ],
            'mime_types' => ['image/jpeg', 'image/png', 'application/pdf'],
            'max_size_kb' => 10240,
        ],
        [
            'key' => '13-مدارک همسر و خانواده',
            'label' => 'مدارک همسر و خانواده',
            'type' => 'file',
            'multiple' => true,
            'required' => false,
            'conditional' => true,
            'condition_field' => 'has_spouse',
            'subitems' => [
                ['key' => 'فرزندان', 'label' => 'فرزندان'],
                ['key' => 'همسر', 'label' => 'همسر'],
                ['key' => 'گواهی اشتغال به تحصیل فرزندان بالای 18 سال', 'label' => 'گواهی اشتغال به تحصیل فرزندان بالای 18 سال'],
            ],
            'mime_types' => ['image/jpeg', 'image/png', 'application/pdf'],
            'max_size_kb' => 10240,
        ],
        [
            'key' => '14-نمونه امضا',
            'label' => 'نمونه امضا',
            'type' => 'file',
            'multiple' => false,
            'required' => true,
            'conditional' => false,
            'subitems' => [],
            'mime_types' => ['image/jpeg', 'image/png'],
            'max_size_kb' => 2048,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Derived helpers (computed at runtime, not stored)
    |--------------------------------------------------------------------------
    */

    'category_keys' => [
        '1-رزومه کاری در فرمت شخصی',
        '2-فرم پرسشنامه اطلاعات',
        '3-عکس پرسنلی',
        '4-کلیه صفحات شناسنامه',
        '5-کارت ملی',
        '6-کارت پایان خدمت',
        '7-تمامی مدارک تحصیلی',
        '8-کد رهگیری مدرک تحصیلی',
        '9-سوابق بیمه',
        '10-شماره حساب',
        '11-گواهی کد پستی',
        '12-گواهی نامه آموزشی',
        '13-مدارک همسر و خانواده',
        '14-نمونه امضا',
    ],

    'hr_only_categories' => [
        // Add keys for any categories visible only to HR (none in Req2 currently)
    ],

];