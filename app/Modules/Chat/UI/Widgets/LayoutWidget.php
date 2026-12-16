<?php

namespace App\Modules\Chat\UI\Widgets;

use InvalidArgumentException;

class LayoutWidget extends BaseWidget
{
    public function type(): string
    {
        return 'layout';
    }

    public function requiredProps(): array
    {
        return ['title'];
    }

    protected function validateWidgetProps(array $props, array $children): void
    {
        parent::validateWidgetProps($props, $children);

        if ($children === []) {
            throw new InvalidArgumentException("Widget {$this->type()} requires at least one child node");
        }
    }
}
