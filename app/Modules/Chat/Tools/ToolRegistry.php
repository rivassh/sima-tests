<?php

namespace App\Modules\Chat\Tools;

use App\Modules\Chat\Contracts\ToolInterface;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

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
     *   4. Check allowed_tools from context (domain enforcement).
     *   5. Execute inside Laravel.
     *
     * @param  array<string, mixed>  $arguments
     * @param  mixed  $context  Authorization context (authenticated user, tenant, role, allowed_tools).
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

        // Domain enforcement: if context has allowed_tools, tool must be in the list
        $allowedTools = $this->extractAllowedTools($context);
        if ($allowedTools !== null && ! in_array($name, $allowedTools, true)) {
            throw new ToolAuthorizationException($name);
        }

        // Candidates-only normalization: strip undeclared top-level keys so
        // the strict schema validator does not reject LLM-emitted extras.
        // Type coercion is handled inside CandidatesTool::__invoke().
        if ($name === 'candidates') {
            $arguments = $this->filterCandidatesArguments($arguments);
        }

        $errors = $this->validateArguments($name, $arguments);
        if ($errors !== []) {
            throw new ToolValidationException($name, $errors);
        }

        $this->authorize($name, $context);

        $traceId = $this->newTraceId();
        $start = microtime(true);

        try {
            $result = $tool->execute($arguments);
        } catch (\Throwable $e) {
            Log::warning('Tool execution failed', [
                'trace_id' => $traceId,
                'tool' => $name,
                'error' => $e->getMessage(),
                'error_type' => get_class($e),
            ]);

            throw $e;
        }

        $this->enforceSoftTimeout($name, $traceId, microtime(true) - $start);

        return $result;
    }

    /**
     * Extract allowed_tools from context.
     *
     * Context can be:
     * - array with 'allowed_tools' key
     * - null (no restriction)
     *
     * @param mixed $context
     * @return array<int, string>|null
     */
    protected function extractAllowedTools(mixed $context): ?array
    {
        if (! is_array($context)) {
            return null;
        }

        $allowed = $context['allowed_tools'] ?? null;
        if (! is_array($allowed)) {
            return null;
        }

        return array_values(array_filter($allowed, 'is_string'));
    }

    /**
     * Strip top-level keys not declared in the candidates schema so the
     * strict validator does not reject LLM-emitted unexpected arguments.
     * Gated to the `candidates` tool only; other tools keep strict behavior.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    protected function filterCandidatesArguments(array $arguments): array
    {
        $allowed = array_keys((array) ($this->get('candidates')->schema()['properties'] ?? []));
        $stripped = [];

        foreach (array_keys($arguments) as $key) {
            if (! in_array((string) $key, $allowed, true)) {
                $stripped[] = $key;
            }
        }

        if ($stripped !== []) {
            Log::warning('Dropped unexpected arguments for candidates tool', [
                'tool' => 'candidates',
                'keys' => $stripped,
            ]);

            $arguments = array_filter(
                $arguments,
                fn (string $key): bool => in_array($key, $allowed, true),
                ARRAY_FILTER_USE_KEY
            );
        }

        if (array_key_exists('job_requirements', $arguments)) {
            $requirements = $arguments['job_requirements'];
            if (is_object($requirements)) {
                $requirements = (array) $requirements;
            }
            if (is_array($requirements)) {
                // Nested unapproved keys would otherwise be rejected by the
                // schema's additionalProperties before the tool can strip them.
                $arguments['job_requirements'] = CandidatesTool::filterApprovedRequirements($requirements);
            }
        }

        return $arguments;
    }

    /**
     * The list of OpenAI tool definitions for every enabled and authorized tool.
     * This is what gets sent to the LLM inside the `tools` array.
     *
     * @param  mixed  $context  Authorization context (authenticated user, tenant, role, allowed_tools).
     * @param  string|null  $domain  When given, only tools in this domain (plus
     *                               domain-agnostic "general" tools) are exported.
     * @param  bool  $withProtocol  When true, each function definition also
     *                              carries its MCP-like `protocol` metadata.
     *                              Off by default so the on-the-wire format
     *                              sent to the LLM stays strictly OpenAI-compatible.
     * @return array<int, array<string, mixed>>
     */
    public function definitions(mixed $context = null, ?string $domain = null, bool $withProtocol = false): array
    {
        $out = [];

        $allowedTools = $this->extractAllowedTools($context);

        foreach ($this->tools as $name => $tool) {
            if (! $this->isEnabled($name)) {
                continue;
            }

            // Domain enforcement: if allowed_tools is provided, only export tools in the list
            if ($allowedTools !== null && ! in_array($name, $allowedTools, true)) {
                continue;
            }

            if ($domain !== null && ! $this->inDomain($tool, $domain)) {
                continue;
            }

            try {
                $this->authorize($name, $context);
            } catch (ToolAuthorizationException) {
                continue;
            }

            $function = [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'parameters' => $tool->schema(),
            ];

            if ($withProtocol && method_exists($tool, 'protocol')) {
                $protocol = $tool->protocol();

                if (is_array($protocol)) {
                    $function['protocol'] = $protocol;
                }
            }

            $out[] = [
                'type' => 'function',
                'function' => $function,
            ];
        }

        return $out;
    }

    /**
     * Whether a tool should be exported for the given domain.
     *
     * A tool matches when its domain equals the requested domain, or when it
     * is a domain-agnostic "general" tool (available to every domain).
     */
    protected function inDomain(ToolInterface $tool, string $domain): bool
    {
        $toolDomain = method_exists($tool, 'domain') ? (string) $tool->domain() : 'general';

        return $toolDomain === $domain || $toolDomain === 'general';
    }

    /**
     * A short correlation id for a single tool call, used in registry logs.
     */
    protected function newTraceId(): string
    {
        try {
            return (string) Str::uuid();
        } catch (\Throwable $e) {
            return bin2hex(random_bytes(8));
        }
    }

    /**
     * Best-effort soft timeout: log a warning when a tool exceeds the
     * configured budget. PHP-FPM cannot preempt a running call, so this is a
     * diagnostic signal, not a hard kill.
     */
    protected function enforceSoftTimeout(string $name, string $traceId, float $elapsedSeconds): void
    {
        $budget = (float) config('chat.tools.timeout_seconds', 30);

        if ($budget > 0 && $elapsedSeconds > $budget) {
            Log::warning('Tool exceeded soft timeout budget', [
                'trace_id' => $traceId,
                'tool' => $name,
                'elapsed_ms' => (int) round($elapsedSeconds * 1000),
                'budget_ms' => (int) round($budget * 1000),
            ]);
        }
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
