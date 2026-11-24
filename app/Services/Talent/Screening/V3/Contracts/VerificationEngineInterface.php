<?php

namespace App\Services\Talent\Screening\V3\Contracts;

use App\Services\Talent\Screening\V3\DTO\VerificationOutputDTO;

/**
 * Contract for the v3.0 Deterministic Multi-Source Verification Engine.
 * 
 * Enforces hard constraints:
 * - Zero extrapolation: no facts outside input data
 * - Schema invariance: exact output structure
 * - Null handling: null for missing, never omit keys
 * - Pure JSON output: no markdown, no commentary
 */
interface VerificationEngineInterface
{
    /**
     * Process a raw multi-source dossier and produce verified output.
     * 
     * @param array $rawDossier Multi-source claims with source references
     * @param string $targetEntity Target entity identifier
     * @return VerificationOutputDTO Strict schema-compliant output
     */
    public function verify(array $rawDossier, string $targetEntity): VerificationOutputDTO;
}
