<?php

return [
    'topics' => [
        'recruitment' => [
            'label' => 'فرآیند استخدام',
            'description' => 'آگهی‌های شغلی و کارجویان',
            'icon' => 'briefcase',
            'sort_order' => 1,
            'default_collection' => 'jobvision-chat',
            'collections' => ['jobvision-chat', 'candidates'],
            'prompt_base_slug' => 'base.persona',
            'prompt_classifier_slug' => 'classifier.intent',
            'allowed_tools' => ['retrieve_context', 'vector_search', 'hybrid_search', 'candidates', 'screen_candidate', 'render_dynamic_ui'],
            'examples' => [
                'چه شغل‌های فعالی داریم؟',
                'تعداد متقاضیان آگهی X چقدر است؟',
                'کارجویان مرتبط با مهندسی مکانیک را پیدا کن',
            ],
        ],

        'test' => [
            'label' => 'Test',
            'description' => 'Test topic backed by the test collection.',
            'icon' => 'test-tube',
            'sort_order' => 2,
            'default_collection' => 'test',
            'collections' => ['test'],
            'prompt_base_slug' => 'base.persona',
            'prompt_classifier_slug' => 'classifier.intent',
            'allowed_tools' => ['retrieve_context', 'vector_search', 'hybrid_search'],
            'examples' => [
                'What is in the test collection?',
                'Show me test documents.',
            ],
        ],

        'health' => [
            'label' => 'سلامتی',
            'description' => 'موضوعات مرتبط با سلامت و درمان',
            'icon' => 'heart-pulse',
            'sort_order' => 3,
            'default_collection' => 'health',
            'collections' => ['health'],
            'prompt_base_slug' => 'base.persona',
            'prompt_classifier_slug' => 'classifier.intent',
            'allowed_tools' => ['retrieve_context', 'vector_search', 'hybrid_search'],
            'examples' => [
                'مقالات سلامتی چیست؟',
                'نمایش اسناد مرتبط با درمان',
            ],
        ],

        'company-profile' => [
            'label' => 'درباره شرکت',
            'description' => 'پروفایل، خدمات و اطلاعات پایه شرکت.',
            'icon' => 'building',
            'sort_order' => 4,
            'default_collection' => 'company-profile',
            'collections' => ['company-profile'],
            'prompt_base_slug' => 'base.persona',
            'prompt_classifier_slug' => 'classifier.intent',
            'allowed_tools' => ['retrieve_context', 'vector_search', 'hybrid_search'],
            'examples' => [
                'شرکت چه خدمات‌ای ارائه می‌دهد؟',
                'آدرس و تماس شرکت چیست؟',
                'شرکت چه زمانی راه‌اندازی شد؟',
            ],
        ],
    ],
];