<?php

declare(strict_types=1);

namespace App\Services\Talent\Contracts;

/**
 * CandidateSourceInterface
 *
 * Contract for parsing candidate profiles from external sources into
 * a standardized talent acquisition format. Each implementation resolves
 * dynamically via CandidateSourceFactory with zero core modification
 * required for new sources.
 *
 * @package App\Services\Talent\Contracts
 */
interface CandidateSourceInterface
{
    /**
     * Parse an external source payload into the standardized contract array.
     *
     * @param array $rawPayload The raw payload from the source provider
     *
     * @return array Standardized candidate profile:
     *           [
     *             'external_id' => string,
     *             'full_name' => string,
     *             'skills' => array<string>,
     *             'experience' => array,
     *             'education' => array,
     *             'public_profiles' => array,
     *             'raw_text' => string
     *           ]
     */
    public function parse(array $rawPayload): array;
}
