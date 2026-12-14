<?php

namespace App\Modules\Chat\UI\Widgets;

class FormWidget extends BaseWidget
{
    public function type(): string
    {
        return 'form';
    }

    public function requiredProps(): array
    {
        return ['title', 'fields'];
    }

    protected function validateWidgetProps(array $props, array $children): void
    {
        parent::validateWidgetProps($props, $children);
        $this->validateFields($props);
    }
}
