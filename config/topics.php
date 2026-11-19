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
    ],
];