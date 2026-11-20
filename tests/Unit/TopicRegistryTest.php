<?php

namespace Tests\Unit;

use App\Modules\Chat\Services\TopicRegistry;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TopicRegistryTest extends TestCase
{
    public function test_all_returns_config_when_topics_table_empty(): void
    {
        $registry = new TopicRegistry;

        $topics = $registry->all();

        $this->assertArrayHasKey('recruitment', $topics);
        $this->assertSame('فرآیند استخدام', $topics['recruitment']['label']);
    }

    public function test_all_returns_db_topics_when_table_has_rows(): void
    {
        DB::table('topics')->insert([
            'slug' => 'engineering',
            'label' => 'Engineering',
            'description' => 'Engineering topics',
            'icon' => 'gear',
            'enabled' => true,
            'sort_order' => 1,
            'default_collection' => 'org-docs',
            'collections' => json_encode(['org-docs', 'engineering-standards']),
            'allowed_tools' => json_encode(['retrieve_context']),
            'examples' => json_encode(['how do I build this?']),
            'prompt_base_slug' => 'base.persona',
            'prompt_classifier_slug' => 'classifier.intent',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $registry = new TopicRegistry;
        $topics = $registry->all();

        $this->assertArrayHasKey('engineering', $topics);
        $this->assertSame('Engineering', $topics['engineering']['label']);
        $this->assertSame('org-docs', $topics['engineering']['default_collection']);
        $this->assertSame(['org-docs', 'engineering-standards'], $topics['engineering']['collections']);
        $this->assertSame(['retrieve_context'], $topics['engineering']['allowed_tools']);
        $this->assertSame(['how do I build this?'], $topics['engineering']['examples']);
        $this->assertSame('base.persona', $topics['engineering']['prompt_base_slug']);
        $this->assertSame('classifier.intent', $topics['engineering']['prompt_classifier_slug']);
    }

    public function test_get_returns_db_topic_over_config(): void
    {
        DB::table('topics')->insert([
            'slug' => 'recruitment',
            'label' => 'DB Recruitment',
            'description' => 'From DB',
            'icon' => 'briefcase',
            'enabled' => true,
            'sort_order' => 1,
            'default_collection' => 'candidates',
            'collections' => json_encode(['candidates']),
            'allowed_tools' => json_encode(['candidates']),
            'examples' => json_encode([]),
            'prompt_base_slug' => 'base.persona',
            'prompt_classifier_slug' => 'classifier.intent',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $registry = new TopicRegistry;
        $topic = $registry->get('recruitment');

        $this->assertNotNull($topic);
        $this->assertSame('DB Recruitment', $topic['label']);
        $this->assertSame('candidates', $topic['default_collection']);
    }

    public function test_get_falls_back_to_config_when_topic_not_in_db(): void
    {
        $registry = new TopicRegistry;
        $topic = $registry->get('recruitment');

        $this->assertNotNull($topic);
        $this->assertSame('فرآیند استخدام', $topic['label']);
    }

    public function test_first_enabled_slug_returns_db_topic_when_available(): void
    {
        DB::table('topics')->insert([
            'slug' => 'engineering',
            'label' => 'Engineering',
            'enabled' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $registry = new TopicRegistry;
        $slug = $registry->firstEnabledSlug();

        $this->assertSame('engineering', $slug);
    }

    public function test_disabled_topics_excluded_from_all(): void
    {
        DB::table('topics')->insert([
            'slug' => 'disabled-topic',
            'label' => 'Disabled',
            'enabled' => false,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $registry = new TopicRegistry;
        $topics = $registry->all();

        $this->assertArrayNotHasKey('disabled-topic', $topics);
    }
}
