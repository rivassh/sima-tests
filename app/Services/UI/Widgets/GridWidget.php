<?php

namespace App\Services\UI\Widgets;

class GridWidget extends BaseWidget
{
    public function __construct()
    {
        parent::__construct(
            'grid',
            ['class' => '', 'columns' => 2, 'gap' => 1],
            ['click', 'sort', 'filter']
        );
    }

    public function render(array $props): string
    {
        $mergedProps = array_merge(['class' => '', 'columns' => 2, 'gap' => 1], $props);
        $class = $this->mergeClasses('grid', $mergedProps['class']);
        $cols = (int)($mergedProps['columns'] ?? 2);
        $children = $mergedProps['children'] ?? '';

        return sprintf(
            '<div class="%s" style="display:grid; grid-template-columns:repeat(%d, 1fr); gap:%dpx">%s</div>',
            $class,
            $cols,
            $mergedProps['gap'],
            $children
        );
    }
}