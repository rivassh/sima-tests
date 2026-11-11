<?php

namespace App\Services\Talent\Screening\V3\Contracts;

/**
 * Contract for fact isolation from raw dossier.
 */
interface FactIsolationInterface
{
    /**
     * Parse raw dossier into atomic claims.
     * 
     * @param array $rawDossier Raw multi-source data
     * @return array Atomic claims with attribute, value, source_ref, source_tier, authority_weight
     */
    public function isolate(array $rawDossier): array;
}
