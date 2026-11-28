<?php

namespace App\Modules\Chat\Services;

use Illuminate\Support\Facades\DB;

class ToolSuggestionAnalyzer
{
    /**
     * Aggregate tool suggestions by suggested_tool with frequency counts
     * and sample queries.
     */
    public function analyze(): array
    {
        $counts = DB::table('tool_suggestions')
            ->select('suggested_tool', DB::raw('COUNT(*) as aggregate_count'))
            ->groupBy('suggested_tool')
            ->orderByDesc('aggregate_count')
            ->get();

        $grouped = [];

        foreach ($counts as $row) {
            $sampleQueries = DB::table('tool_suggestions')
                ->where('suggested_tool', $row->suggested_tool)
                ->orderBy('created_at')
                ->limit(5)
                ->pluck('user_query')
                ->all();

            $grouped[] = [
                'suggested_tool' => $row->suggested_tool,
                'count' => (int) $row->aggregate_count,
                'sample_queries' => $sampleQueries,
            ];
        }

        return $grouped;
    }
}
