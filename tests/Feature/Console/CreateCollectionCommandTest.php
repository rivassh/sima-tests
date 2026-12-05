<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CreateCollectionCommandTest extends TestCase
{
    public function testCreatesNewTableBackedCollection(): void
    {
        $this->artisan('collections:create', ['name' => 'test-engineering-docs'])
            ->expectsQuestion('Label', 'Engineering Docs')
            ->expectsQuestion('Description', 'Engineering documentation')
            ->expectsChoice('Source type', 'table', ['table', 'files'])
            ->expectsQuestion('Source table', 'users')
            ->expectsQuestion('Text columns (comma-separated)', 'name, email')
            ->expectsQuestion('Display columns (comma-separated)', 'name, email')
            ->expectsQuestion('Label column', 'name')
            ->expectsQuestion('Doc type', 'document')
            ->expectsConfirmation('Enabled?', 'yes')
            ->expectsConfirmation('Write to config/collections.php?', 'yes')
            ->expectsOutputToContain("Collection 'test-engineering-docs' created.")
            ->assertExitCode(0);

        $row = DB::table('collections')->where('name', 'test-engineering-docs')->first();

        $this->assertEquals('Engineering Docs', $row->label);
        $this->assertEquals('Engineering documentation', $row->description);
        $this->assertEquals('table', $row->source_type);
        $this->assertEquals('users', $row->source_table);
        $this->assertNull($row->source_dir);
        $this->assertEquals('["name","email"]', $row->text_columns);
        $this->assertEquals('["name","email"]', $row->display_columns);
        $this->assertEquals('name', $row->label_column);
        $this->assertEquals('document', $row->doc_type);
        $this->assertTrue((bool) $row->enabled);
    }

    public function testUsesNameArgumentAndSkipsNamePrompt(): void
    {
        $this->artisan('collections:create', ['name' => 'Test-My-Docs'])
            ->expectsQuestion('Label', 'My Docs')
            ->expectsQuestion('Description', '')
            ->expectsChoice('Source type', 'table', ['table', 'files'])
            ->expectsQuestion('Source table', 'users')
            ->expectsQuestion('Text columns (comma-separated)', 'name')
            ->expectsQuestion('Display columns (comma-separated)', '')
            ->expectsQuestion('Label column', 'id')
            ->expectsQuestion('Doc type', 'document')
            ->expectsConfirmation('Enabled?', 'yes')
            ->expectsConfirmation('Write to config/collections.php?', 'yes')
            ->assertExitCode(0);

        $this->assertTrue(DB::table('collections')->where('name', 'test-my-docs')->exists());
    }

    public function testRejectsNameThatAlreadyExistsInConfig(): void
    {
        $this->artisan('collections:create', ['name' => 'jobvision-chat'])
            ->expectsOutputToContain('already exists in config')
            ->assertExitCode(1);

        $this->assertFalse(DB::table('collections')->where('name', 'jobvision-chat')->exists());
    }

    public function testUpdatesExistingCollectionWhenRunAgainWithSameName(): void
    {
        DB::table('collections')->insert([
            'name' => 'test-revisit',
            'label' => 'Old Label',
            'source_type' => 'table',
            'source_table' => 'users',
            'text_columns' => '["name"]',
            'enabled' => false,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $this->artisan('collections:create', ['name' => 'test-revisit'])
            ->expectsQuestion('Label', 'Revisited Collection')
            ->expectsQuestion('Description', '')
            ->expectsChoice('Source type', 'table', ['table', 'files'])
            ->expectsQuestion('Source table', 'users')
            ->expectsQuestion('Text columns (comma-separated)', 'name')
            ->expectsQuestion('Display columns (comma-separated)', '')
            ->expectsQuestion('Label column', 'name')
            ->expectsQuestion('Doc type', 'document')
            ->expectsConfirmation('Enabled?', 'yes')
            ->expectsConfirmation('Write to config/collections.php?', 'yes')
            ->expectsOutputToContain("Collection 'test-revisit' updated.")
            ->assertExitCode(0);

        $this->assertEquals('Revisited Collection', DB::table('collections')->where('name', 'test-revisit')->value('label'));
        $this->assertTrue((bool) DB::table('collections')->where('name', 'test-revisit')->value('enabled'));
    }

    public function testRejectsEmptyLabel(): void
    {
        $this->artisan('collections:create', ['name' => 'empty-label'])
            ->expectsQuestion('Label', '')
            ->expectsOutputToContain('Label is required')
            ->assertExitCode(1);

        $this->assertFalse(DB::table('collections')->where('name', 'empty-label')->exists());
    }

    public function testRejectsNonExistentSourceTableWhenSourceTypeIsTable(): void
    {
        $this->artisan('collections:create', ['name' => 'bad-table'])
            ->expectsQuestion('Label', 'Bad Table')
            ->expectsQuestion('Description', '')
            ->expectsChoice('Source type', 'table', ['table', 'files'])
            ->expectsQuestion('Source table', 'definitely_not_a_table')
            ->expectsOutputToContain('does not exist')
            ->assertExitCode(1);

        $this->assertFalse(DB::table('collections')->where('name', 'bad-table')->exists());
    }

    public function testCreatesFilesBackedCollectionAndStoresSourceDir(): void
    {
        $this->artisan('collections:create', ['name' => 'test-file-docs'])
            ->expectsQuestion('Label', 'File Docs')
            ->expectsQuestion('Description', 'Docs loaded from files')
            ->expectsChoice('Source type', 'files', ['table', 'files'])
            ->expectsQuestion('Source directory', 'docs/test-file-docs')
            ->expectsQuestion('Text columns (comma-separated)', 'content')
            ->expectsQuestion('Display columns (comma-separated)', '')
            ->expectsQuestion('Label column', 'title')
            ->expectsQuestion('Doc type', 'document')
            ->expectsConfirmation('Enabled?', 'yes')
            ->expectsConfirmation('Write to config/collections.php?', 'yes')
            ->expectsOutputToContain("Collection 'test-file-docs' created.")
            ->assertExitCode(0);

        $row = DB::table('collections')->where('name', 'test-file-docs')->first();

        $this->assertEquals('files', $row->source_type);
        $this->assertEquals('docs/test-file-docs', $row->source_dir);
        $this->assertNull($row->source_table);
        $this->assertEquals('["content"]', $row->text_columns);
    }
}
