<?php

namespace App\Services\Talent\Screening\V3\Contracts;

/**
 * Contract for source authority classification.
 */
interface SourceAuthorityInterface
{
    /**
     * Get the authority tier for a source URL/domain.
     * Returns 1 (highest) through 4 (lowest/noise).
     */
    public function getTier(string $sourceUrl): int;

    /**
     * Get the authority weight for a tier.
     * Tier 1: 1.0, Tier 2: 0.8, Tier 3: 0.4, Tier 4: 0.1
     */
    public function getWeight(int $tier): float;

    /**
     * Check if a source is considered noise (tier 4).
     */
    public function isNoise(string $sourceUrl): bool;
}
