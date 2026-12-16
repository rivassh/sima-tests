<?php

namespace App\Services\Talent\Screening\V3;

use App\Services\Talent\Screening\V3\Contracts\CrossValidationInterface;

class CrossValidationService implements CrossValidationInterface
{
    public function validate(array $claims): array
    {
        // Group claims by attribute+value
        $grouped = [];
        foreach ($claims as $claim) {
            // Skip tier-4 (noise) claims
            if ($claim['source_tier'] === 4) {
                continue;
            }
            
            $key = $claim['attribute'] . '|' . $claim['value'];
            if (!isset($grouped[$key])) {
                $grouped[$key] = [];
            }
            $grouped[$key][] = $claim;
        }
        
        $verified = [];
        
        foreach ($grouped as $key => $group) {
            $claim = $group[0]; // Representative claim
            
            // Check if this claim is verified
            if ($this->isVerified($claim, $claims)) {
                $verified[] = $this->buildVerifiedFact($claim, $group);
            }
        }
        
        return $verified;
    }
    
    private function isVerified(array $claim, array $allClaimsArray): bool
    {
        $attribute = $claim['attribute'];
        
        // Tier-1 is always verified
        if ($claim['source_tier'] === 1) {
            return true;
        }
        
        // Tier-2 needs >=2 independent sources with same value
        if ($claim['source_tier'] === 2) {
            return $this->hasIndependentTier2Support($attribute, $claim['value'], $allClaimsArray);
        }
        
        // Tier-3 alone is not verified
        return false;
    }
    
    private function hasIndependentTier2Support(string $attribute, string $value, array $allClaimsArray): bool
    {
        $supporting = array_filter($allClaimsArray, function($c) use ($attribute, $value) {
            return $c['attribute'] === $attribute 
                && $c['value'] === $value 
                && $c['source_tier'] === 2;
        });
        
        if (count($supporting) < 2) {
            return false;
        }
        
        // Check independence (different domains)
        $domains = [];
        foreach ($supporting as $c) {
            $host = parse_url($c['source_ref'], PHP_URL_HOST) ?? '';
            $domains[] = strtolower($host);
        }
        
        return count(array_unique($domains)) >= 2;
    }
    
    private function buildVerifiedFact(array $claim, array $group): array
    {
        $attribute = $claim['attribute'];
        $value = $claim['value'];
        
        // Collect all supporting sources for this attribute+value
        $supportingSources = array_map(
            fn($c) => $c['source_ref'],
            $group
        );
        
        return [
            'attribute' => $attribute,
            'value' => $value,
            'authority_weight' => $claim['authority_weight'],
            'supporting_sources' => $supportingSources,
        ];
    }
}
