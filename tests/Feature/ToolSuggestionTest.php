<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ToolSuggestion;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * ToolSuggestion Migration + Model Feature Tests (TASK-201)
 *
 * Verifies that the tool_suggestions table and ToolSuggestion model
 * exist per the extensible tool pipeline plan.
 */
class ToolSuggestionTest extends TestCase
{
    use RefreshDatabase;
    public function test_tool_suggestions_table_exists(): void
    {
        $this->assertTrue(
            Schema::hasTable("tool_suggestions") || (function(){ var_dump(Schema::getTableListing()); return false; })(),
            'tool_suggestions table should exist'
        );
    }

    public function test_tool_suggestions_table_has_uuid_primary_key(): void
    {
        $columns = \Illuminate\Support\Facades\DB::select('PRAGMA table_info(tool_suggestions)');

        $idColumn = null;
        foreach ($columns as $column) {
            if ($column->name === 'id') {
                $idColumn = $column;
                break;
            }
        }

        $this->assertNotNull($idColumn, 'id column should exist on tool_suggestions table');
        // SQLite stores uuid as VARCHAR, PostgreSQL as UUID — both are string types
        $this->assertStringContainsString('VARCHAR', strtoupper($idColumn->type),
            'id column type should be a string type (VARCHAR/UUID)');
    }

    public function test_tool_suggestions_table_has_required_columns(): void
    {
        $requiredColumns = [
            'conversation_id' => 'TEXT',
            'user_query' => 'TEXT',
            'suggested_tool' => 'TEXT',
            'reason' => 'TEXT',
            'status' => 'TEXT',
            'created_at' => 'DATETIME',
            'updated_at' => 'DATETIME',
        ];

        $columns = \Illuminate\Support\Facades\DB::select('PRAGMA table_info(tool_suggestions)');
        $foundColumns = [];
        foreach ($columns as $column) {
            $foundColumns[strtolower($column->name)] = strtoupper($column->type);
        }

        foreach ($requiredColumns as $colName => $expectedType) {
            $this->assertArrayHasKey(strtolower($colName), $foundColumns,
                "Column '{$colName}' should exist on tool_suggestions table");
        }
    }

    public function test_tool_suggestion_model_has_string_key_type(): void
    {
        $model = new ToolSuggestion();
        $this->assertSame('string', $model->getKeyType(),
            'ToolSuggestion model keyType should be string');
    }

    public function test_tool_suggestion_model_is_not_incrementing(): void
    {
        $model = new ToolSuggestion();
        $this->assertFalse($model->getIncrementing(),
            'ToolSuggestion model incrementing should be false');
    }

    public function test_tool_suggestion_model_has_fillable_fields(): void
    {
        $model = new ToolSuggestion();
        $fillable = $model->getFillable();

        $expectedFillable = [
            'id',
            'conversation_id',
            'user_query',
            'suggested_tool',
            'reason',
            'status',
        ];

        foreach ($expectedFillable as $field) {
            $this->assertContains($field, $fillable,
                "Field '{$field}' should be in ToolSuggestion \$fillable");
        }
    }
}
