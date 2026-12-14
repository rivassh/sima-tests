<?php

namespace App\Modules\Chat\UI\Widgets;

use App\Modules\Chat\Contracts\CanonicalUiSchema;
use InvalidArgumentException;

/**
 * Base canonical widget (task-wbs-042).
 *
 * A base widget renders a CanonicalUiSchema node for one canonical type.
 * Concrete widgets declare their type and required props; render() validates
 * widget-level requirements first, then builds the node and re-validates the
 * whole canonical tree (including children) before returning it.
 */
abstract class BaseWidget
{
    abstract public function type(): string;

    /**
     * Canonical prop keys that must be present and non-empty.
     *
     * @return array<int,string>
     */
    abstract public function requiredProps(): array;

    /**
     * @param  array<string,mixed>  $props  canonical props plus optional 'data'
     * @param  array<int,mixed>  $children  canonical child nodes
     * @param  array<int,mixed>  $actions  canonical actions ({name, target?})
     * @return array<string,mixed> canonical node
     */
    final public function render(array $props, array $children = [], array $actions = []): array
    {
        $this->validateWidgetProps($props, $children);

        $payload = $props;
        $payload['component'] = $this->type();

        $node = CanonicalUiSchema::build($payload, $children, $actions);

        $errors = CanonicalUiSchema::validate($node);
        if ($errors !== []) {
            throw new InvalidArgumentException(
                "Invalid canonical node for widget {$this->type()}: ".implode('; ', $errors)
            );
        }

        return $node;
    }

    /**
     * @param  array<string,mixed>  $props
     * @param  array<int,mixed>  $children
     */
    protected function validateWidgetProps(array $props, array $children): void
    {
        foreach ($this->requiredProps() as $key) {
            if ($key === 'data') {
                if (! array_key_exists('data', $props) || $props['data'] === null) {
                    throw new InvalidArgumentException("Widget {$this->type()} requires prop 'data'");
                }

                continue;
            }

            $value = $props[$key] ?? null;
            if ($value === null || $value === '' || $value === []) {
                throw new InvalidArgumentException("Widget {$this->type()} requires prop '{$key}'");
            }
        }
    }

    /**
     * Shared fields contract for table/form widgets: a non-empty list of
     * field definitions, each an object with a non-empty string 'key'.
     *
     * @param  array<string,mixed>  $props
     */
    protected function validateFields(array $props): void
    {
        $fields = $props['fields'] ?? null;
        if (! is_array($fields) || $fields === []) {
            throw new InvalidArgumentException("Widget {$this->type()} requires a non-empty 'fields' array");
        }

        foreach ($fields as $i => $field) {
            if (! is_array($field) || ! is_string($field['key'] ?? null) || trim($field['key']) === '') {
                throw new InvalidArgumentException("Widget {$this->type()} fields[{$i}].key is required");
            }
        }
    }
}
