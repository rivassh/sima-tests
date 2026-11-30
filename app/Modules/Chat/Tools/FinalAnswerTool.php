<?php

namespace App\Modules\Chat\Tools;

use App\Modules\Chat\Contracts\ToolInterface;

/**
 * Terminal answer tool for every topic.
 *
 * The model is instructed (via the system prompt `{{response_structure}}`
 * variable) to always call this tool at the end of a tool-calling turn and
 * to structure the final answer as `{ final_answer, sources?, links? }`.
 * Topic tools (e.g. candidates, retrieve_context) run first and their
 * results are appended into `final_answer` before this tool is invoked.
 *
 * This tool is `general` domain so it is always exported regardless of the
 * topic allowlist, and `read` so it never mutates state.
 */
class FinalAnswerTool implements ToolInterface
{
    use ToolTrait;

    public function name(): string
    {
        return 'final_answer';
    }

    public function isWrite(): bool
    {
        return false;
    }

    public function domain(): string
    {
        return 'general';
    }

    /**
     * The OpenAI function-tool definition for this tool.
     *
     * @return array<string,mixed>
     */
    public function definition(): array
    {
        return [
            'description' => 'Produce the final structured answer to the user. Required fields: final_answer (the answer text in markdown). Optional fields: sources (array of source references used), links (array of {url, internal, label} link entries), summary (short answer summary), sections (array of {title, body} detail sections). Must be the last tool called in a turn. All prior topic-tool results are already appended into final_answer by the orchestrator.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'final_answer' => [
                        'type' => 'string',
                        'description' => 'The final answer text in markdown format.',
                    ],
                    'summary' => [
                        'type' => 'string',
                        'description' => 'Short user-facing summary of the answer (under summary_max_chars). Optional; server derives from final_answer when absent.',
                    ],
                    'sections' => [
                        'type' => 'array',
                        'description' => 'Optional detail sections for collapsible readability. Each entry has title (optional) and body (markdown).',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'title' => ['type' => 'string'],
                                'body' => ['type' => 'string'],
                            ],
                            'required' => ['body'],
                        ],
                    ],
                    'sources' => [
                        'type' => 'array',
                        'description' => 'List of source references used to ground the answer.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'collection' => ['type' => 'string'],
                                'title' => ['type' => 'string'],
                                'url' => ['type' => 'string'],
                                'chunks' => ['type' => 'integer'],
                            ],
                        ],
                    ],
                    'links' => [
                        'type' => 'array',
                        'description' => config('chat.generative_ui.enabled', false)
                            ? 'List of links referenced by the answer. Each entry has url (required), internal (boolean), label (string). Internal links are rendered by the generative UI; external links show a warning and open in a new tab.'
                            : 'List of links referenced by the answer. Each entry has url (required), internal (boolean), label (string). Internal links are plain text references; external links open in a new tab.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'url' => ['type' => 'string'],
                                'internal' => ['type' => 'boolean'],
                                'label' => ['type' => 'string'],
                            ],
                            'required' => ['url'],
                        ],
                    ],
                ],
                'required' => ['final_answer'],
            ],
        ];
    }

    /**
     * Execute the tool.
     *
     * @param  array<string,mixed>  $arguments
     * @return array<string,mixed>
     */
    public function __invoke(array $arguments): array
    {
        $finalAnswer = (string) ($arguments['final_answer'] ?? '');
        $summary = (string) ($arguments['summary'] ?? '');
        $sections = $arguments['sections'] ?? [];
        $sources = $arguments['sources'] ?? [];
        $links = $arguments['links'] ?? [];

        if (! is_array($sections)) {
            $sections = [];
        }
        if (! is_array($sources)) {
            $sources = [];
        }
        if (! is_array($links)) {
            $links = [];
        }

        return [
            'success' => true,
            'final_answer' => $finalAnswer,
            'summary' => $summary,
            'sections' => $sections,
            'sources' => $sources,
            'links' => $links,
        ];
    }
}
