<?php

namespace App\Modules\Chat\UI\Widgets;

use InvalidArgumentException;

class ChartWidget extends BaseWidget
{
    public function type(): string
    {
        return 'chart';
    }

    public function requiredProps(): array
    {
        return ['title', 'data'];
    }

    protected function validateWidgetProps(array $props, array $children): void
    {
        parent::validateWidgetProps($props, $children);

        $data = $props['data'] ?? null;
        $series = is_array($data) ? ($data['series'] ?? null) : null;
        if (! is_array($series) || $series === []) {
            throw new InvalidArgumentException("Widget {$this->type()} requires a non-empty 'data.series' array");
        }
    }
}
