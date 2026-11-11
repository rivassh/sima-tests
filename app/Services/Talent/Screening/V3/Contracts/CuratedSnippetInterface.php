<?php

namespace App\Services\Talent\Screening\V3\Contracts;

/**
 * Contract for generating curated knowledge snippet.
 */
interface CuratedSnippetInterface
{
    /**
     * Generate fact-only knowledge snippet from verified facts.
     * 
     * @param array $verifiedFacts Verified facts
     * @return string Fact-only snippet without hedging
     */
    public function generate(array $verifiedFacts): string;
}
