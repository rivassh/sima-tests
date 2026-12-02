<?php

declare(strict_types=1);

namespace App\Services\Talent\Pipeline;

use App\Models\Candidate;
use App\Services\Talent\CandidateSourceFactory;
use App\Services\Talent\DTO\CandidateProfileDTO;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * ProfileIngestionPipeline
 *
 * Source-agnostic pipeline that ingests raw external profile payloads,
 * normalizes them through the registered CandidateSourceInterface parser,
 * and persists them idempotently into the candidates table.
 *
 * Idempotency: a payload whose normalized content hash matches the stored
 * row is skipped; a changed payload updates the existing row; a new
 * external id creates a row. Per-item failures are isolated and reported
 * without aborting the batch.
 */
class ProfileIngestionPipeline
{
    public function __construct(private readonly CandidateSourceFactory $factory)
    {
    }

    /**
     * Ingest a single raw payload.
     *
     * @param array<string, mixed> $rawPayload
     * @return array<string, mixed>
     */
    public function ingest(string $source, array $rawPayload): array
    {
        return $this->ingestMany($source, [$rawPayload]);
    }

    /**
     * Ingest a batch of raw payloads for one source.
     *
     * @param array<int, array<string, mixed>> $rawPayloads
     * @return array<string, mixed>
     */
    public function ingestMany(string $source, array $rawPayloads): array
    {
        $parser = $this->factory->make($source);

        $result = [
            'source' => $source,
            'ingested' => 0,
            'updated' => 0,
            'skipped' => 0,
            'failed' => 0,
            'items' => [],
        ];

        foreach ($rawPayloads as $index => $rawPayload) {
            try {
                $standardized = $parser->parse((array) $rawPayload);
                $dto = CandidateProfileDTO::fromArray($standardized);

                $externalId = trim($dto->externalId);
                if ($externalId === '') {
                    $result['skipped']++;
                    $result['items'][] = ['index' => $index, 'status' => 'skipped', 'reason' => 'missing external id'];

                    continue;
                }

                $hash = hash(
                    'sha256',
                    json_encode($standardized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: ''
                );

                $data = $dto->toCandidateData();
                $data['source'] = $source;
                $data['hash'] = $hash;

                $rawProfile = is_array($data['raw_profile'] ?? null) ? $data['raw_profile'] : [];
                $rawProfile['provenance'] = $standardized['provenance'] ?? [];
                $rawProfile['requires_human_approval'] = (bool) ($standardized['requires_human_approval'] ?? false);
                $rawProfile['source_record_key'] = $standardized['source_record_key'] ?? null;
                $data['raw_profile'] = $rawProfile;

                if (!empty($standardized['location'])) {
                    $data['location'] = (string) $standardized['location'];
                }

                $existing = Candidate::where('external_id', $externalId)
                    ->where('source', $source)
                    ->first();

                if ($existing !== null && $existing->hash === $hash) {
                    $result['skipped']++;
                    $result['items'][] = ['index' => $index, 'status' => 'skipped', 'reason' => 'unchanged', 'external_id' => $externalId];

                    continue;
                }

                if ($existing !== null) {
                    $existing->fill($data)->save();
                    $result['updated']++;
                    $status = 'updated';
                } else {
                    Candidate::create(array_merge(['id' => Str::uuid()->toString()], $data));
                    $result['ingested']++;
                    $status = 'ingested';
                }

                $result['items'][] = ['index' => $index, 'status' => $status, 'external_id' => $externalId];
            } catch (Throwable $e) {
                $result['failed']++;
                $result['items'][] = ['index' => $index, 'status' => 'failed', 'reason' => $e->getMessage()];
                Log::warning('Profile ingestion item failed', [
                    'source' => $source,
                    'index' => $index,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $result;
    }
}