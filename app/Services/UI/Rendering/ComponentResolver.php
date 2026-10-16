<?php

namespace App\Services\UI\Rendering;

use App\Services\UI\Widgets\WidgetRegistry;
use App\Services\UI\Widgets\BaseWidget;
use App\Services\UI\Widgets\ContainerWidget;
use App\Services\UI\Widgets\CardWidget;
use App\Services\UI\Widgets\GridWidget;
use App\Services\UI\Widgets\FormWidget;

class ComponentResolver
{
    /** @var array<string, class-string<BaseWidget>> */
    private array $typeMap = [
        'container' => ContainerWidget::class,
        'card' => CardWidget::class,
        'grid' => GridWidget::class,
        'form' => FormWidget::class,
    ];

    /** @var array<string, class-string<BaseWidget>> */
    private array $registeredWidgets = [];

    /** @var bool Whether widget registry has been scanned for additional widgets */
    private bool $registryScanned = false;

    /**
     * Resolve a widget type to its widget instance.
     *
     * @param string $type Widget type
     * @return BaseWidget|null
     */
    public function resolve(string $type): ?BaseWidget
    {
        $widget = $this->resolveFromRegistry($type);
        if ($widget !== null) {
            return $widget;
        }

        $widget = $this->resolveByClassMap($type);
        if ($widget !== null) {
            return $widget;
        }

        return $this->resolveFallback($type);
    }

    /**
     * Resolve widget from the dynamic widget registry.
     *
     * @param string $type Widget type
     * @return BaseWidget|null
     */
    private function resolveFromRegistry(string $type): ?BaseWidget
    {
        $widget = WidgetRegistry::get($type);
        if ($widget !== null) {
            return $widget;
        }

        $instance = $this->registeredWidgets[$type] ?? null;
        if ($instance !== null) {
            return $instance;
        }

        $this->scanRegistryIfNeeded();

        return WidgetRegistry::get($type);
    }

    /**
     * Resolve widget by class name mapping.
     *
     * @param string $type Widget type
     * @return BaseWidget|null
     */
    private function resolveByClassMap(string $type): ?BaseWidget
    {
        $class = $this->typeMap[$type] ?? null;
        if ($class === null) {
            return null;
        }

        try {
            $widget = new $class($type);
            WidgetRegistry::register($widget);
            $this->registeredWidgets[$type] = $widget;
            return $widget;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Attempt to resolve using a fallback container widget for unknown types.
     *
     * @param string $type Widget type
     * @return BaseWidget|null
     */
    private function resolveFallback(string $type): ?BaseWidget
    {
        if ($type === 'container') {
            return null;
        }

        try {
            $container = new ContainerWidget('container');
            $container->setProps(['fallback_type' => $type]);
            return $container;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Check if a widget type is resolvable.
     *
     * @param string $type Widget type
     * @return bool
     */
    public function canResolve(string $type): bool
    {
        return $this->resolve($type) !== null;
    }

    /**
     * Get all known widget types.
     *
     * @return array<string>
     */
    public function getKnownTypes(): array
    {
        $this->scanRegistryIfNeeded();

        $types = array_keys($this->typeMap);
        return array_merge($types, WidgetRegistry::list());
    }

    /**
     * Scan the widget registry if not already done.
     *
     * @return void
     */
    private function scanRegistryIfNeeded(): void
    {
        if ($this->registryScanned) {
            return;
        }

        foreach (WidgetRegistry::list() as $name) {
            $widget = WidgetRegistry::get($name);
            if ($widget !== null) {
                $this->registeredWidgets[$name] = $widget;
            }
        }

        $this->registryScanned = true;
    }
}