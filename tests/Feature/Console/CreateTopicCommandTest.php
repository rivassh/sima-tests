<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CreateTopicCommandTest extends TestCase
{
    public function testCreatesNewTopicAndStoresInDatabase(): void
    {
        $this->artisan('topics:create', ['slug' => 'engineering'])
            ->expectsQuestion('Label', 'Engineering')
            ->expectsQuestion('Description', 'Engineering standards and guidelines')
            ->expectsQuestion('Icon', 'gear')
            ->expectsConfirmation('Enabled?', 'yes')
            ->expectsQuestion('Sort order', '2')
            ->expectsChoice('Default collection', 'jobvision-chat', array_keys(config('collections')))
            ->expectsQuestion('Collections', ['candidates'])
            ->expectsQuestion('Allowed tools (comma-separated)', 'retrieve_context, vector_search')
            ->expectsQuestion('Examples (comma-separated)', 'how do I build this?, coding standards')
            ->expectsQuestion('Prompt base slug', 'base.persona')
            ->expectsQuestion('Prompt classifier slug', 'classifier.intent')
            ->expectsOutputToContain("Topic 'engineering' created.")
            ->expectsOutputToContain('Stored in the topics table.')
            ->assertExitCode(0);

        $row = DB::table('topics')->where('slug', 'engineering')->first();

        $this->assertEquals('engineering', $row->slug);
        $this->assertEquals('Engineering', $row->label);
        $this->assertEquals('Engineering standards and guidelines', $row->description);
        $this->assertEquals('gear', $row->icon);
        $this->assertTrue((bool) $row->enabled);
        $this->assertEquals(2, $row->sort_order);
        $this->assertEquals('jobvision-chat', $row->default_collection);
        $this->assertEquals('["candidates"]', $row->collections);
        $this->assertEquals('["retrieve_context","vector_search"]', $row->allowed_tools);
        $this->assertEquals('["how do I build this?","coding standards"]', $row->examples);
        $this->assertEquals('base.persona', $row->prompt_base_slug);
        $this->assertEquals('classifier.intent', $row->prompt_classifier_slug);
    }

    public function testUsesSlugArgumentAndSkipsSlugPrompt(): void
    {
        $this->artisan('topics:create', ['slug' => 'Engineering-Topic'])
            ->expectsQuestion('Label', 'Engineering Topic')
            ->expectsQuestion('Description', '')
            ->expectsQuestion('Icon', '')
            ->expectsConfirmation('Enabled?', 'yes')
            ->expectsQuestion('Sort order', '1')
            ->expectsChoice('Default collection', 'hr-policies', array_keys(config('collections')))
            ->expectsQuestion('Collections', [])
            ->expectsQuestion('Allowed tools (comma-separated)', '')
            ->expectsQuestion('Examples (comma-separated)', '')
            ->expectsQuestion('Prompt base slug', 'base.persona')
            ->expectsQuestion('Prompt classifier slug', 'classifier.intent')
            ->assertExitCode(0);

        $this->assertEquals('Engineering Topic', DB::table('topics')->where('slug', 'engineering-topic')->value('label'));
    }

    public function testUpdatesExistingTopicWhenRunAgainWithSameSlug(): void
    {
        DB::table('topics')->insert([
            'slug' => 'revisit',
            'label' => 'Old Label',
            'enabled' => false,
            'sort_order' => 1,
            'default_collection' => 'org-docs',
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $this->artisan('topics:create', ['slug' => 'revisit'])
            ->expectsQuestion('Label', 'Revisited Topic')
            ->expectsQuestion('Description', '')
            ->expectsQuestion('Icon', '')
            ->expectsConfirmation('Enabled?', 'yes')
            ->expectsQuestion('Sort order', '5')
            ->expectsChoice('Default collection', 'org-docs', array_keys(config('collections')))
            ->expectsQuestion('Collections', [])
            ->expectsQuestion('Allowed tools (comma-separated)', '')
            ->expectsQuestion('Examples (comma-separated)', '')
            ->expectsQuestion('Prompt base slug', 'base.persona')
            ->expectsQuestion('Prompt classifier slug', 'classifier.intent')
            ->expectsOutputToContain("Topic 'revisit' updated.")
            ->assertExitCode(0);

        $this->assertEquals('Revisited Topic', DB::table('topics')->where('slug', 'revisit')->value('label'));
        $this->assertTrue((bool) DB::table('topics')->where('slug', 'revisit')->value('enabled'));
    }

    public function testRejectsEmptyLabel(): void
    {
        $this->artisan('topics:create', ['slug' => 'new-topic'])
            ->expectsQuestion('Label', '')
            ->expectsOutputToContain('Label is required')
            ->assertExitCode(1);

        $this->assertFalse(DB::table('topics')->where('slug', 'new-topic')->exists());
    }

    public function testAllowsCreatingTopicWithSameSlugAsConfigTopic(): void
    {
        $this->artisan('topics:create', ['slug' => 'recruitment'])
            ->expectsQuestion('Label', 'Recruitment DB')
            ->expectsQuestion('Description', '')
            ->expectsQuestion('Icon', '')
            ->expectsConfirmation('Enabled?', 'yes')
            ->expectsQuestion('Sort order', '1')
            ->expectsChoice('Default collection', 'jobvision-chat', array_keys(config('collections')))
            ->expectsQuestion('Collections', [])
            ->expectsQuestion('Allowed tools (comma-separated)', '')
            ->expectsQuestion('Examples (comma-separated)', '')
            ->expectsQuestion('Prompt base slug', 'base.persona')
            ->expectsQuestion('Prompt classifier slug', 'classifier.intent')
            ->expectsOutputToContain("Topic 'recruitment' created.")
            ->assertExitCode(0);

        $this->assertEquals('Recruitment DB', DB::table('topics')->where('slug', 'recruitment')->value('label'));
    }
}
