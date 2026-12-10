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
                } elseif (($crossSource = $this->findCrossSourceMatch($standardized, $source)) !== null) {
                    // Cross-source dedup (task-wbs-053): same person arrived via
                    // another source (e.g. LinkedIn vs JobVision) sharing a
                    // LinkedIn profile slug. Update the existing ATS row
                    // instead of creating a duplicate; keep its source key.
                    if ($crossSource->hash === $hash) {
                        $result['skipped']++;
                        $result['items'][] = ['index' => $index, 'status' => 'skipped', 'reason' => 'unchanged (cross-source)', 'external_id' => $externalId];

                        continue;
                    }
                    $mergedData = $data;
                    unset($mergedData['external_id'], $mergedData['source']);
                    $rawProfile = is_array($crossSource->raw_profile['public_profiles'] ?? null)
                        ? $crossSource->raw_profile : $mergedData['raw_profile'];
                    $rawProfile['cross_source_matches'][] = ['source' => $source, 'external_id' => $externalId];
                    $mergedData['raw_profile'] = $rawProfile;
                    $mergedData['hash'] = $hash;
                    $crossSource->fill($mergedData)->save();
                    $result['updated']++;
                    $status = 'updated';
                    $result['items'][] = ['index' => $index, 'status' => $status, 'external_id' => $externalId, 'matched_source' => $crossSource->source, 'matched_external_id' => $crossSource->external_id];

                    continue;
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

    /**
     * Normalized LinkedIn slugs from a public_profiles list.
     *
     * @param  array<int,mixed>  $publicProfiles
     * @return array<int,string>
     */
    public static function linkedinSlugs(array $publicProfiles): array
    {
        $slugs = [];
        foreach ($publicProfiles as $profile) {
            $url = is_array($profile) ? (string) ($profile['url'] ?? '') : (string) $profile;
            if (preg_match('~linkedin\.com/in/([A-Za-z0-9\-_%]+)~i', $url, $m)) {
                $slugs[] = strtolower(urldecode($m[1]));
            }
        }

        return array_values(array_unique($slugs));
    }

    /**
     * Find an ATS candidate from another source with a shared LinkedIn slug.
     *
     * @param  array<string,mixed>  $standardized
     */
    private function findCrossSourceMatch(array $standardized, string $source): ?Candidate
    {
        $slugs = self::linkedinSlugs(is_array($standardized['public_profiles'] ?? null) ? $standardized['public_profiles'] : []);
        if ($slugs === []) {
            return null;
        }

        $candidates = Candidate::where('source', '!=', $source)
            ->whereNotNull('raw_profile')
            ->get(['id', 'external_id', 'source', 'hash', 'raw_profile']);

        foreach ($candidates as $candidate) {
            $profiles = is_array($candidate->raw_profile['public_profiles'] ?? null)
                ? $candidate->raw_profile['public_profiles'] : [];
            if (array_intersect($slugs, self::linkedinSlugs($profiles)) !== []) {
                return $candidate;
            }
        }

        return null;
    }
}