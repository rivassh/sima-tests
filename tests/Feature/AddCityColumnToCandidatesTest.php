<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Add City Column to Candidates Table Feature Tests (TASK-200)
 *
 * Verifies that the `city` column (string, nullable, indexed) exists on the
 * `candidates` table per the extensible tool pipeline plan.
 */
class AddCityColumnToCandidatesTest extends TestCase
{
    public function test_candidates_table_has_city_column(): void
    {
        $this->assertTrue(
            Schema::hasColumn('candidates', 'city'),
            'candidates table should have a city column'
        );
    }

    public function test_candidates_city_column_is_nullable(): void
    {
        $columns = \Illuminate\Support\Facades\DB::select('PRAGMA table_info(candidates)');

        $cityColumn = null;
        foreach ($columns as $column) {
            if ($column->name === 'city') {
                $cityColumn = $column;
                break;
            }
        }

        $this->assertNotNull($cityColumn, 'city column should exist on candidates table');
        // In SQLite PRAGMA, "notnull" = 1 means NOT NULL, 0 means nullable
        $this->assertSame(0, $cityColumn->notnull, 'city column should be nullable');
    }

    public function test_candidates_city_column_has_index(): void
    {
        $indexes = \Illuminate\Support\Facades\DB::select('PRAGMA index_list(candidates)');

        $hasCityIndex = false;
        foreach ($indexes as $index) {
            $indexName = $index->name;
            $indexInfo = \Illuminate\Support\Facades\DB::select("PRAGMA index_info({$indexName})");
            foreach ($indexInfo as $col) {
                if ($col->name === 'city') {
                    $hasCityIndex = true;
                    break 2;
                }
            }
        }

        $this->assertTrue($hasCityIndex, 'candidates table should have an index on the city column');
    }
}
