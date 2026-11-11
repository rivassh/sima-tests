<?php

namespace App\Services\Talent\Screening\V3\Contracts;

/**
 * Contract for trust scoring and status determination.
 */
interface ScoringInterface
{
    /**
     * Calculate trust score and determine status.
     * 
     * @param array $verifiedFacts Verified facts from cross-validation
     * @param array $conflicts Conflicts from conflict resolution
     * @return array ['trust_score' => int, 'status' => string]
     */
    public function calculate(array $verifiedFacts, array $conflicts): array;
}
