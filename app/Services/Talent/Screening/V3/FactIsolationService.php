<?php

namespace App\Services\Talent\Screening\V3;

use App\Services\Talent\Screening\V3\Contracts\FactIsolationInterface;
use App\Services\Talent\Screening\V3\Contracts\SourceAuthorityInterface;

class FactIsolationService implements FactIsolationInterface
{
    public function __construct(
        private SourceAuthorityInterface $authority
    ) {}

    public function isolate(array $rawDossier): array
    {
        $claims = $rawDossier['claims'] ?? [];
        $isolated = [];
        
        foreach ($claims as $claim) {
            $attribute = $claim['attribute'] ?? '';
            $value = $claim['value'] ?? '';
            $source = $claim['source'] ?? '';
            
            if (empty($attribute) || empty($value)) {
                continue;
            }
            
            $tier = $this->authority->getTier($source);
            $weight = $this->authority->getWeight($tier);
            
            $isolated[] = [
                'attribute' => $attribute,
                'value' => (string) $value,
                'source_ref' => $source,
                'source_tier' => $tier,
                'authority_weight' => $weight,
            ];
        }
        
        return $isolated;
    }
}
