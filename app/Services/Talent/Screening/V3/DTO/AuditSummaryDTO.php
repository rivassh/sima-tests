<?php

namespace App\Services\Talent\Screening\V3\DTO;

use JsonSerializable;
use InvalidArgumentException;

class AuditSummaryDTO implements JsonSerializable
{
    public function __construct(
        public int $total_claims_found,
        public int $verified_claims_count,
        public int $conflicts_count,
        public string $dominant_source
    ) {
        if ($this->total_claims_found < 0) {
            throw new InvalidArgumentException('total_claims_found must be >= 0');
        }
        if ($this->verified_claims_count < 0) {
            throw new InvalidArgumentException('verified_claims_count must be >= 0');
        }
        if ($this->conflicts_count < 0) {
            throw new InvalidArgumentException('conflicts_count must be >= 0');
        }
    }

    public function jsonSerialize(): array
    {
        return [
            'total_claims_found' => $this->total_claims_found,
            'verified_claims_count' => $this->verified_claims_count,
            'conflicts_count' => $this->conflicts_count,
            'dominant_source' => $this->dominant_source,
        ];
    }

    public static function fromArray(array $data): self
    {
        $requiredKeys = ['total_claims_found', 'verified_claims_count', 'conflicts_count', 'dominant_source'];
        foreach ($requiredKeys as $key) {
            if (!array_key_exists($key, $data)) {
                throw new InvalidArgumentException("Missing required key in audit_summary: {$key}");
            }
        }
        
        return new self(
            total_claims_found: $data['total_claims_found'],
            verified_claims_count: $data['verified_claims_count'],
            conflicts_count: $data['conflicts_count'],
            dominant_source: $data['dominant_source'],
        );
    }
}
