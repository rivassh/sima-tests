<?php

namespace App\Modules\Chat\Tools;

use App\Modules\Chat\Contracts\ToolInterface;

/**
 * SortByTool — ranks/filters a list of items by criterion.
 *
 * Sorts an array of items by a specified criterion field (e.g. relevance_score,
 * proximity). Reports when no data is available.
 * General domain, read-only.
 */
class SortByTool implements ToolInterface
{
    public function name(): string
    {
        return 'sort_by';
    }

    public function description(): string
    {
        return 'Sorts a list of items by a specified criterion field (e.g. relevance_score, proximity). Returns items ranked from highest to lowest. Reports when no data is available.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'items' => [
                    'type' => 'array',
                    'description' => 'List of items to sort.',
                    'items' => ['type' => 'object'],
                ],
                'criterion' => [
                    'type' => 'string',
                    'description' => 'Field name to sort items by (e.g. relevance_score, proximity).',
                ],
            ],
            'required' => ['items', 'criterion'],
        ];
    }

    public function isWrite(): bool
    {
        return false;
    }

    public function domain(): string
    {
        return 'general';
    }

    public function execute(array $arguments): array
    {
        $items = $arguments['items'] ?? [];
        $criterion = $arguments['criterion'] ?? '';

        if (! is_array($items)) {
            $items = [];
        }

        if (trim($criterion) === '') {
            return [
                'sorted' => [],
                'message' => 'No criterion specified for sorting.',
                'source' => 'general',
            ];
        }

        if (empty($items)) {
            return [
                'sorted' => [],
                'message' => 'No data available for sorting.',
                'source' => 'general',
            ];
        }

        usort($items, function ($a, $b) use ($criterion) {
            $valA = is_array($a) ? ($a[$criterion] ?? null) : null;
            $valB = is_array($b) ? ($b[$criterion] ?? null) : null;

            if ($valA === null && $valB === null) {
                return 0;
            }
            if ($valA === null) {
                return 1;
            }
            if ($valB === null) {
                return -1;
            }

            if (is_numeric($valA) && is_numeric($valB)) {
                return (float) $valB <=> (float) $valA;
            }

            return (string) $valB <=> (string) $valA;
        });

        return [
            'sorted' => array_values($items),
            'criterion' => $criterion,
            'count' => count($items),
            'source' => 'general',
        ];
    }
}
