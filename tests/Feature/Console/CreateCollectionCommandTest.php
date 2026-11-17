<?php

use Illuminate\Support\Facades\DB;

it('creates a new table-backed collection and stores it in the database', function () {
    $this->artisan('collections:create engineering-docs')
        ->expectsQuestion('Label', 'Engineering Docs')
        ->expectsQuestion('Description', 'Engineering documentation')
        ->expectsChoice('Source type', 'table', ['table', 'files'])
        ->expectsQuestion('Source table', 'users')
        ->expectsQuestion('Text columns (comma-separated)', 'name, email')
        ->expectsQuestion('Display columns (comma-separated)', 'name, email')
        ->expectsQuestion('Label column', 'name')
        ->expectsQuestion('Doc type', 'document')
        ->expectsConfirmation('Enabled?', 'yes')
        ->expectsOutputToContain("Collection 'engineering-docs' created.")
        ->expectsOutputToContain("'engineering-docs' => [")
        ->assertExitCode(0);

    $row = DB::table('collections')->where('name', 'engineering-docs')->first();

    expect($row->label)->toBe('Engineering Docs');
    expect($row->description)->toBe('Engineering documentation');
    expect($row->source_type)->toBe('table');
    expect($row->source_table)->toBe('users');
    expect($row->source_dir)->toBeNull();
    expect($row->text_columns)->toBe('["name","email"]');
    expect($row->display_columns)->toBe('["name","email"]');
    expect($row->label_column)->toBe('name');
    expect($row->doc_type)->toBe('document');
    expect((bool) $row->enabled)->toBeTrue();
});

it('uses the name argument and skips the name prompt', function () {
    $this->artisan('collections:create My-Docs')
        ->expectsQuestion('Label', 'My Docs')
        ->expectsQuestion('Description', '')
        ->expectsChoice('Source type', 'table', ['table', 'files'])
        ->expectsQuestion('Source table', 'users')
        ->expectsQuestion('Text columns (comma-separated)', 'name')
        ->expectsQuestion('Display columns (comma-separated)', '')
        ->expectsQuestion('Label column', 'id')
        ->expectsQuestion('Doc type', 'document')
        ->expectsConfirmation('Enabled?', 'yes')
        ->assertExitCode(0);

    expect(DB::table('collections')->where('name', 'my-docs')->exists())->toBeTrue();
});

it('rejects a name that already exists in config', function () {
    $this->artisan('collections:create jobvision-chat')
        ->expectsOutputToContain('already exists in config')
        ->assertExitCode(1);

    expect(DB::table('collections')->where('name', 'jobvision-chat')->exists())->toBeFalse();
});

it('updates an existing collection when run again with the same name', function () {
    DB::table('collections')->insert([
        'name' => 'revisit',
        'label' => 'Old Label',
        'source_type' => 'table',
        'source_table' => 'users',
        'text_columns' => '["name"]',
        'enabled' => false,
        'created_at' => now()->subDay(),
        'updated_at' => now()->subDay(),
    ]);

    $this->artisan('collections:create revisit')
        ->expectsQuestion('Label', 'Revisited Collection')
        ->expectsQuestion('Description', '')
        ->expectsChoice('Source type', 'table', ['table', 'files'])
        ->expectsQuestion('Source table', 'users')
        ->expectsQuestion('Text columns (comma-separated)', 'name')
        ->expectsQuestion('Display columns (comma-separated)', '')
        ->expectsQuestion('Label column', 'name')
        ->expectsQuestion('Doc type', 'document')
        ->expectsConfirmation('Enabled?', 'yes')
        ->expectsOutputToContain("Collection 'revisit' updated.")
        ->assertExitCode(0);

    expect(DB::table('collections')->where('name', 'revisit')->value('label'))->toBe('Revisited Collection');
    expect((bool) DB::table('collections')->where('name', 'revisit')->value('enabled'))->toBeTrue();
});

it('rejects an empty label', function () {
    $this->artisan('collections:create empty-label')
        ->expectsQuestion('Label', '')
        ->expectsOutputToContain('Label is required')
        ->assertExitCode(1);

    expect(DB::table('collections')->where('name', 'empty-label')->exists())->toBeFalse();
});

it('rejects a non-existent source table when source type is table', function () {
    $this->artisan('collections:create bad-table')
        ->expectsQuestion('Label', 'Bad Table')
        ->expectsQuestion('Description', '')
        ->expectsChoice('Source type', 'table', ['table', 'files'])
        ->expectsQuestion('Source table', 'definitely_not_a_table')
        ->expectsOutputToContain('does not exist')
        ->assertExitCode(1);

    expect(DB::table('collections')->where('name', 'bad-table')->exists())->toBeFalse();
});

it('creates a files-backed collection and stores source_dir', function () {
    $this->artisan('collections:create file-docs')
        ->expectsQuestion('Label', 'File Docs')
        ->expectsQuestion('Description', 'Docs loaded from files')
        ->expectsChoice('Source type', 'files', ['table', 'files'])
        ->expectsQuestion('Source directory', 'docs/file-docs')
        ->expectsQuestion('Text columns (comma-separated)', 'content')
        ->expectsQuestion('Display columns (comma-separated)', '')
        ->expectsQuestion('Label column', 'title')
        ->expectsQuestion('Doc type', 'document')
        ->expectsConfirmation('Enabled?', 'yes')
        ->expectsOutputToContain("Collection 'file-docs' created.")
        ->expectsOutputToContain("'file-docs' => [")
        ->assertExitCode(0);

    $row = DB::table('collections')->where('name', 'file-docs')->first();

    expect($row->source_type)->toBe('files');
    expect($row->source_dir)->toBe('docs/file-docs');
    expect($row->source_table)->toBeNull();
    expect($row->text_columns)->toBe('["content"]');
});
