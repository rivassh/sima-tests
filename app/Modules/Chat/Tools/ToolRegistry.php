<?php

namespace App\Modules\Chat\Tools;

use App\Modules\Chat\Contracts\ToolInterface;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\Log;

/**
 * Registry mapping tool names to their ToolInterface implementations.
 *
 * The registry is the single source of truth for which tools are available
 * to the chat path. It:
 *   - registers tools through the Laravel container,
 *   - resolves a tool by name,
 *   - validates arguments against the tool's strict JSON Schema before
 *     dispatching (rejecting malformed and unexpected arguments),
 *   - verifies authorization before dispatching,
 *   - exports OpenAI-compatible tool definitions,
 *   - rejects unknown tools,
 *   - exposes only enabled and authorized tools.
 *
 * Adding a new tool never requires modifying the orchestration loop: a
 * tool only needs to implement ToolInterface and be registered in the
 * container/registry.
 */
class ToolRegistry
{
    protected ToolSchemaValidator $validator;

    public function __construct(
        ?ConfigRepository $config = null
    ) {
        $this->validator = app(ToolSchemaValidator::class);
    }

    /**
     * Registered tools, keyed by name.
     *
     * @var array<string, ToolInterface>
     */
    protected array $tools = [];

    /**
     * Tools explicitly disabled for this process. Disabled tools are neither
     * exported to the model nor executable.
     *
     * @var array<int, string>
     */
    protected array $disabled = [];

    /**
     * Register a tool with its ToolInterface implementation.
     */
    public function registerTool(ToolInterface $tool): void
    {
        $this->tools[$tool->name()] = $tool;
    }

    /**
     * Backwards-compatible register() that accepts a callable handler and
     * an OpenAI-style definition array. Existing callers (ChatServiceProvider)
     * keep working unchanged.
     *
     * @param  callable(array<string,mixed>): mixed  $handler
     * @param  array<string, mixed>  $definition  The `function` object: name, description, parameters.
     */
    public function register(string $name, callable $handler, array $definition): void
    {
        $schema = $definition['parameters'] ?? ['type' => 'object', 'properties' => new \stdClass];
        $classification = $definition['is_write']
            ?? $definition['classification']
            ?? config('chat.tools.default_write_classification', 'write');
        $isWrite = is_bool($classification)
            ? $classification
            : (string) $classification === 'write';

        $this->tools[$name] = new CallableToolAdapter(
            name: $name,
            description: (string) ($definition['description'] ?? ''),
            schema: $schema,
            isWrite: $isWrite,
            handler: $handler,
        );
    }

    /**
     * Whether this registry knows about the given tool.
     */
    public function has(string $name): bool
    {
        return array_key_exists($name, $this->tools);
    }

    /**
     * Whether the tool is registered and currently enabled.
     */
    public function isEnabled(string $name): bool
    {
        return $this->has($name) && ! array_key_exists($name, $this->disabled);
    }

    /**
     * Disable a tool for this process without removing its registration.
     */
    public function disable(string $name): void
    {
        $this->disabled[$name] = true;
    }

    /**
     * Resolve a tool by name.
     *
     * @throws UnknownToolException When the tool is not registered.
     */
    public function get(string $name): ToolInterface
    {
        if (! $this->has($name)) {
            throw new UnknownToolException($name, $this->names());
        }

        return $this->tools[$name];
    }

    /**
     * Validate decoded arguments against the tool's strict JSON Schema.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<int, string> Empty array means valid.
     */
    public function validateArguments(string $name, array $arguments): array
    {
        $tool = $this->get($name);
        $schema = $tool->schema();

        $errors = $this->validator->rejectUnexpectedKeys($schema, $arguments);
        if ($errors !== []) {
            return $errors;
        }

        $errors = $this->validator->validate($schema, $arguments);
        if ($errors !== []) {
            return $errors;
        }

        return [];
    }

    /**
     * Verify authorization for the given tool in the current context.
     *
     * Tools that need tenant/ownership/role checks implement authorize() and
     * return false or throw ToolAuthorizationException when access is denied.
     * The context is supplied by the orchestrator (authenticated user id, etc.).
     */
    public function authorize(string $name, mixed $context = null): void
    {
        $tool = $this->get($name);

        if (method_exists($tool, 'authorize')) {
            $authorized = $tool->authorize($context);

            if ($authorized === false) {
                throw new ToolAuthorizationException($name);
            }
        }
    }

    /**
     * Execute the handler for $name with $arguments.
     *
     * Steps:
     *   1. Reject unknown tools.
     *   2. Validate arguments against the strict JSON Schema.
     *   3. Verify authorization.
     *   4. Execute inside Laravel.
     *
     * @param  array<string, mixed>  $arguments
     * @param  mixed  $context  Authorization context (authenticated user, tenant, role).
     *
     * @throws UnknownToolException When the tool is not registered or disabled.
     * @throws ToolValidationException When arguments fail schema validation.
     * @throws ToolAuthorizationException When the context is not authorized.
     */
    public function call(string $name, array $arguments, mixed $context = null): mixed
    {
        if (! $this->isEnabled($name)) {
            throw new UnknownToolException($name, $this->names());
        }

        $tool = $this->get($name);

        $errors = $this->validateArguments($name, $arguments);
        if ($errors !== []) {
            throw new ToolValidationException($name, $errors);
        }

        $this->authorize($name, $context);

        try {
            return $tool->execute($arguments);
        } catch (\Throwable $e) {
            Log::warning('Tool execution failed', [
                'tool' => $name,
                'error' => $e->getMessage(),
                'error_type' => get_class($e),
            ]);

            throw $e;
        }
    }

    /**
     * The list of OpenAI tool definitions for every enabled and authorized tool.
     * This is what gets sent to the LLM inside the `tools` array.
     *
     * @param  mixed  $context  Authorization context (authenticated user, tenant, role).
     * @return array<int, array<string, mixed>>
     */
    public function definitions(mixed $context = null): array
    {
        $out = [];

        foreach ($this->tools as $name => $tool) {
            if (! $this->isEnabled($name)) {
                continue;
            }

            try {
                $this->authorize($name, $context);
            } catch (ToolAuthorizationException) {
                continue;
            }

            $out[] = [
                'type' => 'function',
                'function' => [
                    'name' => $tool->name(),
                    'description' => $tool->description(),
                    'parameters' => $tool->schema(),
                ],
            ];
        }

        return $out;
    }

    /**
     * The registered tool names.
     *
     * @return array<int, string>
     */
    public function names(): array
    {
        return array_keys($this->tools);
    }

    /**
     * The read/write classification of every registered tool.
     *
     * @return array<string, string>
     */
    public function classifications(): array
    {
        $out = [];

        foreach ($this->tools as $name => $tool) {
            $out[$name] = $tool->isWrite() ? 'write' : 'read';
        }

        return $out;
    }
}
