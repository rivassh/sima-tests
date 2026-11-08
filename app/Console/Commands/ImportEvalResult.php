<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Validation\Artifact\ArtifactSchemaValidator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Import evaluation results produced by the sima-nlp-worker.
 *
 * This is Step C of the ســـیــمـا offline artifact handshake:
 *
 *   Step A (server)      php artisan sima:export-pending-eval --job-id=1 --out=eval_input.json
 *   Step B (workstation) python run_eval.py --input=eval_input.json --output=eval_result.json
 *   Step C (server)      php artisan sima:import-eval-result eval_result.json
 *
 * The artifact is validated against the JSON Schema owned by the
 * `sima-nlp-worker` submodule before anything is persisted.
 */
class ImportEvalResult extends Command
{
    protected $signature = 'sima:import-eval-result
                            {input : Path to the eval_result.json artifact}
                            {--dry-run : Validate the artifact only, do not persist anything}';

    protected $description = 'Import sima-nlp-worker evaluation results into ســـیــمـا';

    public function handle(ArtifactSchemaValidator $validator): int
    {
        $inputPath = (string) $this->argument('input');

        if (! is_file($inputPath)) {
            $this->error("Input file not found: {$inputPath}");

            return self::FAILURE;
        }

        $artifact = json_decode((string) file_get_contents($inputPath), true);

        if (! is_array($artifact)) {
            $this->error('Input file does not contain a valid JSON object');

            return self::FAILURE;
        }

        $errors = $validator->validate($artifact, 'eval_result');

        if ($errors !== []) {
            $this->error('Artifact failed schema validation:');
            foreach ($errors as $error) {
                $this->line('  - '.$error);
            }

            return self::FAILURE;
        }

        $jobId = (string) ($artifact['job_id'] ?? '');
        $candidates = $artifact['candidates'] ?? [];
        $ranking = $artifact['ranking'] ?? [];

        $this->info(sprintf(
            'Validated artifact: job_id=%s, candidates=%d, ranked=%d',
            $jobId,
            count($candidates),
            count($ranking)
        ));

        if ($this->option('dry-run')) {
            $this->info('Dry run: validation passed, nothing persisted');

            return self::SUCCESS;
        }

        $rankByExternalId = [];

        foreach ($ranking as $entry) {
            $rankByExternalId[(string) $entry['external_id']] = [
                'rank' => (int) $entry['rank'],
                'score' => (float) $entry['score'],
            ];
        }

        $imported = 0;
        $failures = [];

        foreach ($candidates as $candidateData) {
            $externalId = (string) ($candidateData['external_id'] ?? '');

            try {
                $candidate = DB::table('candidates')
                    ->where('external_id', $externalId)
                    ->first();

                if (! $candidate) {
                    $failures[] = "Candidate not found: {$externalId}";

                    continue;
                }

                $score = (float) ($candidateData['score'] ?? 0);
                $rankEntry = $rankByExternalId[$externalId] ?? null;
                $rank = $rankEntry['rank'] ?? null;
                $shortlisted = $rank !== null && $rank <= 5;

                $reasoning = [
                    'matched_skills' => $candidateData['matched_skills'] ?? [],
                    'missing_skills' => $candidateData['missing_skills'] ?? [],
                    'score' => $rankEntry['score'] ?? $score,
                    'rank' => $rank,
                    'all_skills' => $candidateData['skills'] ?? [],
                    'experience_years' => $candidateData['experience_years'] ?? null,
                    'tokens' => $candidateData['tokens'] ?? 0,
                    'normalized_summary' => $candidateData['normalized_summary'] ?? null,
                    'processor' => $artifact['processor'] ?? null,
                    'job_id' => $jobId,
                ];

                DB::table('candidate_assessments')->insert([
                    'id' => (string) Str::uuid(),
                    'candidate_id' => $candidate->id,
                    'job_title' => $jobId,
                    'technical_score' => round($score / 100, 3),
                    'cultural_score' => 0.0,
                    'overall_score' => round($score / 100, 3),
                    'reasoning' => json_encode($reasoning, JSON_UNESCAPED_UNICODE),
                    'shortlisted' => $shortlisted,
                    'timestamp' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $candidateUpdate = [
                    'updated_at' => now(),
                ];

                if ($shortlisted) {
                    $candidateUpdate['status'] = 'shortlisted';
                }

                DB::table('candidates')
                    ->where('id', $candidate->id)
                    ->update($candidateUpdate);

                $imported++;
            } catch (\Throwable $e) {
                $failures[] = "Failed to import candidate {$externalId}: {$e->getMessage()}";
            }
        }

        $this->info("Imported {$imported} candidate assessments");

        if ($failures !== []) {
            $this->warn('Errors:');
            foreach ($failures as $failure) {
                $this->line('  - '.$failure);
            }
        }

        if ($imported > 0) {
            $this->reportTopRanking($jobId);
        }

        return $failures === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Print the top ranked candidates for the job.
     */
    protected function reportTopRanking(string $jobId): void
    {
        $top = DB::table('candidate_assessments')
            ->where('job_title', $jobId)
            ->where('shortlisted', true)
            ->orderByDesc('overall_score')
            ->limit(5)
            ->get();

        $this->info("Top candidates for job {$jobId}:");

        foreach ($top as $index => $assessment) {
            $candidate = DB::table('candidates')
                ->where('id', $assessment->candidate_id)
                ->first();

            $name = $candidate->full_name ?? $assessment->candidate_id;

            $this->line(sprintf(
                '  #%d %s (score: %.1f%%)',
                $index + 1,
                $name,
                (float) $assessment->overall_score * 100
            ));
        }
    }
}
