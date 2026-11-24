<?php

namespace Tests\Feature;

use App\Modules\Chat\Services\IntentParser;
use App\Modules\Chat\Services\JobPostChatResponder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JobPostChatResponderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! \Illuminate\Support\Facades\Schema::hasTable('job_posts')) {
            $this->markTestSkipped('job_posts table is not available in this schema.');
        }

        DB::table('job_posts')->insert([
            [
                'external_id' => 'jp-1',
                'source' => 'jobvision',
                'title' => 'Backend Laravel Developer',
                'company' => 'Acme',
                'location' => 'Tehran',
                'description' => 'Build and maintain Laravel APIs and integrations.',
                'skills' => json_encode(['PHP', 'Laravel', 'PostgreSQL']),
                'experience_years' => 3,
                'employment_type' => 'full-time',
                'status' => 'active',
                'published_at' => now()->subDays(2),
                'acl_roles' => json_encode(['admin']),
                'created_at' => now()->subDays(2),
                'updated_at' => now()->subDay(),
                'payload' => json_encode(['source' => 'test']),
                'content_hash' => 'hash-a',
                'application_count' => 7,
            ],
            [
                'external_id' => 'jp-2',
                'source' => 'jobvision',
                'title' => 'Frontend React Developer',
                'company' => 'Beta',
                'location' => 'Isfahan',
                'description' => 'Develop React interfaces for internal dashboards.',
                'skills' => json_encode(['React', 'TypeScript']),
                'experience_years' => 2,
                'employment_type' => 'contract',
                'status' => 'closed',
                'published_at' => now()->subDays(10),
                'acl_roles' => json_encode(['admin']),
                'created_at' => now()->subDays(10),
                'updated_at' => now()->subDays(3),
                'payload' => json_encode(['source' => 'test']),
                'content_hash' => 'hash-b',
                'application_count' => 12,
            ],
        ]);
    }

    public function test_intent_parser_detects_job_description_and_count_intents(): void
    {
        $parser = new IntentParser();

        $this->assertSame('job_description', $parser->classify([['role' => 'user', 'content' => 'توضیحات شغل Backend Laravel Developer چیست؟']])['intent']);
        $this->assertSame('job_count', $parser->classify([['role' => 'user', 'content' => 'چند شغل فعال داریم؟']])['intent']);
        $this->assertSame('job_application_count', $parser->classify([['role' => 'user', 'content' => 'how many applications for Backend Laravel Developer?']])['intent']);
        $this->assertSame('job_title_search', $parser->classify([['role' => 'user', 'content' => 'search job title Laravel']])['intent']);
    }

    public function test_responder_returns_database_backed_job_description(): void
    {
        $parser = new IntentParser();
        $messages = [['role' => 'user', 'content' => 'توضیحات شغل "Backend Laravel Developer" چیست؟']];
        $intent = $parser->classify($messages);

        $responder = new JobPostChatResponder();
        $result = $responder->respond($intent, $messages);

        $this->assertTrue($result['matched'] ?? false);
        $this->assertStringContainsString('Backend Laravel Developer', $result['answer'] ?? '');
        $this->assertStringContainsString('Build and maintain Laravel APIs and integrations.', $result['answer'] ?? '');
        $this->assertStringContainsString('job_posts', $result['answer'] ?? '');
    }

    public function test_responder_returns_counts_and_application_counts_from_schema(): void
    {
        $parser = new IntentParser();
        $responder = new JobPostChatResponder();

        $countIntent = $parser->classify([['role' => 'user', 'content' => 'چند شغل داریم؟']]);
        $count = $responder->respond($countIntent, [['role' => 'user', 'content' => 'چند شغل داریم؟']]);
        $this->assertTrue($count['matched'] ?? false);
        $this->assertStringContainsString('تعداد کل آگهی‌ها: 2', $count['answer'] ?? '');

        $appIntent = $parser->classify([['role' => 'user', 'content' => 'تعداد متقاضی‌های Backend Laravel Developer چقدر است؟']]);
        $apps = $responder->respond($appIntent, [['role' => 'user', 'content' => 'تعداد متقاضی‌های Backend Laravel Developer چقدر است؟']]);
        $this->assertTrue($apps['matched'] ?? false);
        $this->assertStringContainsString('Backend Laravel Developer', $apps['answer'] ?? '');
        $this->assertStringContainsString('7', $apps['answer'] ?? '');
    }

    public function test_responder_reports_history_limitations_when_schema_has_no_history_table(): void
    {
        $parser = new IntentParser();
        $messages = [['role' => 'user', 'content' => 'تاریخچه تغییرات آگهی Backend Laravel Developer چیست؟']];
        $intent = $parser->classify($messages);

        $responder = new JobPostChatResponder();
        $result = $responder->respond($intent, $messages);

        $this->assertTrue($result['matched'] ?? false);
        $this->assertStringContainsString('Backend Laravel Developer', $result['answer'] ?? '');
        $this->assertTrue(
            str_contains($result['answer'] ?? '', 'تاریخچه') || str_contains($result['answer'] ?? '', 'آخرین'),
            'Expected history/latest-state explanation in response'
        );
    }
}
