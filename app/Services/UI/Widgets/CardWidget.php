<?php

namespace App\Services\UI\Widgets;

class CardWidget extends BaseWidget
{
    public function __construct()
    {
        parent::__construct(
            'card',
            ['class' => '', 'title' => '', 'bordered' => true],
            ['expand', 'collapse', 'close']
        );
    }

    public function render(array $props): string
    {
        $mergedProps = array_merge(['class' => '', 'title' => '', 'bordered' => true], $props);
        $class = $this->mergeClasses('card', $mergedProps['class']);
        $title = $mergedProps['title'];
        $bordered = $mergedProps['bordered'] ? 'border-b' : '';
        $children = $mergedProps['children'] ?? '';

        $header = $title ? sprintf('<div class="card-header">%s</div>', $title) : '';
        $footer = $mergedProps['footer'] ?? '';

        return sprintf(
            '<div class="%s">%s%s%s</div>',
            $class,
            $header,
            $children,
            $footer
        );
    }
}