<?php

namespace App\Modules\Chat\Contracts;

/**
 * Structured response contract (task-wbs-010).
 *
 * Canonical shape returned alongside the legacy `final_answer` markdown:
 *
 * {
 *   "summary": string,                       // required, non-empty executive summary
 *   "sections": [                            // required, may be empty only if summary covers all
 *     {"title": string, "content": string, "items": string[]}
 *   ],
 *   "sources": [...],                        // optional, passed through from final_answer tool
 *   "links":   [...]                         // optional, passed through from final_answer tool
 * }
 */
final class StructuredResponse
{
    /**
     * Build a structured payload from final_answer markdown.
     * Sections are split on `##` headings; text before the first heading
     * (or the first paragraph) becomes the summary when none is given.
     *
     * @param  array<int,mixed>  $sources
     * @param  array<int,mixed>  $links
     * @return array{summary:string,sections:array<int,array{title:string,content:string,items:array<int,string>}>,sources:array<int,mixed>,links:array<int,mixed>}
     */
    public static function fromFinalAnswer(string $markdown, array $sources = [], array $links = [], ?string $summary = null, ?array $sections = null): array
    {
        if ($sections === null) {
            $sections = self::splitSections($markdown);
        } else {
            $sections = self::normalizeSections($sections);
        }

        if ($summary === null || trim($summary) === '') {
            $summary = self::deriveSummary($markdown);
        }

        return [
            'summary' => trim($summary),
            'sections' => array_values($sections),
            'sources' => array_values($sources),
            'links' => array_values($links),
        ];
    }

    /**
     * Validate a payload against the contract.
     *
     * @param  array<string,mixed>  $payload
     * @return array<int,string> error messages; empty when valid
     */
    public static function validate(array $payload): array
    {
        $errors = [];

        $summary = $payload['summary'] ?? null;
        if (! is_string($summary) || trim($summary) === '') {
            $errors[] = 'summary is required and must be a non-empty string';
        }

        $sections = $payload['sections'] ?? null;
        if (! is_array($sections)) {
            $errors[] = 'sections is required and must be an array';
            $sections = [];
        }

        foreach ($sections as $i => $section) {
            if (! is_array($section)) {
                $errors[] = "sections[$i] must be an object";

                continue;
            }
            $title = $section['title'] ?? null;
            if (! is_string($title) || trim($title) === '') {
                $errors[] = "sections[$i].title is required and must be a non-empty string";
            }
            $content = $section['content'] ?? null;
            $items = $section['items'] ?? null;
            $hasContent = is_string($content) && trim($content) !== '';
            $hasItems = is_array($items) && $items !== [];
            if (! $hasContent && ! $hasItems) {
                $errors[] = "sections[$i] must have non-empty content or at least one item";
            }
            if ($items !== null && ! is_array($items)) {
                $errors[] = "sections[$i].items must be an array";
            }
            if (is_array($items)) {
                foreach ($items as $j => $item) {
                    if (! is_string($item)) {
                        $errors[] = "sections[$i].items[$j] must be a string";
                    }
                }
            }
        }

        return $errors;
    }

    public static function isValid(array $payload): bool
    {
        return self::validate($payload) === [];
    }

    /**
     * JSON-Schema-style description of the contract (also in
     * docs/chat/structured-response.schema.json).
     *
     * @return array<string,mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'required' => ['summary', 'sections'],
            'properties' => [
                'summary' => ['type' => 'string', 'minLength' => 1],
                'sections' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'required' => ['title'],
                        'properties' => [
                            'title' => ['type' => 'string', 'minLength' => 1],
                            'content' => ['type' => 'string'],
                            'items' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ],
                    ],
                ],
                'sources' => ['type' => 'array'],
                'links' => ['type' => 'array'],
            ],
        ];
    }

    /**
     * @return array<int,array{title:string,content:string,items:array<int,string>}>
     */
    private static function splitSections(string $markdown): array
    {
        $parts = preg_split('/^##\s+(.+)$/m', $markdown, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false || count($parts) < 3) {
            return [];
        }

        $sections = [];
        for ($i = 1; $i < count($parts); $i += 2) {
            $title = trim($parts[$i]);
            $body = trim($parts[$i + 1] ?? '');
            $sections[] = [
                'title' => $title,
                'content' => $body,
                'items' => self::listItems($body),
            ];
        }

        return $sections;
    }

    private static function deriveSummary(string $markdown): string
    {
        $withoutHeadings = preg_replace('/^#{1,6}\s+.*$/m', '', $markdown) ?? $markdown;
        $paragraphs = preg_split("/\n\s*\n/", trim($withoutHeadings)) ?: [];
        foreach ($paragraphs as $paragraph) {
            $firstLine = explode("\n", trim($paragraph))[0] ?? '';
            $line = trim(preg_replace('/^\s*[-*•]\s+/', '', $firstLine) ?? $firstLine);
            if ($line !== '') {
                return mb_strlen($line) > 300 ? mb_substr($line, 0, 297).'...' : $line;
            }
        }

        return '';
    }

    /**
     * Normalize caller-supplied sections to the canonical
     * {title, content, items} shape promised by the contract.
     *
     * @param  array<int,mixed>  $sections
     * @return array<int,array{title:string,content:string,items:array<int,string>}>
     */
    private static function normalizeSections(array $sections): array
    {
        $normalized = [];
        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }
            $title = $section['title'] ?? '';
            $content = $section['content'] ?? '';
            $items = $section['items'] ?? [];
            $normalized[] = [
                'title' => is_scalar($title) ? (string) $title : '',
                'content' => is_scalar($content) ? (string) $content : '',
                'items' => is_array($items)
                    ? array_values(array_map(
                        static fn ($item): string => (string) $item,
                        array_filter($items, static fn ($item): bool => is_scalar($item))
                    ))
                    : [],
            ];
        }

        return $normalized;
    }

    /**
     * @return array<int,string>
     */
    private static function listItems(string $body): array
    {
        $items = [];
        foreach (explode("\n", $body) as $line) {
            if (preg_match('/^\s*[-*]\s+(.+)$/', $line, $m)) {
                $items[] = trim($m[1]);
            }
        }

        return $items;
    }
}
