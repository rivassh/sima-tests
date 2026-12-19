<?php

namespace App\Services\Chat\Hashers;

class CanonicalHash
{
    public function hash(array $data): string
    {
        ksort($data);

        $canonical = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_NUMERIC_CHECK);

        return hash('sha256', $canonical);
    }
}
