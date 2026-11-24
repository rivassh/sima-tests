<?php

namespace App\Modules\Chat\Tools;

/**
 * Registry mapping tool names to their callable executors and their
 * OpenAI function-tool definitions.
 *
 * Each tool is a self-contained PHP handler that receives the decoded
 * arguments from the LLM's tool_call and returns a JSON-serialisable
 * result. The registry is the single source of truth for which tools
 * are available to the chat path.
 */
class ToolRegistry
{
    /**
     * Registered tools, keyed by name.
     *
     * @var array<string, array{handler: callable, definition: array<string,mixed>}>
     */
    protected array $tools = [];

    /**
     * Register a tool with its handler and OpenAI function-tool definition.
     *
     * @param callable(array<string,mixed>): mixed $handler
     * @param array<string,mixed> $definition The `function` object: name, description, parameters.
     */
    public function register(string $name, callable $handler, array $definition): void
    {
        $this->tools[$name] = [
            'handler' => $handler,
            'definition' => $definition,
        ];
    }

    /**
     * Whether this registry knows about the given tool.
     */
    public function has(string $name): bool
    {
        return array_key_exists($name, $this->tools);
    }

    /**
     * Execute the handler for $name with $arguments.
     *
     * @param array<string,mixed> $arguments
     * @return mixed
     *
     * @throws \InvalidArgumentException When the tool is not registered.
     */
    public function call(string $name, array $arguments): mixed
    {
        if (!$this->has($name)) {
            throw new \InvalidArgumentException(
                "Tool not registered: $name. Available tools: " . implode(', ', $this->names())
            );
        }

        return ($this->tools[$name]['handler'])($arguments);
    }

    /**
     * The list of OpenAI tool definitions for every registered tool.
     * This is what gets sent to the LLM inside the `tools` array.
     *
     * @return array<int, array<string,mixed>>
     */
    public function definitions(): array
    {
        $out = [];

        foreach ($this->tools as $name => $tool) {
            $out[] = [
                'type' => 'function',
                'function' => array_merge(['name' => $name], $tool['definition']),
            ];
        }

        return $out;
    }

    /**
     * The registered tool names.
     *
     * @return array<int,string>
     */
    public function names(): array
    {
        return array_keys($this->tools);
    }
}
