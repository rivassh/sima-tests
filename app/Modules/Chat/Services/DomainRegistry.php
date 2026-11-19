<?php

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Contracts\DomainProviderInterface;
use InvalidArgumentException;

/**
 * Registry for domain providers.
 *
 * Maintains the mapping from intents to their owning DomainProvider,
 * and validates uniqueness of domains and intents at registration time.
 */
class DomainRegistry
{
    /**
     * Registered providers, keyed by domain name.
     *
     * @var array<string, DomainProviderInterface>
     */
    protected array $providers = [];

    /**
     * Intent to provider mapping.
     *
     * @var array<string, DomainProviderInterface>
     */
    protected array $intentToProvider = [];

    /**
     * Intent to domain mapping.
     *
     * @var array<string, string>
     */
    protected array $intentToDomain = [];

    /**
     * Intent metadata cache, keyed by intent name.
     *
     * @var array<string, array{description: string, examples: array<string>}>
     */
    protected array $intentMetadata = [];

    /**
     * Register a domain provider.
     *
     * Validates:
     * - Domain name is unique
     * - All supported intents are unique across all providers
     * - intentMetadata() keys exactly match supportedIntents()
     * - Each intent in intentMetadata() has non-empty description and examples
     *
     * @param string $domain Domain name (e.g., 'talent')
     * @param DomainProviderInterface $provider
     * @throws InvalidArgumentException If domain or intent conflicts exist, or metadata is invalid
     */
    public function register(string $domain, DomainProviderInterface $provider): void
    {
        // Validate domain uniqueness
        if (isset($this->providers[$domain])) {
            throw new InvalidArgumentException("Domain '{$domain}' is already registered.");
        }

        // Validate intent metadata
        $supportedIntents = $provider->supportedIntents();
        $intentMetadata = $provider->intentMetadata();

        // Check that metadata keys exactly match supported intents
        $intentKeys = array_keys($intentMetadata);
        sort($intentKeys);
        $sortedSupported = $supportedIntents;
        sort($sortedSupported);

        if ($intentKeys !== $sortedSupported) {
            throw new InvalidArgumentException(
                "DomainProvider for '{$domain}' has intentMetadata keys that do not match supportedIntents(). "
                . "Supported: " . implode(', ', $sortedSupported) . ", Metadata keys: " . implode(', ', $intentKeys)
            );
        }

        // Validate each intent's metadata has description and examples
        foreach ($supportedIntents as $intent) {
            if (!isset($intentMetadata[$intent])) {
                throw new InvalidArgumentException("DomainProvider for '{$domain}' is missing intentMetadata for intent '{$intent}'.");
            }

            $meta = $intentMetadata[$intent];

            if (!isset($meta['description']) || !is_string($meta['description']) || trim($meta['description']) === '') {
                throw new InvalidArgumentException("DomainProvider for '{$domain}' intent '{$intent}' must have a non-empty 'description' in intentMetadata.");
            }

            if (!isset($meta['examples']) || !is_array($meta['examples']) || $meta['examples'] === []) {
                throw new InvalidArgumentException("DomainProvider for '{$domain}' intent '{$intent}' must have non-empty 'examples' array in intentMetadata.");
            }
        }

        // Check for intent conflicts
        foreach ($supportedIntents as $intent) {
            if (isset($this->intentToProvider[$intent])) {
                $existingDomain = $this->intentToDomain[$intent] ?? 'unknown';
                throw new InvalidArgumentException(
                    "Intent '{$intent}' is already registered by domain '{$existingDomain}'. "
                    . "Each intent must be handled by exactly one DomainProvider."
                );
            }
        }

        // Register the provider
        $this->providers[$domain] = $provider;

        // Register intent mappings
        foreach ($supportedIntents as $intent) {
            $this->intentToProvider[$intent] = $provider;
            $this->intentToDomain[$intent] = $domain;
            $this->intentMetadata[$intent] = $intentMetadata[$intent];
        }
    }

    /**
     * Get the provider that handles the given intent.
     *
     * @param string $intent
     * @return DomainProviderInterface|null
     */
    public function providerForIntent(string $intent): ?DomainProviderInterface
    {
        return $this->intentToProvider[$intent] ?? null;
    }

    /**
     * Get the domain name that owns the given intent.
     *
     * @param string $intent
     * @return string|null
     */
    public function intentToDomain(string $intent): ?string
    {
        return $this->intentToDomain[$intent] ?? null;
    }

    /**
     * Get all registered providers.
     *
     * @return array<string, DomainProviderInterface>
     */
    public function providers(): array
    {
        return $this->providers;
    }

    /**
     * Get metadata for a specific intent.
     *
     * @param string $intent
     * @return array{description: string, examples: array<string>}|null
     */
    public function intentMetadata(string $intent): ?array
    {
        return $this->intentMetadata[$intent] ?? null;
    }

    /**
     * Get metadata for all registered intents.
     *
     * @return array<string, array{description: string, examples: array<string>}>
     */
    public function allIntentMetadata(): array
    {
        return $this->intentMetadata;
    }

    /**
     * Check if an intent is registered.
     *
     * @param string $intent
     * @return bool
     */
    public function hasIntent(string $intent): bool
    {
        return isset($this->intentToProvider[$intent]);
    }

    /**
     * Get all registered intent names.
     *
     * @return array<int, string>
     */
    public function intentNames(): array
    {
        return array_keys($this->intentToProvider);
    }
}