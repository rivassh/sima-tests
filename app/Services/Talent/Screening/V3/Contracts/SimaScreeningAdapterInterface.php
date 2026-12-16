<?php

namespace App\Services\Talent\Screening\V3\Contracts;

/**
 * Backward-compatible bridge between the SIMA screening flow and the v3.0
 * verification engine: accepts a SIMA dossier payload and returns the
 * legacy ScreeningResult array shape.
 */
interface SimaScreeningAdapterInterface
{
    /**
     * @param array<string, mixed> $payload SIMA screening payload
     * @return array<string, mixed> Backward-compatible screening result
     */
    public function screen(array $payload): array;
}
