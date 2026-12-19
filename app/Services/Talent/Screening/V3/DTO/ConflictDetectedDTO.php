<?php

namespace App\Services\Talent\Screening\V3\DTO;

use JsonSerializable;
use InvalidArgumentException;

class ConflictDetectedDTO implements JsonSerializable
{
    public function __construct(
        public string $attribute,
        public string $rejected_value,
        public string $accepted_value,
        public string $rationale
    ) {
        if (empty($this->rationale)) {
            throw new InvalidArgumentException('rationale must not be empty');
        }
    }

    public function jsonSerialize(): array
    {
        return [
            'attribute' => $this->attribute,
            'rejected_value' => $this->rejected_value,
            'accepted_value' => $this->accepted_value,
            'rationale' => $this->rationale,
        ];
    }

    public static function fromArray(array $data): self
    {
        $requiredKeys = ['attribute', 'rejected_value', 'accepted_value', 'rationale'];
        foreach ($requiredKeys as $key) {
            if (!array_key_exists($key, $data)) {
                throw new InvalidArgumentException("Missing required key in conflict: {$key}");
            }
        }
        
        return new self(
            attribute: $data['attribute'],
            rejected_value: $data['rejected_value'],
            accepted_value: $data['accepted_value'],
            rationale: $data['rationale'],
        );
    }
}
