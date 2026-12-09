<?php

namespace App\Modules\Chat\Tools;

use App\Models\Candidate;
use App\Modules\Chat\Contracts\ToolInterface;

/**
 * CityLookupTool — city from candidates, fallback to location parse.
 *
 * Reads city column from candidates table.
 * Falls back to parsing location string when city is null.
 * General domain, read-only.
 */
class CityLookupTool implements ToolInterface
{
    public function name(): string
    {
        return 'city_lookup';
    }

    public function description(): string
    {
        return 'Look up the city for a candidate. First checks the city column in the candidates table; if null, parses the location string to extract the city.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'candidate_id' => [
                    'type' => 'string',
                    'description' => 'UUID of the candidate to look up.',
                ],
            ],
            'required' => ['candidate_id'],
        ];
    }

    public function isWrite(): bool
    {
        return false;
    }

    public function domain(): string
    {
        return 'general';
    }

    public function execute(array $arguments): array
    {
        $candidateId = (string) ($arguments['candidate_id'] ?? '');

        if (trim($candidateId) === '') {
            return [
                'city' => null,
                'source' => 'general',
                'error' => 'Empty candidate_id',
            ];
        }

        $candidate = Candidate::find($candidateId);

        if ($candidate === null) {
            return [
                'city' => null,
                'source' => 'general',
                'error' => 'Candidate not found',
            ];
        }

        // First try the city column
        $city = $candidate->city ?? null;

        if ($city !== null && trim($city) !== '') {
            return [
                'city' => trim($city),
                'source' => 'database',
            ];
        }

        // Fallback: parse location string
        $location = $candidate->location ?? '';
        $parsedCity = $this->parseCityFromLocation($location);

        if ($parsedCity !== null) {
            return [
                'city' => $parsedCity,
                'source' => 'parsed_from_location',
            ];
        }

        return [
            'city' => null,
            'source' => 'general',
            'message' => 'City not available for this candidate',
        ];
    }

    /**
     * Parse city from location string.
     * Location format examples: "Tehran, Iran", "Tehran", "Tehran Province, Iran"
     */
    private function parseCityFromLocation(string $location): ?string
    {
        $location = trim($location);
        if ($location === '') {
            return null;
        }

        // Split by comma and take the first part as city
        $parts = array_map('trim', explode(',', $location));
        $city = $parts[0] ?? null;

        if ($city !== null && trim($city) !== '') {
            return trim($city);
        }

        return null;
    }
}
