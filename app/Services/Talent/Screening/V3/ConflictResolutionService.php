<?php

namespace App\Services\Talent\Screening\V3;

use App\Services\Talent\Screening\V3\Contracts\ConflictResolutionInterface;

class ConflictResolutionService implements ConflictResolutionInterface
{
    private const KEY_FIELDS = ['identity', 'full_name', 'company', 'title'];
    
    public function resolve(array $verifiedClaims): array
    {
        // Group verified claims by attribute
        $grouped = [];
        foreach ($verifiedClaims as $claim) {
            $attr = $claim['attribute'];
            if (!isset($grouped[$attr])) {
                $grouped[$attr] = [];
            }
            $grouped[$attr][] = $claim;
        }
        
        $verified = [];
        $conflicts = [];
        
        foreach ($grouped as $attribute => $claims) {
            if (count($claims) === 1) {
                // No conflict
                $verified[] = $claims[0];
                continue;
            }
            
            // Multiple claims for same attribute - resolve
            $resolution = $this->resolveAttribute($attribute, $claims);
            $verified[] = $resolution['accepted'];
            
            if ($resolution['conflict'] !== null) {
                $conflicts[] = $resolution['conflict'];
            }
        }
        
        return [
            'verified' => $verified,
            'conflicts' => $conflicts,
        ];
    }
    
    private function resolveAttribute(string $attribute, array $claims): array
    {
        // Sort by authority_weight descending
        usort($claims, fn($a, $b) => $b['authority_weight'] <=> $a['authority_weight']);
        
        $topClaim = $claims[0];
        $secondClaim = $claims[1] ?? null;
        
        // If top claim has strictly higher weight, it wins
        if ($secondClaim === null || $topClaim['authority_weight'] > $secondClaim['authority_weight']) {
            return [
                'accepted' => $topClaim,
                'conflict' => $secondClaim ? [
                    'attribute' => $attribute,
                    'rejected_value' => $secondClaim['value'],
                    'accepted_value' => $topClaim['value'],
                    'rationale' => $this->buildRationale($attribute, $topClaim, $secondClaim),
                ] : null,
            ];
        }
        
        // Equal weight - conflict for manual audit
        return [
            'accepted' => $topClaim, // Accept first as default
            'conflict' => [
                'attribute' => $attribute,
                'rejected_value' => $secondClaim['value'],
                'accepted_value' => $topClaim['value'],
                'rationale' => "Equal authority weight ({$topClaim['authority_weight']}) from independent sources for key field '$attribute' - requires manual audit",
            ],
        ];
    }
    
    private function buildRationale(string $attribute, array $accepted, array $rejected): string
    {
        $tierNames = [1 => 'Tier 1 (official)', 2 => 'Tier 2 (professional)', 3 => 'Tier 3 (social)', 4 => 'Tier 4 (noise)'];
        
        $acceptedTier = $this->weightToTier($accepted['authority_weight']);
        $rejectedTier = $this->weightToTier($rejected['authority_weight']);
        
        $isKeyField = in_array($attribute, self::KEY_FIELDS);
        $criticalNote = $isKeyField ? ' [KEY FIELD]' : '';
        
        if ($attribute === 'identity') {
            return "Critical identity conflict: {$tierNames[$acceptedTier]} source takes precedence over {$tierNames[$rejectedTier]}$criticalNote";
        }
        
        return "{$tierNames[$acceptedTier]} source takes precedence over {$tierNames[$rejectedTier]}$criticalNote";
    }
    
    private function weightToTier(float $weight): int
    {
        return match ($weight) {
            1.0 => 1,
            0.8 => 2,
            0.4 => 3,
            0.1 => 4,
            default => 4,
        };
    }
}
