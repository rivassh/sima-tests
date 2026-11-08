<?php

namespace App\UI\Components;

use App\UI\Contracts\WidgetInterface;
use App\UI\Widgets\BaseWidget;

/**
 * Dashboard widget for displaying system metrics.
 */
class DashboardWidget extends BaseWidget
{
    public function __construct()
    {
        parent::__construct(
            'dashboard',
            ['class' => 'p-6', 'title' => 'Dashboard', 'refresh_interval' => 30000],
            ['refresh', 'navigate', 'resize']
        );
    }

    public function render(array $props): string
    {
        $mergedProps = array_merge(
            ['class' => 'p-6', 'title' => 'Dashboard', 'refresh_interval' => 30000],
            $props
        );

        $class = $this->mergeClasses('dashboard-widget', $mergedProps['class']);
        $title = $mergedProps['title'];
        $children = $mergedProps['children'] ?? '';

        return sprintf(
            '<div class="%s" data-refresh-interval="%d"><div class="dashboard-header">%s</div><div class="dashboard-content">%s</div></div>',
            $class,
            $mergedProps['refresh_interval'],
            htmlspecialchars($title),
            $children
        );
    }
}