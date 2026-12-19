<?php

namespace App\Modules\Chat\Tools;

use App\Models\Candidate;
use App\Modules\Chat\Contracts\CanonicalUiSchema;
use App\Modules\Chat\Contracts\ToolInterface;

/**
 * Executes the `render_dynamic_ui` tool.
 *
 * The LLM asks for a UI block describing what the client should display
 * (a table of matching candidates, a job-post card, a screening form, …).
 * The tool resolves the referenced domain data from the database and returns
 * a self-contained JSON payload the frontend can render directly.
 */
class RenderDynamicUiTool implements ToolInterface
{
    use ToolTrait;

    public function name(): string
    {
        return 'render_dynamic_ui';
    }

    public function isWrite(): bool
    {
        return false;
    }

    public function domain(): string
    {
        return 'ui';
    }

    /**
     * The OpenAI function-tool definition for this tool.
     *
     * @return array<string,mixed>
     */
    public function definition(): array
    {
        return [
            'description' => 'Render a dynamic UI block for the client. Returns a JSON object describing a UI component the frontend should display, together with the resolved data rows.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'component' => [
                        'type' => 'string',
                        'description' => 'UI component type (e.g. "table", "card", "form", "chart").',
                    ],
                    'title' => [
                        'type' => 'string',
                        'description' => 'Human-readable heading for the block.',
                    ],
                    'fields' => [
                        'type' => 'array',
                        'description' => 'List of field definitions for a form, or the columns of a table.',
                    ],
                    'data' => [
                        'type' => 'array',
                        'description' => 'The data payload to render. For a table of candidates, use rows of {candidate_id}.',
                    ],
                    'action' => [
                        'type' => 'string',
                        'description' => 'Optional action to bind (e.g. an API path).',
                    ],
                ],
                'required' => ['component', 'title'],
            ],
        ];
    }

    /**
     * Execute the tool.
     *
     * @param  array<string,mixed>  $arguments  Decoded tool-call arguments.
     * @return array<string,mixed>
     */
    public function __invoke(array $arguments): array
    {
        $component = (string) ($arguments['component'] ?? 'card');
        $title = (string) ($arguments['title'] ?? 'Result');

        $payload = [
            'component' => $component,
            'title' => $title,
        ];

        if (isset($arguments['action'])) {
            $payload['action'] = (string) $arguments['action'];
        }

        if (isset($arguments['fields']) && is_array($arguments['fields'])) {
            $payload['fields'] = $arguments['fields'];
        }

        $data = $arguments['data'] ?? null;

        if ($component === 'table' && is_array($data)) {
            $payload['data'] = $this->resolveRows($data);
        } else {
            $payload['data'] = $data;
        }

        // Canonical envelope (task-wbs-040); legacy flat keys preserved above.
        $payload['canonical'] = CanonicalUiSchema::build($payload);

        return $payload;
    }

    /**
     * Resolve candidate rows referenced by id, so the payload carries the
     * real names and scores rather than opaque identifiers.
     *
     * @param  array<int,mixed>  $data
     * @return array<int,mixed>
     */
    protected function resolveRows(array $data): array
    {
        $ids = [];
        $rows = [];

        foreach ($data as $row) {
            if (is_array($row) && isset($row['candidate_id'])) {
                $ids[] = (string) $row['candidate_id'];
                $rows[] = $row;
            } else {
                $rows[] = $row;
            }
        }

        if ($ids === []) {
            return $rows;
        }

        $candidates = Candidate::whereIn('id', $ids)->get()->keyBy('id');

        foreach ($rows as $index => $row) {
            if (! is_array($row) || ! isset($row['candidate_id'])) {
                continue;
            }

            $candidate = $candidates->get((string) $row['candidate_id']);

            if (! $candidate) {
                continue;
            }

            $rows[$index] = array_merge($row, [
                'name' => 'نام کارجو در داده‌ها موجود نیست',
                'skills' => $candidate->skills,
            ]);
        }

        return $rows;
    }
}
