<?php

namespace App\Services\Talent\Screening\V3\DTO;

use JsonSerializable;
use InvalidArgumentException;

class VerificationOutputDTO implements JsonSerializable
{
    public function __construct(
        public string $entity_id,
        public int $trust_score,
        public string $status,
        public AuditSummaryDTO $audit_summary,
        public array $verified_facts,
        public array $conflicts_detected,
        public ?string $curated_knowledge_snippet
    ) {
        $this->validate();
    }

    private function validate(): void
    {
        if ($this->trust_score < 0 || $this->trust_score > 100) {
            throw new InvalidArgumentException('trust_score must be between 0 and 100');
        }
        
        $validStatuses = ['APPROVED', 'REJECTED', 'NEEDS_MANUAL_AUDIT'];
        if (!in_array($this->status, $validStatuses, true)) {
            throw new InvalidArgumentException('status must be one of: ' . implode(', ', $validStatuses));
        }
        
        if ($this->audit_summary->total_claims_found < 0) {
            throw new InvalidArgumentException('total_claims_found must be >= 0');
        }
    }

    public function jsonSerialize(): array
    {
        return [
            'entity_id' => $this->entity_id,
            'trust_score' => $this->trust_score,
            'status' => $this->status,
            'audit_summary' => $this->audit_summary,
            'verified_facts' => $this->verified_facts,
            'conflicts_detected' => $this->conflicts_detected,
            'curated_knowledge_snippet' => $this->curated_knowledge_snippet,
        ];
    }

    public static function fromArray(array $data): self
    {
        $requiredKeys = [
            'entity_id', 'trust_score', 'status', 'audit_summary',
            'verified_facts', 'conflicts_detected', 'curated_knowledge_snippet'
        ];
        
        foreach ($requiredKeys as $key) {
            if (!array_key_exists($key, $data)) {
                throw new InvalidArgumentException("Missing required key: {$key}");
            }
        }
        
        // Reject extra keys (schema invariance)
        $extraKeys = array_diff(array_keys($data), $requiredKeys);
        if (!empty($extraKeys)) {
            throw new InvalidArgumentException('Extra keys not allowed: ' . implode(', ', $extraKeys));
        }
        
        return new self(
            entity_id: $data['entity_id'],
            trust_score: $data['trust_score'],
            status: $data['status'],
            audit_summary: AuditSummaryDTO::fromArray($data['audit_summary']),
            verified_facts: array_map(
                fn($f) => VerifiedFactDTO::fromArray($f),
                $data['verified_facts']
            ),
            conflicts_detected: array_map(
                fn($c) => ConflictDetectedDTO::fromArray($c),
                $data['conflicts_detected']
            ),
            curated_knowledge_snippet: $data['curated_knowledge_snippet'],
        );
    }
}
