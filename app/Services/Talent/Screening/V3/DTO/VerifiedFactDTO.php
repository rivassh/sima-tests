<?php

namespace App\Services\Talent\Screening\V3\DTO;

use JsonSerializable;
use InvalidArgumentException;

class VerifiedFactDTO implements JsonSerializable
{
    public function __construct(
        public string $attribute,
        public string $value,
        public float $authority_weight,
        public array $supporting_sources
    ) {
        if ($this->authority_weight < 0.1 || $this->authority_weight > 1.0) {
            throw new InvalidArgumentException('authority_weight must be between 0.1 and 1.0');
        }
        if (empty($this->supporting_sources)) {
            throw new InvalidArgumentException('supporting_sources must not be empty');
        }
    }

    public function jsonSerialize(): array
    {
        return [
            'attribute' => $this->attribute,
            'value' => $this->value,
            'authority_weight' => $this->authority_weight,
            'supporting_sources' => $this->supporting_sources,
        ];
    }

    public static function fromArray(array $data): self
    {
        $requiredKeys = ['attribute', 'value', 'authority_weight', 'supporting_sources'];
        foreach ($requiredKeys as $key) {
            if (!array_key_exists($key, $data)) {
                throw new InvalidArgumentException("Missing required key in verified_fact: {$key}");
            }
        }
        
        return new self(
            attribute: $data['attribute'],
            value: $data['value'],
            authority_weight: (float) $data['authority_weight'],
            supporting_sources: $data['supporting_sources'],
        );
    }
}
