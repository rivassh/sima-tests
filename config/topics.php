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
            'allowed_tools' => ['retrieve_context', 'vector_search', 'hybrid_search', 'candidates', 'screen_candidate', 'render_dynamic_ui', 'search_net', 'city_lookup', 'sort_by', 'final_answer'],
            'tool_chain' => ['search_net', 'city_lookup', 'sort_by', 'final_answer'],
            'examples' => [
                'چه شغل‌های فعالی داریم؟',
                'تعداد متقاضیان آگهی X چقدر است؟',
                'کارجویان مرتبط با مهندسی مکانیک را پیدا کن',
            ],
            // Per-topic guardrail overrides (boolean enable/disable per guardrail)
            'guardrail_config' => [
                'pii_enabled' => true,
                'toxicity_enabled' => true,
                'language_enabled' => true,
                'faq_enabled' => false,
                'cost_guard_enabled' => true,
                'injection_enabled' => true,
                'candidate_names_enabled' => true,
            ],
            // Per-topic guardrail RULES (patterns, regex, etc.) - merged with global rules
            'guardrail_rules' => [
                'pii_enabled' => [
                    'patterns' => ['custom-pii-pattern'],
                ],
                'injection_enabled' => [
                    'allowed_intents' => ['safe_intent'],
                ],
            ],
            // Chat actions panel config
            'chat_actions_config' => [
                'stat_chips' => [
                    [
                        'key' => 'candidates',
                        'label' => 'کارجو',
                        'icon' => 'users',
                        'endpoint' => '/api/v1/chat/stats?type=candidates',
                        'refresh_interval' => 30000,
                    ],
                    [
                        'key' => 'hr',
                        'label' => 'کارمند',
                        'icon' => 'building',
                        'endpoint' => '/api/v1/chat/stats?type=hr',
                        'refresh_interval' => 60000,
                        'sub_label_key' => 'departments',
                    ],
                ],
                'action_buttons' => [
                    [
                        'key' => 'collect-jobvision',
                        'label' => 'دریافت داده و رزومه‌های جدید از JobVision',
                        'icon' => 'download-cloud',
                        'action' => 'collect-jobvision',
                        'requires_permission' => 'hr.candidates.collect',
                        'confirm' => true,
                        'confirm_message' => 'آیا از دریافت داده و رزومه‌های جدید JobVision مطمئن هستید؟',
                    ],
                    [
                        'key' => 'sync',
                        'label' => 'همگام‌سازی (Sync)',
                        'icon' => 'refresh-cw',
                        'action' => 'sync',
                        'requires_permission' => 'hr.sync',
                    ],
                ],
                'panel' => [
                    'title' => 'configure_settings',
                    'collapsible' => true,
                    'default_open' => false,
                ],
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
            'allowed_tools' => ['retrieve_context', 'vector_search', 'hybrid_search', 'search_net', 'city_lookup', 'sort_by', 'final_answer'],
            'tool_chain' => ['search_net', 'city_lookup', 'sort_by', 'final_answer'],
            'examples' => [
                'What is in the test collection?',
                'Show me test documents.',
            ],
            'guardrail_config' => [
                'pii_enabled' => true,
                'toxicity_enabled' => true,
                'language_enabled' => true,
                'faq_enabled' => false,
                'cost_guard_enabled' => true,
                'injection_enabled' => true,
                'candidate_names_enabled' => false,
            ],
            'guardrail_rules' => [],
            'chat_actions_config' => [
                'stat_chips' => [],
                'action_buttons' => [],
                'panel' => [
                    'title' => 'configure_settings',
                    'collapsible' => true,
                    'default_open' => false,
                ],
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
            'allowed_tools' => ['retrieve_context', 'vector_search', 'hybrid_search', 'search_net', 'city_lookup', 'sort_by', 'final_answer'],
            'tool_chain' => ['search_net', 'city_lookup', 'sort_by', 'final_answer'],
            'examples' => [
                'Reach more health articles',
                'نمایش اسناد مرتبط با درمان',
            ],
            'guardrail_config' => [
                'pii_enabled' => true,
                'toxicity_enabled' => true,
                'language_enabled' => true,
                'faq_enabled' => false,
                'cost_guard_enabled' => true,
                'injection_enabled' => true,
                'candidate_names_enabled' => false,
            ],
            'guardrail_rules' => [],
            'chat_actions_config' => [
                'stat_chips' => [
                    [
                        'key' => 'health_articles',
                        'label' => 'Reach more health articles',
                        'icon' => 'file-text',
                        'endpoint' => '/api/v1/chat/stats?type=health_articles',
                        'refresh_interval' => 60000,
                    ],
                ],
                'action_buttons' => [
                    [
                        'key' => 'refresh-health-index',
                        'label' => 'بروزرسانی ایندکس سلامتی',
                        'icon' => 'refresh-cw',
                        'action' => 'refresh-health-index',
                        'requires_permission' => 'admin.health.index',
                        'confirm' => true,
                        'confirm_message' => 'ایندکس سلامتی بروز شود؟',
                    ],
                ],
                'panel' => [
                    'title' => 'configure_settings',
                    'collapsible' => true,
                    'default_open' => false,
                ],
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
            'allowed_tools' => ['retrieve_context', 'vector_search', 'hybrid_search', 'search_net', 'city_lookup', 'sort_by', 'final_answer'],
            'tool_chain' => ['search_net', 'city_lookup', 'sort_by', 'final_answer'],
            'examples' => [
                'شرکت چه خدمات‌ای ارائه می‌دهد؟',
                'آدرس و تماس شرکت چیست؟',
                'شرکت چه زمانی راه‌اندازی شد؟',
            ],
            'guardrail_config' => [
                'pii_enabled' => true,
                'toxicity_enabled' => true,
                'language_enabled' => true,
                'faq_enabled' => false,
                'cost_guard_enabled' => true,
                'injection_enabled' => true,
                'candidate_names_enabled' => false,
            ],
            'guardrail_rules' => [],
            'chat_actions_config' => [
                'stat_chips' => [],
                'action_buttons' => [],
                'panel' => [
                    'title' => 'configure_settings',
                    'collapsible' => true,
                    'default_open' => false,
                ],
            ],
        ],
    ],
];
