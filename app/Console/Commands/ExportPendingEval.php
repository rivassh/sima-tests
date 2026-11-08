<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Validation\Artifact\ArtifactSchemaValidator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Export pending evaluations to a JSON artifact for offline NLP processing.
 *
 * This is Step A of the ســـیــمـا offline artifact handshake:
 *
 *   Step A (server)      php artisan sima:export-pending-eval --job-id=1 --out=eval_input.json
 *   Step B (workstation) python run_eval.py --input=eval_input.json --output=eval_result.json
 *   Step C (server)      php artisan sima:import-eval-result eval_result.json
 *
 * The artifact is validated against the JSON Schema owned by the
 * `sima-nlp-worker` submodule before it is written, so a malformed export can
 * never reach the workstation.
 */
class ExportPendingEval extends Command
{
    protected $signature = 'sima:export-pending-eval
                            {--job-id= : Job ID (job_posts.id or job_posts.external_id) to evaluate}
                            {--out=eval_input.json : Output file path}
                            {--limit=100 : Maximum candidates to include}
                            {--status=pending : Screening status to export (pending, processing, failed, all)}';

    protected $description = 'Export job + pending candidates as eval_input.json for sima-nlp-worker';

    public function handle(ArtifactSchemaValidator $validator): int
    {
        $jobId = $this->option('job-id');
        $outPath = (string) $this->option('out');
        $limit = (int) $this->option('limit');
        $status = (string) $this->option('status');

        if ($jobId === '' || $jobId === null) {
            $this->error('--job-id is required');

            return self::FAILURE;
        }

        $job = DB::table('job_posts')
            ->where(function ($query) use ($jobId) {
                $query->where('id', $jobId)->orWhere('external_id', $jobId);
            })
            ->first();

        if (! $job) {
            $this->error("Job post not found: {$jobId}");

            return self::FAILURE;
        }

        $candidates = $this->pendingCandidates($job, $status, $limit);

        if ($candidates->isEmpty()) {
            $this->warn("No candidates with status '{$status}' found for job {$jobId}");

            return self::FAILURE;
        }

        $artifact = $this->buildArtifact($job, $candidates);

        $errors = $validator->validate($artifact, 'eval_input');

        if ($errors !== []) {
            $this->error('Generated artifact failed schema validation:');
            foreach ($errors as $error) {
                $this->line('  - '.$error);
            }

            return self::FAILURE;
        }

        $outputDir = dirname($outPath);

        if ($outputDir !== '' && ! is_dir($outputDir)) {
            mkdir($outputDir, 0755, true);
        }

        $encoded = json_encode(
            $artifact,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        if (file_put_contents($outPath, $encoded) === false) {
            $this->error("Failed to write artifact to {$outPath}");

            return self::FAILURE;
        }

        $this->info("Exported artifact to {$outPath} ({$candidates->count()} candidates)");

        return self::SUCCESS;
    }

    /**
     * Load the candidates awaiting evaluation for the given job.
     *
     * Screening results are the source of truth for "pending" work; a
     * candidate that has no screening row yet is picked up through a
     * source-scoped join so freshly crawled applicants are not skipped.
     */
    protected function pendingCandidates(object $job, string $status, int $limit)
    {
        $query = DB::table('candidates')
            ->leftJoin('screening_results', function ($join) {
                $join->on('screening_results.external_id', '=', 'candidates.external_id')
                    ->on('screening_results.source', '=', 'candidates.source');
            })
            ->whereNull('candidates.deleted_at')
            ->where('candidates.status', '!=', 'archived')
            ->select([
                'candidates.id',
                'candidates.external_id',
                'candidates.full_name',
                'candidates.source',
                'candidates.email',
                'candidates.phone',
                'candidates.location',
                'candidates.skills',
                'candidates.experience_years',
                'candidates.education_level',
                'candidates.raw_profile',
                'screening_results.status as screening_status',
            ]);

        if ($status !== 'all') {
            $query->where(function ($inner) use ($status) {
                $inner->where('screening_results.status', '=', $status)
                    ->orWhereNull('screening_results.status');
            });
        }

        return $query->limit($limit)->get();
    }

    /**
     * Build the `sima.eval.input` artifact payload.
     */
    protected function buildArtifact(object $job, $candidates): array
    {
        $jobData = [
            'external_id' => $job->external_id ?? null,
            'title' => (string) $job->title,
            'company' => $job->company ?? null,
            'location' => $job->location ?? null,
            'source' => (string) $job->source,
            'description' => $job->description ?? null,
            'required_skills' => $this->decodeList($job->skills ?? null),
            'min_experience_years' => $job->experience_years !== null ? (int) $job->experience_years : null,
            'employment_type' => $job->employment_type ?? null,
        ];

        $candidateData = $candidates->map(function ($c) {
            $rawProfile = $this->decodeMap($c->raw_profile ?? null);
            $candidateSkills = $this->decodeList($c->skills ?? null);
            $experience = $this->decodeList($rawProfile['experience'] ?? null);

            $rawText = trim(implode(' ', array_filter([
                (string) ($rawProfile['raw_text'] ?? ''),
                implode(' ', array_filter($candidateSkills)),
                $experience ? json_encode($experience, JSON_UNESCAPED_UNICODE) : '',
            ])));

            if ($rawText === '') {
                $rawText = trim(implode(' ', array_filter([
                    implode(' ', array_filter($candidateSkills)),
                    (string) ($c->full_name ?? ''),
                    $c->experience_years ? "experience {$c->experience_years} years" : '',
                ])));
            }

            return [
                'external_id' => (string) $c->external_id,
                'full_name' => (string) ($c->full_name ?? ''),
                'source' => (string) ($c->source ?? 'unknown'),
                'email' => $c->email ?? null,
                'phone' => $c->phone ?? null,
                'location' => $c->location ?? null,
                'declared_skills' => $candidateSkills,
                'experience_years' => $c->experience_years !== null ? (int) $c->experience_years : null,
                'education_level' => $c->education_level ?? null,
                'raw_text' => $rawText,
            ];
        })->all();

        return [
            'schema_version' => '1.0',
            'artifact_type' => 'sima.eval.input',
            'job_id' => (string) $job->id,
            'generated_at' => now()->toIso8601String(),
            'job' => $jobData,
            'candidates' => $candidateData,
        ];
    }

    /**
     * Decode a jsonb column that may arrive as an array, a JSON string, or null.
     */
    protected function decodeList(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter($value, 'is_scalar'));
        }

        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? array_values(array_filter($decoded, 'is_scalar')) : [];
        }

        return [];
    }

    /**
     * Decode a jsonb column that may arrive as a map, a JSON string, or null.
     */
    protected function decodeMap(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }
}
