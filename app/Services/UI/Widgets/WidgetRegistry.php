<?php

namespace App\Services\UI\Widgets;

use App\Services\UI\Contracts\WidgetInterface;

class WidgetRegistry
{
    /** @var array<string, WidgetInterface> */
    private static array $widgets = [];

    /** @var bool Whether registry has been initialized */
    private static bool $initialized = false;

    /** @var array<string, array{name: string, class: string}> */
    private static array $definitions = [
        'container' => ['name' => 'container', 'class' => ContainerWidget::class],
        'card' => ['name' => 'card', 'class' => CardWidget::class],
        'grid' => ['name' => 'grid', 'class' => GridWidget::class],
        'form' => ['name' => 'form', 'class' => FormWidget::class],
    ];

    /**
     * Register a widget.
     *
     * @param WidgetInterface $widget
     * @return void
     */
    public static function register(WidgetInterface $widget): void
    {
        self::$widgets[$widget->getName()] = $widget;
    }

    /**
     * Get a widget by name.
     *
     * @param string $name
     * @return WidgetInterface|null
     */
    public static function get(string $name): ?WidgetInterface
    {
        self::ensureInitialized();

        return self::$widgets[$name] ?? null;
    }

    /**
     * Check if a widget is registered.
     *
     * @param string $name
     * @return bool
     */
    public static function has(string $name): bool
    {
        self::ensureInitialized();

        return isset(self::$widgets[$name]);
    }

    /**
     * List all registered widget names.
     *
     * @return array<string>
     */
    public static function list(): array
    {
        self::ensureInitialized();

        return array_keys(self::$widgets);
    }

    /**
     * Initialize built-in widgets.
     *
     * @return void
     */
    private static function ensureInitialized(): void
    {
        if (self::$initialized) {
            return;
        }

        foreach (self::$definitions as $name => $def) {
            if (!isset(self::$widgets[$name])) {
                try {
                    $widget = new $def['class']($def['name']);
                    self::register($widget);
                } catch (\Throwable $e) {
                    // Skip widgets that fail to initialize
                }
            }
        }

        self::$initialized = true;
    }
}