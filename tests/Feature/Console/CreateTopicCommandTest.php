<?php

use Illuminate\Support\Facades\DB;

it('creates a new topic and stores it in the database', function () {
    $this->artisan('topics:create engineering')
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

    expect($row->slug)->toBe('engineering');
    expect($row->label)->toBe('Engineering');
    expect($row->description)->toBe('Engineering standards and guidelines');
    expect($row->icon)->toBe('gear');
    expect((bool) $row->enabled)->toBeTrue();
    expect($row->sort_order)->toBe(2);
    expect($row->default_collection)->toBe('jobvision-chat');
    expect($row->collections)->toBe('["candidates"]');
    expect($row->allowed_tools)->toBe('["retrieve_context","vector_search"]');
    expect($row->examples)->toBe('["how do I build this?","coding standards"]');
    expect($row->prompt_base_slug)->toBe('base.persona');
    expect($row->prompt_classifier_slug)->toBe('classifier.intent');
});

it('uses the slug argument and skips the slug prompt', function () {
    $this->artisan('topics:create Engineering-Topic')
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

    expect(DB::table('topics')->where('slug', 'engineering-topic')->value('label'))->toBe('Engineering Topic');
});

it('updates an existing topic when run again with the same slug', function () {
    DB::table('topics')->insert([
        'slug' => 'revisit',
        'label' => 'Old Label',
        'enabled' => false,
        'sort_order' => 1,
        'default_collection' => 'org-docs',
        'created_at' => now()->subDay(),
        'updated_at' => now()->subDay(),
    ]);

    $this->artisan('topics:create revisit')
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

    expect(DB::table('topics')->where('slug', 'revisit')->value('label'))->toBe('Revisited Topic');
    expect((bool) DB::table('topics')->where('slug', 'revisit')->value('enabled'))->toBeTrue();
});

it('rejects an empty label', function () {
    $this->artisan('topics:create new-topic')
        ->expectsQuestion('Label', '')
        ->expectsOutputToContain('Label is required')
        ->assertExitCode(1);

    expect(DB::table('topics')->where('slug', 'new-topic')->exists())->toBeFalse();
});

it('allows creating a topic with the same slug as a config topic', function () {
    $this->artisan('topics:create recruitment')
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

    expect(DB::table('topics')->where('slug', 'recruitment')->value('label'))->toBe('Recruitment DB');
});
