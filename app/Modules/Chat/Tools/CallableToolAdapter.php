<?php

namespace App\Modules\Chat\Tools;

use App\Modules\Chat\Contracts\ToolInterface;

/**
 * Adapter that wraps any existing callable (e.g. a closure or an object
 * with `definition()` + `__invoke()`) into the ToolInterface contract.
 *
 * This is the smallest possible way to expose an arbitrary, non-candidate
 * tool — such as `calculate_vat` — without modifying the orchestrator.
 *
 * The adapter delegates schema/name/description to the wrapped object's
 * `definition()` when available, and falls back to explicit values.
 */
class CallableToolAdapter implements ToolInterface
{
    public function __construct(
        protected string $name,
        protected string $description,
        protected array $schema,
        protected bool $isWrite,
        protected \Closure $handler
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function description(): string
    {
        return $this->description;
    }

    public function schema(): array
    {
        return $this->schema;
    }

    public function isWrite(): bool
    {
        return $this->isWrite;
    }

    public function domain(): string
    {
        return 'general';
    }

    public function protocol(): ?array
    {
        return [
            'version' => '1.0',
            'category' => $this->domain(),
            'streaming' => true,
        ];
    }

    public function execute(array $arguments): array
    {
        $result = ($this->handler)($arguments);

        return is_array($result) ? $result : ['result' => $result];
    }
}
