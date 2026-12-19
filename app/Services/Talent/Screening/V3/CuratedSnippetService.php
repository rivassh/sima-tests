<?php

namespace App\Services\Talent\Screening\V3;

use App\Services\Talent\Screening\V3\Contracts\CuratedSnippetInterface;

class CuratedSnippetService implements CuratedSnippetInterface
{
    private const HEDGING_WORDS = [
        'probably', 'likely', 'possibly', 'may', 'might', 'could',
        'appears', 'seems', 'suggests', 'indicates', 'presumably',
        'allegedly', 'reportedly', 'supposedly'
    ];
    
    public function generate(array $verifiedFacts): string
    {
        if (empty($verifiedFacts)) {
            return 'No verifiable information found for this entity.';
        }
        
        $parts = [];
        
        foreach ($verifiedFacts as $fact) {
            $attribute = $fact['attribute'];
            $value = $fact['value'];
            
            $phrase = $this->formatFact($attribute, $value);
            if ($phrase) {
                $parts[] = $phrase;
            }
        }
        
        if (empty($parts)) {
            return 'No verifiable information found for this entity.';
        }
        
        $snippet = implode('; ', $parts) . '.';
        
        // Final safety check - remove any hedging words that might have slipped in
        $snippet = $this->removeHedging($snippet);
        
        return $snippet;
    }
    
    private function formatFact(string $attribute, string $value): string
    {
        return match ($attribute) {
            'full_name' => "$value",
            'title' => "works as $value",
            'company' => "at $value",
            'experience_years' => "with $value years of experience",
            'skills' => "skilled in $value",
            'education_level' => "holds $value",
            'location' => "based in $value",
            default => "$attribute: $value",
        };
    }
    
    private function removeHedging(string $text): string
    {
        foreach (self::HEDGING_WORDS as $word) {
            // Replace whole words only
            $text = preg_replace('/\b' . preg_quote($word, '/') . '\b/i', '', $text);
        }
        
        // Clean up double spaces and leading/trailing spaces
        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);
        
        return $text;
    }
}
