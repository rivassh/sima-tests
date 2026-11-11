<?php

namespace App\Services\Talent\Screening\V3\Contracts;

/**
 * Contract for conflict resolution between claims.
 */
interface ConflictResolutionInterface
{
    /**
     * Resolve conflicts between claims for the same attribute.
     * 
     * @param array $verifiedClaims Already cross-validated claims
     * @return array ['verified' => [...], 'conflicts' => [...]]
     */
    public function resolve(array $verifiedClaims): array;
}
