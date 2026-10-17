<?php

namespace App\Services\Integration\Saniran;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SaniranSyncAdapter implements SaniranSyncAdapter
{
    protected string $baseUrl;
    protected string $apiKey;

    public function __construct(string $baseUrl, string $apiKey)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->apiKey = $apiKey;
    }

    public function initialize(array $connectionConfig): void
    {
        $this->baseUrl = rtrim($connectionConfig['base_url'] ?? $this->baseUrl, '/');
        $this->apiKey = $connectionConfig['api_key'] ?? $this->apiKey;
    }

    public function synchronize(array $candidates): array
    {
        $results = [
            'success' => [],
            'failed' => [],
        ];

        foreach ($candidates as $candidate) {
            try {
                $response = Http::withToken($this->apiKey)
                    ->post("{$this->baseUrl}/api/v1/candidates/sync", $candidate);

                if ($response->successful()) {
                    $results['success'][] = [
                        'candidate_id' => $candidate['candidate_id'] ?? null,
                        'saniran_id' => $response->json('id') ?? null,
                    ];
                } else {
                    Log::warning('Saniran sync failed for candidate', [
                        'candidate_id' => $candidate['candidate_id'] ?? null,
                        'status' => $response->status(),
                        'body' => $response->body(),
                    ]);
                    $results['failed'][] = [
                        'candidate_id' => $candidate['candidate_id'] ?? null,
                        'error' => 'Sync failed',
                        'status' => $response->status(),
                    ];
                }
            } catch (\Throwable $e) {
                Log::error('Saniran sync exception', [
                    'candidate_id' => $candidate['candidate_id'] ?? null,
                    'error' => $e->getMessage(),
                ]);
                $results['failed'][] = [
                    'candidate_id' => $candidate['candidate_id'] ?? null,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return [
            'synced_count' => count($results['success']),
            'failed_count' => count($results['failed']),
            'details' => $results,
            'synced_at' => now()->toISOString(),
        ];
    }

    public function bulkImport(array $saniranData): array
    {
        $results = [
            'success' => 0,
            'failed' => 0,
            'errors' => [],
        ];

        foreach ($saniranData as $index => $candidateData) {
            try {
                $response = Http::withToken($this->apiKey)
                    ->post("{$this->baseUrl}/api/v1/candidates/import", $candidateData);

                if ($response->successful()) {
                    $results['success']++;
                } else {
                    $results['failed']++;
                    $results['errors'][] = [
                        'index' => $index,
                        'error' => 'Import failed',
                        'status' => $response->status(),
                    ];
                }
            } catch (\Throwable $e) {
                $results['failed']++;
                $results['errors'][] = [
                    'index' => $index,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return [
            'total' => count($saniranData),
            'success_count' => $results['success'],
            'failed_count' => $results['failed'],
            'errors' => $results['errors'],
            'imported_at' => now()->toISOString(),
        ];
    }

    public function reconcile(array $discrepancies): array
    {
        $results = [
            'resolved' => [],
            'unresolved' => [],
        ];

        foreach ($discrepancies as $discrepancy) {
            try {
                $response = Http::withToken($this->apiKey)
                    ->post("{$this->baseUrl}/api/v1/reconcile", $discrepancy);

                if ($response->successful()) {
                    $results['resolved'][] = [
                        'id' => $discrepancy['id'] ?? null,
                        'status' => $response->json('status') ?? 'resolved',
                    ];
                } else {
                    Log::warning('Reconciliation failed', [
                        'id' => $discrepancy['id'] ?? null,
                        'status' => $response->status(),
                    ]);
                    $results['unresolved'][] = $discrepancy;
                }
            } catch (\Throwable $e) {
                Log::error('Reconciliation exception', [
                    'id' => $discrepancy['id'] ?? null,
                    'error' => $e->getMessage(),
                ]);
                $results['unresolved'][] = $discrepancy;
            }
        }

        return [
            'resolved_count' => count($results['resolved']),
            'unresolved_count' => count($results['unresolved']),
            'details' => $results,
            'reconciled_at' => now()->toISOString(),
        ];
    }
}
