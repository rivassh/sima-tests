<?php

namespace App\Services\Talent\Screening\V3\Contracts;

/**
 * Contract for SIMA screening adapter.
 */
interface SimaScreeningAdapterInterface
{
    /**
     * Screen a candidate using v3.0 engine and return backward-compatible result.
     * 
     * @param array $payload SIMA screening payload
     * @return array Backward-compatible screening result
     */
    public function screen(array $payload): array;
}
