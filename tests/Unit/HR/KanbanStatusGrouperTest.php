<?php

declare(strict_types=1);

namespace Tests\Unit\HR;

use App\Modules\HR\Services\KanbanStatusGrouper;
use PHPUnit\Framework\TestCase;

/**
 * Unit coverage for the kanban status grouping contract shared by the
 * search API and the Vue board.
 */
class KanbanStatusGrouperTest extends TestCase
{
    private KanbanStatusGrouper $grouper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->grouper = new KanbanStatusGrouper();
    }

    public function test_it_groups_candidates_by_status(): void
    {
        $grouped = $this->grouper->group([
            ['id' => 'a', 'status' => 'applied'],
            ['id' => 'b', 'status' => 'shortlisted'],
            ['id' => 'c', 'status' => 'shortlisted'],
        ]);

        $this->assertCount(1, $grouped['applied']);
        $this->assertCount(2, $grouped['shortlisted']);
        $this->assertSame('a', $grouped['applied'][0]['id']);
    }

    public function test_it_always_returns_the_five_canonical_columns_in_order(): void
    {
        $grouped = $this->grouper->group([]);

        $this->assertSame(
            ['applied', 'reviewed', 'shortlisted', 'rejected', 'hired'],
            array_keys($grouped)
        );
    }

    public function test_null_or_empty_status_is_treated_as_applied(): void
    {
        $grouped = $this->grouper->group([
            ['id' => 'a', 'status' => null],
            ['id' => 'b'],
            ['id' => 'c', 'status' => ''],
        ]);

        $this->assertCount(3, $grouped['applied']);
    }

    public function test_archived_candidates_are_excluded(): void
    {
        $grouped = $this->grouper->group([
            ['id' => 'a', 'status' => 'archived'],
            ['id' => 'b', 'status' => 'applied'],
        ]);

        $this->assertCount(1, $grouped['applied']);
        $this->assertArrayNotHasKey('archived', $grouped);
    }

    public function test_unknown_statuses_are_appended_as_extra_columns(): void
    {
        $grouped = $this->grouper->group([
            ['id' => 'a', 'status' => 'on_hold'],
        ]);

        $this->assertArrayHasKey('on_hold', $grouped);
        $this->assertCount(1, $grouped['on_hold']);
    }
}