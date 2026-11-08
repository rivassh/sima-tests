<?php

namespace App\Services\Integration\Saniran;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Saniran HRIS Data Sync Adapter.
 *
 * Synchronizes candidate data with the Saniran HRIS system.
 *
 * This adapter handles incremental syncs, bulk imports, and reconciliation
 * between the ســـیــمـا platform and the Saniran HRIS system.
 *
 * @package App\Services\Integration\Saniran
 */
interface SaniranSyncAdapter
{
    /**
     * Initialize the Saniran sync connection.
     *
     * @param array<string, mixed> $connectionConfig Connection configuration
     */
    public function initialize(array $connectionConfig): void;

    /**
     * Synchronize candidate data with Saniran HRIS.
     *
     * @param array<string, mixed> $candidates List of candidates to sync
     * @return array<string, mixed> Synchronization results
     */
    public function synchronize(array $candidates): array;

    /**
     * Bulk import candidates from Saniran to ســـیــمـا.
     *
     * @param array<string, mixed> $saniranData Saniran export data
     * @return array<string, mixed> Import results
     */
    public function bulkImport(array $saniranData): array;

    /**
     * Reconcile discrepancies between ســـیــمـا and Saniran.
     *
     * @param array<string, mixed> $discrepancies Issues to resolve
     * @return array<string, mixed> Reconciliation results
     */
    public function reconcile(array $discrepancies): array;
}