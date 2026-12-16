<?php

namespace App\Services\Integration\Saniran;

interface SaniranSyncAdapter
{
    public function initialize(array $connectionConfig): void;
    public function synchronize(array $candidates): array;
    public function bulkImport(array $saniranData): array;
    public function reconcile(array $discrepancies): array;
}
