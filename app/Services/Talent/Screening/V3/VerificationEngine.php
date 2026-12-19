<?php

namespace App\Services\Talent\Screening\V3;

use App\Services\Talent\Screening\V3\Contracts\VerificationEngineInterface;
use App\Services\Talent\Screening\V3\Contracts\FactIsolationInterface;
use App\Services\Talent\Screening\V3\Contracts\CrossValidationInterface;
use App\Services\Talent\Screening\V3\Contracts\ConflictResolutionInterface;
use App\Services\Talent\Screening\V3\Contracts\ScoringInterface;
use App\Services\Talent\Screening\V3\Contracts\CuratedSnippetInterface;
use App\Services\Talent\Screening\V3\DTO\VerificationOutputDTO;
use App\Services\Talent\Screening\V3\DTO\AuditSummaryDTO;

class VerificationEngine implements VerificationEngineInterface
{
    public function __construct(
        private FactIsolationInterface $isolator,
        private CrossValidationInterface $validator,
        private ConflictResolutionInterface $resolver,
        private ScoringInterface $scorer,
        private CuratedSnippetInterface $snippetGenerator
    ) {}
    
    public function verify(array $rawDossier, string $targetEntity): VerificationOutputDTO
    {
        // Phase 1: Fact Isolation
        $atomicClaims = $this->isolator->isolate($rawDossier);
        $totalClaimsFound = count($atomicClaims);
        
        // Phase 2: Cross-Validation
        $verifiedClaims = $this->validator->validate($atomicClaims);
        
        // Phase 3: Conflict Resolution
        $resolution = $this->resolver->resolve($verifiedClaims);
        $finalVerified = $resolution['verified'];
        $conflicts = $resolution['conflicts'];
        
        // Phase 4: Scoring
        $scoreResult = $this->scorer->calculate($finalVerified, $conflicts);
        
        // Phase 5: Curated Snippet
        $snippet = $this->snippetGenerator->generate($finalVerified);
        
        // Build output DTO
        $auditSummary = new AuditSummaryDTO(
            total_claims_found: $totalClaimsFound,
            verified_claims_count: count($finalVerified),
            conflicts_count: count($conflicts),
            dominant_source: $this->determineDominantSource($finalVerified)
        );
        
        // Convert to DTOs
        $verifiedFactsDTO = array_map(
            fn($f) => \App\Services\Talent\Screening\V3\DTO\VerifiedFactDTO::fromArray($f),
            $finalVerified
        );
        
        $conflictsDTO = array_map(
            fn($c) => \App\Services\Talent\Screening\V3\DTO\ConflictDetectedDTO::fromArray($c),
            $conflicts
        );
        
        return new VerificationOutputDTO(
            entity_id: $targetEntity,
            trust_score: $scoreResult['trust_score'],
            status: $scoreResult['status'],
            audit_summary: $auditSummary,
            verified_facts: $verifiedFactsDTO,
            conflicts_detected: $conflictsDTO,
            curated_knowledge_snippet: $snippet
        );
    }
    
    private function determineDominantSource(array $verifiedFacts): string
    {
        if (empty($verifiedFacts)) {
            return 'none';
        }
        
        $tierCounts = [1 => 0, 2 => 0, 3 => 0, 4 => 0];
        
        foreach ($verifiedFacts as $fact) {
            $tier = $this->weightToTier($fact['authority_weight']);
            $tierCounts[$tier]++;
        }
        
        // Find highest tier with count > 0
        for ($tier = 1; $tier <= 4; $tier++) {
            if ($tierCounts[$tier] > 0) {
                return match ($tier) {
                    1 => 'tier_1_official_registry',
                    2 => 'tier_2_linkedin',
                    3 => 'tier_3_social',
                    4 => 'tier_4_noise',
                    default => 'none',
                };
            }
        }
        
        return 'none';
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
