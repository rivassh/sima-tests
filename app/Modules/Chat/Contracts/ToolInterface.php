<?php

namespace App\Modules\Chat\Contracts;

/**
 * Native, domain-agnostic tool contract.
 *
 * Every tool is a self-contained PHP handler that:
 *   - exposes a stable name,
 *   - declares a strict JSON Schema for its arguments,
 *   - declares whether it reads or writes data,
 *   - executes inside Laravel with the full authorization/validation
 *     boundary.
 *
 * The orchestrator never needs to know what a tool does; it only needs
 * the contract above so it can validate, authorize, execute, sanitize and
 * observe any tool uniformly.
 */
interface ToolInterface
{
    /**
     * Stable, machine-readable tool name (e.g. "calculate_vat").
     */
    public function name(): string;

    /**
     * Human-readable description of what the tool does.
     */
    public function description(): string;

    /**
     * Strict JSON Schema describing the accepted arguments.
     *
     * Must be a JSON Schema object: ['type' => 'object', 'properties' => [...], 'required' => [...]].
     *
     * @return array<string, mixed>
     */
    public function schema(): array;

    /**
     * Whether this tool mutates state (true) or only reads it (false).
     *
     * Used for observability classification and for safety gating.
     */
    public function isWrite(): bool;

    /**
     * Execute the tool with the validated arguments.
     *
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function execute(array $arguments): array;
}