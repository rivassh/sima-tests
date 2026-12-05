<?php

namespace App\Modules\Chat\Tools;

use App\Modules\Chat\Contracts\ToolInterface;

/**
 * A reusable trait that lets existing classes expose themselves as native
 * tools without rewriting them.
 *
 * Existing tools in this codebase expose a `definition()` method that
 * returns {description, parameters} and a `__invoke(array $arguments)`
 * method. This trait bridges that shape to the new ToolInterface contract
 * so the orchestrator can treat every tool uniformly.
 *
 * Adding a new tool never requires modifying the orchestration loop: a
 * tool only needs to implement this trait and be registered in the
 * container/registry.
 */
trait ToolTrait
{
    /**
     * Stable, machine-readable tool name.
     *
     * Default: the short class name lower-cased with underscores.
     */
    public function name(): string
    {
        $class = (new \ReflectionClass($this))->getShortName();

        return strtolower(preg_replace('/([A-Z])/', '_$1', $class) ?? $class);
    }

    /**
     * Human-readable description of what the tool does.
     */
    public function description(): string
    {
        $def = $this->definition();

        return (string) ($def['description'] ?? '');
    }

    /**
     * Strict JSON Schema describing the accepted arguments.
     *
     * @return array<string, mixed>
     */
    public function schema(): array
    {
        $def = $this->definition();
        $params = $def['parameters'] ?? [];

        if (! is_array($params) || $params === []) {
            return ['type' => 'object', 'properties' => new \stdClass];
        }

        return $params;
    }

    /**
     * Whether this tool mutates state (true) or only reads it (false).
     *
     * Subclasses may override; the default is "write" so that any tool
     * that does not explicitly declare itself read-only is treated
     * conservatively.
     */
    public function isWrite(): bool
    {
        return (string) config('chat.tools.default_write_classification', 'write') === 'write';
    }

    /**
     * The domain this tool belongs to.
     *
     * Subclasses override this to declare a domain (e.g. "talent",
     * "search", "ui"). The default keeps unclassified tools available to
     * every domain.
     */
    public function domain(): string
    {
        return 'general';
    }

    /**
     * Optional MCP-like protocol metadata.
     *
     * The default derives a minimal descriptor from the tool's domain so
     * every tool advertises consistent protocol info. Subclasses may
     * override to refine the category or streaming flag.
     *
     * @return array<string,mixed>
     */
    public function protocol(): ?array
    {
        return [
            'version' => '1.0',
            'category' => $this->domain(),
            'streaming' => true,
        ];
    }

    /**
     * Default authorization hook. Tools that need tenant, ownership or role
     * checks override this and return false (or throw
     * ToolAuthorizationException) when the context is not permitted.
     */
    public function authorize(mixed $context = null): bool
    {
        return true;
    }

    /**
     * Execute the tool with the validated arguments.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function execute(array $arguments): array
    {
        if (! method_exists($this, '__invoke')) {
            throw new \RuntimeException(
                get_class($this).' implements ToolTrait but does not define __invoke().'
            );
        }

        $result = $this->__invoke($arguments);

        return is_array($result) ? $result : ['result' => $result];
    }

    /**
     * Build the OpenAI-compatible function-tool definition for this tool.
     *
     * @return array<string, mixed>
     */
    public function toOpenAITool(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => $this->name(),
                'description' => $this->description(),
                'parameters' => $this->schema(),
            ],
        ];
    }
}
