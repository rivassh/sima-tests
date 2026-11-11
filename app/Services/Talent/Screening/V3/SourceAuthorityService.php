<?php

namespace App\Services\Talent\Screening\V3;

use App\Services\Talent\Screening\V3\Contracts\SourceAuthorityInterface;

class SourceAuthorityService implements SourceAuthorityInterface
{
    private const TIER_1_DOMAINS = [
        'gov.registry',
        'labor.gov',
        'companies.gov',
        'official-registry',
        'national-registry',
    ];

    private const TIER_2_DOMAINS = [
        'linkedin.com',
        'github.com',
        'gitlab.com',
        'docs.',
        'developer.',
        'api.',
    ];

    private const TIER_3_DOMAINS = [
        'instagram.com',
        'facebook.com',
        'twitter.com',
        'x.com',
        'stackoverflow.com',
        'reddit.com',
        'medium.com',
        'blog.',
        'forum.',
    ];

    private const TIER_4_INDICATORS = [
        '404',
        'error',
        'cache',
        'webcache.googleusercontent.com',
        'spam',
        'fake',
    ];

    public function getTier(string $sourceUrl): int
    {
        $host = parse_url($sourceUrl, PHP_URL_HOST) ?? '';
        $host = strtolower($host);
        
        // Check Tier 1 - Official registries
        foreach (self::TIER_1_DOMAINS as $domain) {
            if (str_contains($host, $domain)) {
                return 1;
            }
        }
        
        // Check Tier 2 - Professional/Technical
        foreach (self::TIER_2_DOMAINS as $domain) {
            if (str_contains($host, $domain)) {
                return 2;
            }
        }
        
        // Check Tier 3 - Social/Blogs
        foreach (self::TIER_3_DOMAINS as $domain) {
            if (str_contains($host, $domain)) {
                return 3;
            }
        }
        
        // Check Tier 4 - Noise/Error pages
        foreach (self::TIER_4_INDICATORS as $indicator) {
            if (str_contains($host, $indicator) || str_contains($sourceUrl, $indicator)) {
                return 4;
            }
        }
        
        // Default to Tier 4 (noise) for unknown domains
        return 4;
    }

    public function getWeight(int $tier): float
    {
        return match ($tier) {
            1 => 1.0,
            2 => 0.8,
            3 => 0.4,
            4 => 0.1,
            default => 0.1,
        };
    }

    public function isNoise(string $sourceUrl): bool
    {
        return $this->getTier($sourceUrl) === 4;
    }
}
