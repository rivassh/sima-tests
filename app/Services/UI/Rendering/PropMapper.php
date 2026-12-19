<?php

namespace App\Services\UI\Rendering;

use App\Services\UI\Contracts\WidgetInterface;

class PropMapper
{
    /**
     * Map a UI schema's props to widget-compatible format.
     *
     * @param array<string, mixed> $schema UI schema
     * @param array<string, mixed> $data Source data
     * @return array<string, mixed> Merged props
     */
    public function map(array $schema, array $data): array
    {
        $props = [
            'schema' => $schema,
            'data' => $data,
        ];

        if (isset($schema['props'])) {
            $props['props'] = $schema['props'];
        } else {
            $props['props'] = [];
        }

        // Merge in data-based values with template resolution
        foreach ($props['props'] as $key => $value) {
            $props['props'][$key] = $this->processPropValue($key, $value, $data);
        }

        // Apply computed props from schema metadata
        if (isset($schema['meta']['computed_props']) && is_array($schema['meta']['computed_props'])) {
            foreach ($schema['meta']['computed_props'] as $propName => $computation) {
                $props['props'][$propName] = $this->computePropValue($computation, $data);
            }
        }

        return $props;
    }

    /**
     * Process a prop value through template resolution and type conversion.
     *
     * @param string $propName Property name
     * @param mixed $value Property value
     * @param array<string, mixed> $data Source data
     * @return mixed Processed property value
     */
    private function processPropValue(string $propName, mixed $value, array $data): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        // Resolve template variables
        $resolved = $this->resolveTemplateVariables($value, $data);

        // Convert JSON strings back to arrays/objects if needed
        if (is_string($resolved) && 
            (str_starts_with($resolved, '[') || str_starts_with($resolved, '{')) && 
            (str_ends_with($resolved, ']') || str_ends_with($resolved, '}'))) {
            $decoded = json_decode($resolved, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }

        return $resolved;
    }

    /**
     * Resolve template variables in a string.
     *
     * @param string $template Template string with {{variable}} placeholders
     * @param array<string, mixed> $data Data for replacement
     * @return string Resolved string
     */
    private function resolveTemplateVariables(string $template, array $data): string
    {
        $result = $template;
        foreach ($data as $key => $value) {
            $search = '{{' . $key . '}}';
            $replace = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value;
            $result = str_replace($search, $replace, $result);
        }
        return $result;
    }

    /**
     * Compute a property value from a computation definition.
     *
     * @param array|string $computation Computation definition or expression
     * @param array<string, mixed> $data Source data
     * @return mixed Computed value
     */
    private function computePropValue(array|string $computation, array $data): mixed
    {
        if (is_string($computation)) {
            // Simple expression like "{{field1}} + {{field2}}"
            return $this->resolveTemplateVariables($computation, $data);
        }

        if (is_array($computation)) {
            $type = $computation['type'] ?? null;
            $args = $computation['args'] ?? [];

            return match ($type) {
                'concat' => $this->computeConcat($args, $data),
                'length' => $this->computeLength($args, $data),
                'default' => $this->computeDefault($args, $data),
                'format' => $this->computeFormat($args, $data),
                default => null,
            };
        }

        return null;
    }

    /**
     * Compute concatenation of values.
     *
     * @param array<string> $args Field names to concatenate
     * @param array<string, mixed> $data Source data
     * @return string Concatenated value
     */
    private function computeConcat(array $args, array $data): string
    {
        $parts = [];
        foreach ($args as $arg) {
            $parts[] = $data[$arg] ?? '';
        }
        return implode('', $parts);
    }

    /**
     * Compute length of a value.
     *
     * @param array<string> $args Field name
     * @param array<string, mixed> $data Source data
     * @return int Length of value
     */
    private function computeLength(array $args, array $data): int
    {
        if (empty($args)) {
            return 0;
        }
        $value = $data[$args[0]] ?? '';
        return is_string($value) ? strlen($value) : 0;
    }

    /**
     * Compute default value if field is empty.
     *
     * @param array<string> $args [fieldName, defaultValue]
     * @param array<string, mixed> $data Source data
     * @return mixed Field value or default
     */
    private function computeDefault(array $args, array $data): mixed
    {
        if (count($args) < 2) {
            return null;
        }
        $fieldName = $args[0];
        $defaultValue = $args[1];
        return $data[$fieldName] ?? $defaultValue;
    }

    /**
     * Compute formatted string.
     *
     * @param array<string> $args [formatString, ...fieldNames]
     * @param array<string, mixed> $data Source data
     * @return string Formatted value
     */
    private function computeFormat(array $args, array $data): string
    {
        if (empty($args)) {
            return '';
        }
        $format = $data[$args[0]] ?? '';
        $values = [];
        for ($i = 1; $i < count($args); $i++) {
            $values[] = $data[$args[$i]] ?? '';
        }
        return vsprintf($format, $values);
    }
}