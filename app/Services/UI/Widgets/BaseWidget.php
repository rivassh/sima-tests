<?php

namespace App\Services\UI\Widgets;

use App\Services\UI\Contracts\WidgetInterface;

abstract class BaseWidget implements WidgetInterface
{
    protected string $name;
    protected array $defaultProps = [];
    protected array $supportedEvents = [];

    public function __construct(string $name, array $defaultProps = [], array $supportedEvents = [])
    {
        $this->name = $name;
        $this->defaultProps = $defaultProps;
        $this->supportedEvents = $supportedEvents;
    }

    public function render(array $props): string
    {
        // Merge with default props
        $mergedProps = array_merge($this->defaultProps, $props);

        // Validate props
        if (!$this->validateProps($mergedProps)) {
            throw new \InvalidArgumentException("Invalid props for widget {$this->name}");
        }

        // This will be overridden by concrete widgets
        return '<div>Widget not implemented</div>';
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getEvents(): array
    {
        return $this->supportedEvents;
    }

    public function validateProps(array $props): bool
    {
        // Base validation - can be overridden
        return is_array($props);
    }

    protected function mergeClasses(string $base, string $additional = ''): string
    {
        $classes = array_filter(array_merge(
            explode(' ', $base),
            explode(' ', $additional)
        ));

        return implode(' ', array_unique($classes));
    }
}