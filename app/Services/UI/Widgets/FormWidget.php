<?php

namespace App\Services\UI\Widgets;

class FormWidget extends BaseWidget
{
    public function __construct()
    {
        parent::__construct(
            'form',
            ['method' => 'POST', 'action' => '', 'fields' => []],
            ['submit', 'reset', 'change']
        );
    }

    public function render(array $props): string
    {
        $mergedProps = array_merge(['method' => 'POST', 'action' => '', 'fields' => []], $props);
        $method = $mergedProps['method'];
        $action = $mergedProps['action'];
        $fields = $mergedProps['fields'] ?? [];

        $fieldHtml = '';
        foreach ($fields as $field) {
            $name = $field['name'] ?? '';
            $type = $field['type'] ?? 'text';
            $label = $field['label'] ?? '';
            $placeholder = $field['placeholder'] ?? '';
            $required = !empty($field['required']) ? 'required' : '';

            $fieldHtml .= sprintf(
                '<div class="form-field mb-4"><label class="block text-sm font-medium mb-1">%s</label><input type="%s" name="%s" placeholder="%s" class="w-full px-3 py-2 border border-gray-300 rounded" %s></div>',
                htmlspecialchars($label),
                htmlspecialchars($type),
                htmlspecialchars($name),
                htmlspecialchars($placeholder),
                $required
            );
        }

        return sprintf(
            '<form method="%s" action="%s" class="form-widget">%s</form>',
            $method,
            htmlspecialchars($action),
            $fieldHtml
        );
    }
}