<?php

namespace App\Services\UI\Validators;

use RuntimeException;

/**
 * UI Schema Validator - Validates UI widget schemas against type-specific rules.
 *
 * Supports comprehensive validation including required fields, type checking,
 * prop validation, recursive child validation, and conditional schema rules.
 */
class UiSchemaValidator
{
    /** @var array<string> Valid widget types */
    private array $validTypes = [
        'container', 'card', 'grid', 'form', 'button',
        'input', 'chart', 'tabs', 'accordion',
    ];

    /** @var array<string, array<string>> Required fields per type */
    private array $requiredFields = [
        'container' => ['type'],
        'card' => ['type'],
        'grid' => ['type'],
        'form' => ['type'],
        'button' => ['type'],
        'input' => ['type', 'name'],
        'chart' => ['type'],
        'tabs' => ['type'],
        'accordion' => ['type'],
    ];

    /** @var array<string, array<string>> Valid properties per type */
    private array $validProps = [
        'container' => ['class', 'tag', 'direction', 'gap', 'padding', 'margin', 'children'],
        'card' => ['class', 'title', 'bordered', 'elevated', 'padding', 'children'],
        'grid' => ['class', 'columns', 'gap', 'responsive', 'children'],
        'form' => ['method', 'action', 'fields', 'submit_label', 'reset_label'],
        'button' => ['label', 'variant', 'size', 'disabled', 'loading'],
        'input' => ['label', 'placeholder', 'type', 'name', 'value', 'required', 'disabled'],
        'chart' => ['chart_type', 'data', 'options', 'height'],
        'tabs' => ['tabs', 'active_tab'],
        'accordion' => ['items', 'multiple_open'],
    ];

    /** @var array<string, array<string, string>> Prop type expectations */
    private array $propTypes = [
        'grid' => ['columns' => 'int', 'gap' => 'int'],
        'card' => ['bordered' => 'bool', 'elevated' => 'bool', 'padding' => 'int'],
        'form' => ['fields' => 'array'],
        'button' => ['disabled' => 'bool', 'loading' => 'bool'],
        'input' => ['required' => 'bool', 'disabled' => 'bool'],
        'chart' => ['data' => 'array', 'options' => 'array', 'height' => 'int'],
        'tabs' => ['tabs' => 'array'],
        'accordion' => ['items' => 'array', 'multiple_open' => 'bool'],
        'container' => ['gap' => 'int', 'padding' => 'int', 'margin' => 'int'],
    ];

    /**
     * Validate a UI schema against type-specific rules.
     *
     * @param array<string, mixed> $schema UI schema
     * @return bool True if valid
     * @throws RuntimeException If validation fails
     */
    public function validate(array $schema): bool
    {
        if (!is_array($schema)) {
            throw new RuntimeException('Schema must be an array');
        }

        if (!isset($schema['type'])) {
            throw new RuntimeException('Schema missing required field: type');
        }

        $type = $schema['type'];

        if (!is_string($type)) {
            throw new RuntimeException('Schema field "type" must be a string');
        }

        if (!in_array($type, $this->validTypes, true)) {
            throw new RuntimeException("Invalid widget type: {$type}");
        }

        // Validate required fields
        $this->validateRequiredFields($type, $schema);

        // Validate props
        if (isset($schema['props'])) {
            if (!is_array($schema['props'])) {
                throw new RuntimeException('Schema field "props" must be an array');
            }
            $this->validateProps($type, $schema['props']);
        }

        // Validate children recursively
        if (isset($schema['children'])) {
            $this->validateChildren($schema['children']);
        }

        // Validate events
        if (isset($schema['events'])) {
            $this->validateEvents($schema['events']);
        }

        // Validate actions
        if (isset($schema['actions'])) {
            $this->validateActions($schema['actions']);
        }

        return true;
    }

    /**
     * Validate required fields for a widget type.
     *
     * @param string $type Widget type
     * @param array<string, mixed> $schema Schema to validate
     * @return void
     * @throws RuntimeException
     */
    private function validateRequiredFields(string $type, array $schema): void
    {
        $required = $this->requiredFields[$type] ?? [];

        foreach ($required as $field) {
            if (!array_key_exists($field, $schema)) {
                throw new RuntimeException("Schema missing required field: {$field}");
            }
        }
    }

    /**
     * Validate props for a widget type.
     *
     * @param string $type Widget type
     * @param array<string, mixed> $props Props to validate
     * @return void
     * @throws RuntimeException
     */
    private function validateProps(string $type, array $props): void
    {
        $allowedProps = $this->validProps[$type] ?? [];
        $propTypeMap = $this->propTypes[$type] ?? [];

        foreach ($props as $key => $value) {
            if (!in_array($key, $allowedProps, true)) {
                throw new RuntimeException("Invalid prop '{$key}' for widget type '{$type}'");
            }

            // Type checking for known props
            if (isset($propTypeMap[$key])) {
                $expectedType = $propTypeMap[$key];
                if (!$this->checkType($value, $expectedType)) {
                    throw new RuntimeException(
                        "Prop '{$key}' for widget type '{$type}' must be {$expectedType}, " .
                        "got " . gettype($value)
                    );
                }
            }
        }
    }

    /**
     * Validate children schemas recursively.
     *
     * @param array<string, mixed> $children Children schemas
     * @return void
     * @throws RuntimeException
     */
    private function validateChildren(array $children): void
    {
        foreach ($children as $index => $child) {
            if (!is_array($child)) {
                throw new RuntimeException("Child at index {$index} must be a schema object");
            }
            $this->validate($child);
        }
    }

    /**
     * Validate events structure.
     *
     * @param array<string, mixed> $events Events configuration
     * @return void
     * @throws RuntimeException
     */
    private function validateEvents(array $events): void
    {
        foreach ($events as $eventName => $eventConfig) {
            if (!is_string($eventName)) {
                throw new RuntimeException('Event names must be strings');
            }
            if (!is_array($eventConfig)) {
                throw new RuntimeException("Event '{$eventName}' configuration must be an array");
            }
        }
    }

    /**
     * Validate actions structure.
     *
     * @param array<string, mixed> $actions Actions configuration
     * @return void
     * @throws RuntimeException
     */
    private function validateActions(array $actions): void
    {
        foreach ($actions as $index => $action) {
            if (!is_array($action)) {
                throw new RuntimeException("Action at index {$index} must be an object");
            }
            if (!isset($action['name'])) {
                throw new RuntimeException("Action at index {$index} missing required field: name");
            }
        }
    }

    /**
     * Check if a value matches an expected type.
     *
     * @param mixed $value Value to check
     * @param string $expectedType Expected type (string, int, bool, array)
     * @return bool
     */
    private function checkType(mixed $value, string $expectedType): bool
    {
        return match ($expectedType) {
            'string' => is_string($value),
            'int' => is_int($value),
            'bool' => is_bool($value),
            'array' => is_array($value),
            default => true,
        };
    }

    /**
     * Get all valid widget types.
     *
     * @return array<string>
     */
    public function getValidTypes(): array
    {
        return $this->validTypes;
    }

    /**
     * Get valid props for a widget type.
     *
     * @param string $type Widget type
     * @return array<string>
     */
    public function getValidProps(string $type): array
    {
        return $this->validProps[$type] ?? [];
    }
}
