<?php

declare(strict_types=1);

namespace App\Services\Chat\Parsers\Normalizers;

interface NormalizerInterface
{
    public function normalize(array $data): array; // returns SIMA canonical shape
}