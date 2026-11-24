<?php

namespace App\Services\Talent\Screening\V3\Contracts;

/**
 * Contract for cross-validation of claims across sources.
 */
interface CrossValidationInterface
{
    /**
     * Validate claims against cross-source verification rules.
     * 
     * @param array $claims Atomic claims from fact isolation
     * @return array Verified facts with authority_weight and supporting_sources
     */
    public function validate(array $claims): array;
}
