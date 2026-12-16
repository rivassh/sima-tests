<?php

declare(strict_types=1);

namespace App\Services\Talent;

use App\Services\Talent\Contracts\CandidateSourceInterface;
use App\Services\Talent\Sources\JobVisionSource;
use App\Services\Talent\Sources\PublicProfileSource;
use InvalidArgumentException;

/**
 * CandidateSourceFactory
 *
 * Dynamic resolver for candidate source parsers. Supports registering
 * additional sources without core modification.
 *
 * @package App\Services\Talent
 */
class CandidateSourceFactory
{
    /**
     * @var array<string, class-string<CandidateSourceInterface>>
     */
    protected array $sources = [
        'jobvision' => JobVisionSource::class,
        'jobvision_talent_pool' => JobVisionSource::class,
        'linkedin' => PublicProfileSource::class,
        'public_profile' => PublicProfileSource::class,
    ];

    /**
     * Resolve and instantiate a candidate source parser by source identifier.
     *
     * @param string $source Source identifier (e.g. 'jobvision', 'linkedin')
     *
     * @return CandidateSourceInterface
     *
     * @throws InvalidArgumentException if the source is unsupported
     */
    public function make(string $source): CandidateSourceInterface
    {
        $key = strtolower(trim($source));

        if (!array_key_exists($key, $this->sources)) {
            throw new InvalidArgumentException(
                "Unsupported candidate source: '{$source}'. Supported sources: " . implode(', ', array_keys($this->sources))
            );
        }

        return new $this->sources[$key]();
    }

    /**
     * Register a custom source parser without modifying core code.
     *
     * @param string $source Source identifier
     * @param class-string<CandidateSourceInterface> $implementation
     */
    public function register(string $source, string $implementation): void
    {
        $this->sources[strtolower(trim($source))] = $implementation;
    }

    /**
     * List all registered source identifiers.
     *
     * @return array<string>
     */
    public function supported(): array
    {
        return array_keys($this->sources);
    }
}
