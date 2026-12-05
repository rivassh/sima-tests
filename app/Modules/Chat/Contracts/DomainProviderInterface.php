<?php

namespace App\Modules\Chat\Contracts;

use App\Modules\Chat\Tools\ToolRegistry;

/**
 * Interface for domain providers.
 *
 * Each domain (e.g., talent, search, ui) is owned by a DomainProvider that
 * declares its supported intents, registers its tools, and provides the
 * intent-specific logic for profile resolution and tool call suggestion.
 */
interface DomainProviderInterface
{
    /**
     * Get the domain name this provider owns.
     *
     * @return string The domain identifier (e.g., 'talent', 'search', 'ui').
     */
    public function domain(): string;

    /**
     * Get the list of intent names this provider handles.
     *
     * Each intent must be unique across all registered providers.
     *
     * @return array<string> List of intent names (e.g., ['candidate_search']).
     */
    public function supportedIntents(): array;

    /**
     * Get metadata for each supported intent, used by the LLM classifier.
     *
     * The key is the intent name. The value must contain:
     * - 'description': Human-readable description of the intent
     * - 'examples': Array of example user queries that match this intent
     * - 'collection' (optional): The knowledge collection name this intent
     *   should be grounded with (e.g. 'candidates'). When present, the
     *   classifier uses it as the authoritative intent -> collection mapping
     *   so a question reaches the right corpus. Intents without this key
     *   fall back to the config-based mapping (chat.classifier.collections).
     *
     * @return array<string, array{description: string, examples: array<string>, collection?: string}>
     */
    public function intentMetadata(): array;

    /**
     * Register this domain's tools with the ToolRegistry.
     *
     * Called once at boot time. The provider should register all tools
     * that belong to its domain.
     *
     * @param ToolRegistry $registry
     * @return void
     */
    public function registerTools(ToolRegistry $registry): void;

    /**
     * Resolve a domain-specific profile for the given intent and messages.
     *
     * This is where domain-specific logic lives (e.g., matching a job profile
     * from a user message for talent domain). Returns null if no profile
     * applies.
     *
     * @param string $intent The classified intent name
     * @param array<int, array<string, mixed>> $messages Conversation messages
     * @return array<string, mixed>|null Profile data or null if not applicable
     */
    public function resolveProfile(string $intent, array $messages): ?array;

    /**
     * Suggest a tool call for the given intent and optional profile.
     *
     * Returns an array with 'name' (tool name) and 'arguments' (arguments array),
     * or null if no tool call is suggested. The actual execution is always
     * performed via ToolRegistry::call().
     *
     * @param string $intent The classified intent name
     * @param array<int, array<string, mixed>> $messages Conversation messages
     * @param array<string, mixed>|null $profile Resolved profile from resolveProfile()
     * @return array{name: string, arguments: array<string, mixed>}|null
     */
    public function suggestToolCall(string $intent, array $messages, ?array $profile): ?array;
}