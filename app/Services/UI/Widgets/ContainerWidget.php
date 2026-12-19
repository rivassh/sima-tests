<?php

namespace App\Services\UI\Widgets;

class ContainerWidget extends BaseWidget
{
    public function __construct()
    {
        parent::__construct(
            'container',
            ['class' => '', 'tag' => 'div', 'direction' => 'ltr'],
            ['click', 'resize']
        );
    }

    public function render(array $props): string
    {
        $mergedProps = array_merge(['class' => '', 'tag' => 'div', 'direction' => 'ltr'], $props);
        $tag = $mergedProps['tag'];
        $class = $this->mergeClasses('container', $mergedProps['class']);
        $direction = $mergedProps['direction'];
        $children = $mergedProps['children'] ?? '';

        return sprintf(
            '<%s class="%s" dir="%s">%s</%s>',
            $tag,
            $class,
            $direction,
            $children,
            $tag
        );
    }
}