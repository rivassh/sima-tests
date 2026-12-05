<?php

namespace App\Services\Talent\Screening\V3;

use App\Services\Talent\Screening\V3\Contracts\ScoringInterface;

class ScoringService implements ScoringInterface
{
    private const KEY_FIELDS = ['identity', 'full_name', 'company', 'title'];
    
    public function calculate(array $verifiedFacts, array $conflicts): array
    {
        $trustScore = $this->calculateTrustScore($verifiedFacts);
        $status = $this->determineStatus($trustScore, $verifiedFacts, $conflicts);
        
        return [
            'trust_score' => $trustScore,
            'status' => $status,
        ];
    }
    
    private function calculateTrustScore(array $verifiedFacts): int
    {
        if (empty($verifiedFacts)) {
            return 0;
        }
        
        $totalWeight = 0;
        foreach ($verifiedFacts as $fact) {
            $totalWeight += $fact['authority_weight'];
        }
        
        $averageWeight = $totalWeight / count($verifiedFacts);
        $score = (int) round($averageWeight * 100);
        
        return max(0, min(100, $score));
    }
    
    private function determineStatus(int $trustScore, array $verifiedFacts, array $conflicts): string
    {
        // Check for critical identity conflict
        foreach ($conflicts as $conflict) {
            if ($conflict['attribute'] === 'identity') {
                return 'REJECTED';
            }
        }
        
        // Check for equal-weight conflicts in key fields
        foreach ($conflicts as $conflict) {
            if (in_array($conflict['attribute'], self::KEY_FIELDS)) {
                // Check if it's an equal-weight conflict (rationale contains "equal")
                if (stripos($conflict['rationale'], 'equal') !== false) {
                    return 'NEEDS_MANUAL_AUDIT';
                }
            }
        }
        
        // Score-based determination
        if ($trustScore < 40) {
            return 'REJECTED';
        }
        
        if ($trustScore > 75) {
            return 'APPROVED';
        }
        
        return 'NEEDS_MANUAL_AUDIT';
    }
}
