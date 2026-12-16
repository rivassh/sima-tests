<?php

namespace App\Modules\Chat\UI\Widgets;

use InvalidArgumentException;

/**
 * Registry of canonical base widgets (task-wbs-042).
 *
 * Covers exactly CanonicalUiSchema::TYPES; make()/render() reject unknown
 * types instead of silently falling back to a card.
 */
final class BaseWidgetRegistry
{
    /** @var array<string, class-string<BaseWidget>> */
    private const WIDGETS = [
        'table' => TableWidget::class,
        'card' => CardWidget::class,
        'form' => FormWidget::class,
        'chart' => ChartWidget::class,
        'layout' => LayoutWidget::class,
    ];

    /**
     * @return array<int,string>
     */
    public static function types(): array
    {
        return array_keys(self::WIDGETS);
    }

    public static function has(string $type): bool
    {
        return isset(self::WIDGETS[$type]);
    }

    public static function make(string $type): BaseWidget
    {
        if (! self::has($type)) {
            throw new InvalidArgumentException("Unknown base widget type: {$type}");
        }

        $class = self::WIDGETS[$type];

        return new $class;
    }

    /**
     * @param  array<string,mixed>  $props
     * @param  array<int,mixed>  $children
     * @param  array<int,mixed>  $actions
     * @return array<string,mixed>
     */
    public static function render(string $type, array $props, array $children = [], array $actions = []): array
    {
        return self::make($type)->render($props, $children, $actions);
    }
}
