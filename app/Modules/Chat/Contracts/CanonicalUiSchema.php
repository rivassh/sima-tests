<?php

namespace App\Modules\Chat\Contracts;

/**
 * Canonical UI schema (task-wbs-040).
 *
 * Envelope returned by render_dynamic_ui:
 * {
 *   "schema_version": "1.0",
 *   "type": "table|card|form|chart|layout",
 *   "props": {"component": string, "title": string, "fields": array, "action": string?},
 *   "children": [ <canonical node>, ... ],
 *   "actions": [ {"name": string, "target": string?}, ... ],
 *   "data": mixed
 * }
 * Legacy flat keys (component/title/fields/data/action) are preserved
 * alongside for existing frontend consumers.
 */
final class CanonicalUiSchema
{
    public const VERSION = '1.0';

    /** @var array<int,string> */
    public const TYPES = ['table', 'card', 'form', 'chart', 'layout'];

    /**
     * @param  array<string,mixed>  $toolPayload  legacy render_dynamic_ui payload
     * @param  array<int,mixed>  $children
     * @param  array<int,mixed>  $actions
     * @return array<string,mixed>
     */
    public static function build(array $toolPayload, array $children = [], array $actions = []): array
    {
        $component = (string) ($toolPayload['component'] ?? 'card');

        $props = [
            'component' => $component,
            'title' => trim((string) ($toolPayload['title'] ?? '')) !== '' ? (string) $toolPayload['title'] : 'Result',
        ];
        if (isset($toolPayload['fields'])) {
            $props['fields'] = $toolPayload['fields'];
        }
        if (isset($toolPayload['action'])) {
            $props['action'] = $toolPayload['action'];
        }

        return [
            'schema_version' => self::VERSION,
            'type' => in_array($component, self::TYPES, true) ? $component : 'card',
            'props' => $props,
            'children' => array_values($children),
            'actions' => array_values($actions),
            'data' => $toolPayload['data'] ?? null,
        ];
    }

    /**
     * @param  array<string,mixed>  $node
     * @return array<int,string>
     */
    public static function validate(array $node, int $depth = 0): array
    {
        $errors = [];

        if (($node['schema_version'] ?? null) !== self::VERSION) {
            $errors[] = 'schema_version must be "'.self::VERSION.'"';
        }
        $type = $node['type'] ?? null;
        if (! is_string($type) || ! in_array($type, self::TYPES, true)) {
            $errors[] = 'type must be one of: '.implode(', ', self::TYPES);
        }
        $props = $node['props'] ?? null;
        if (! is_array($props)) {
            $errors[] = 'props is required and must be an object';
        } else {
            $title = $props['title'] ?? null;
            if (! is_string($title) || trim($title) === '') {
                $errors[] = 'props.title is required and must be a non-empty string';
            }
            if (isset($props['action']) && self::isDangerousUrl($props['action'])) {
                $errors[] = 'props.action must not use a dangerous URL scheme (javascript:, data:, vbscript:)';
            }
        }
        foreach (['children', 'actions'] as $key) {
            if (! array_key_exists($key, $node) || ! is_array($node[$key])) {
                $errors[] = $key.' is required and must be an array';
            }
        }
        if (! array_key_exists('data', $node)) {
            $errors[] = 'data is required';
        }
        if ($depth > 3) {
            $errors[] = 'children nesting exceeds max depth 3';

            return $errors;
        }
        if (is_array($node['children'] ?? null)) {
            foreach ($node['children'] as $i => $child) {
                if (! is_array($child)) {
                    $errors[] = "children[$i] must be an object";

                    continue;
                }
                foreach (self::validate($child, $depth + 1) as $error) {
                    $errors[] = "children[$i]: $error";
                }
            }
        }
        if (is_array($node['actions'] ?? null)) {
            foreach ($node['actions'] as $i => $action) {
                if (! is_array($action) || ! is_string($action['name'] ?? null) || $action['name'] === '') {
                    $errors[] = "actions[$i].name is required";
                }
                if (is_array($action) && isset($action['target']) && self::isDangerousUrl($action['target'])) {
                    $errors[] = "actions[$i].target must not use a dangerous URL scheme (javascript:, data:, vbscript:)";
                }
            }
        }

        return $errors;
    }

    /**
     * True when a widget action/target URL uses a script-bearing scheme.
     * Browsers strip tabs/newlines/CRs and leading C0 controls before
     * resolving the scheme, so detection removes them anywhere in the
     * value (fail-closed: such a value is never rendered as a link).
     *
     * @param  mixed  $value
     */
    private static function isDangerousUrl(mixed $value): bool
    {
        if (! is_string($value) || trim($value) === '') {
            return false;
        }

        $normalized = strtolower((string) preg_replace('/[\x00-\x20]/', '', $value));

        foreach (['javascript:', 'data:', 'vbscript:'] as $scheme) {
            if (str_starts_with($normalized, $scheme)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string,mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'required' => ['schema_version', 'type', 'props', 'children', 'actions', 'data'],
            'properties' => [
                'schema_version' => ['const' => self::VERSION],
                'type' => ['enum' => self::TYPES],
                'props' => [
                    'type' => 'object',
                    'required' => ['title'],
                    'properties' => [
                        'component' => ['type' => 'string'],
                        'title' => ['type' => 'string', 'minLength' => 1],
                        'fields' => ['type' => 'array'],
                        'action' => ['type' => 'string'],
                    ],
                ],
                'children' => ['type' => 'array'],
                'actions' => ['type' => 'array'],
                'data' => [],
            ],
        ];
    }
}
