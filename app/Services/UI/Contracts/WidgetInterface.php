<?php

namespace App\Services\UI\Contracts;

/**
 * Interface for UI widgets.
 * Defines the contract that all widget components must implement.
 */
interface WidgetInterface
{
    /**
     * Render the widget to HTML.
     *
     * @param array $props Widget properties
     * @return string Rendered HTML
     */
    public function render(array $props): string;

    /**
     * Get the widget name.
     *
     * @return string
     */
    public function getName(): string;

    /**
     * Get supported events.
     *
     * @return array
     */
    public function getEvents(): array;

    /**
     * Validate props for this widget.
     *
     * @param array $props
     * @return bool
     */
    public function validateProps(array $props): bool;
}