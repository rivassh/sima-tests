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
        ->expectsOutputToContain("Topic 'engineering' created.")
        ->expectsOutputToContain("'engineering' => [")
        ->assertExitCode(0);

    $row = DB::table('topics')->where('slug', 'engineering')->first();

    expect($row->slug)->toBe('engineering');
    expect($row->label)->toBe('Engineering');
    expect($row->description)->toBe('Engineering standards and guidelines');
    expect($row->icon)->toBe('gear');
    expect((bool) $row->enabled)->toBeTrue();
    expect($row->sort_order)->toBe(2);
    expect($row->default_collection)->toBe('jobvision-chat');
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
        ->assertExitCode(0);

    expect(DB::table('topics')->where('slug', 'engineering-topic')->value('label'))->toBe('Engineering Topic');
});

it('rejects a slug that already exists in config', function () {
    $this->artisan('topics:create recruitment')
        ->expectsOutputToContain('already exists in config')
        ->assertExitCode(1);

    expect(DB::table('topics')->where('slug', 'recruitment')->exists())->toBeFalse();
});

it('updates an existing topic when run again with the same slug', function () {
    DB::table('topics')->insert([
        'slug' => 'revisit',
        'label' => 'Old Label',
        'enabled' => false,
        'sort_order' => 1,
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
