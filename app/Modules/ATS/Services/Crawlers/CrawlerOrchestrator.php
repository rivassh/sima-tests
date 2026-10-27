<?php

namespace App\Modules\ATS\Services\Crawlers;

use App\Models\Candidate;
use App\Modules\ATS\Models\JobPost;
use App\Modules\ATS\Models\Application;
use App\Services\Talent\CandidateSourceFactory;
use App\Services\Talent\Crawlers\JobVisionCrawler;
use Illuminate\Support\Str;

class CrawlerOrchestrator
{
    protected array $crawlers = [
        'jobvision' => JobVisionCrawler::class,
    ];

    public function __construct(
        protected CandidateSourceFactory $sourceFactory,
    ) {
    }

    public function supportedSources(): array
    {
        return array_merge(
            array_keys($this->crawlers),
            $this->sourceFactory->supported()
        );
    }

    public function importCandidates(JobPost $jobPost, string $source = 'jobvision'): array
    {
        $source = strtolower(trim($source));
        $crawlerClass = $this->crawlers[$source] ?? null;

        if ($crawlerClass === null) {
            throw new \InvalidArgumentException("Unsupported source: {$source}");
        }

        $crawler = new $crawlerClass();

        $rawProfiles = $crawler->fetchCandidates();

        $sourceParser = $this->sourceFactory->make($source);

        $created = [];

        foreach ($rawProfiles as $rawProfile) {
            $parsed = $sourceParser->parse($rawProfile);

            $externalId = $parsed['external_id'] ?? Str::uuid()->toString();

            $candidate = Candidate::firstOrNew([
                'external_id' => $externalId,
                'source' => $source,
            ]);

            if (! $candidate->exists) {
                $candidate->id = Str::uuid()->toString();
            }

            $candidate->fill([
                'full_name' => $parsed['full_name'] ?? '',
                'skills' => $parsed['skills'] ?? [],
                'experience_years' => $this->calculateExperienceYears($parsed['experience'] ?? []),
                'raw_profile' => array_merge(
                    (array) ($candidate->raw_profile ?? []),
                    [
                        'experience' => $parsed['experience'] ?? [],
                        'education' => $parsed['education'] ?? [],
                        'public_profiles' => $parsed['public_profiles'] ?? [],
                        'raw_text' => $parsed['raw_text'] ?? '',
                    ]
                ),
            ])->save();

            $application = Application::firstOrNew([
                'job_post_id' => $jobPost->id,
                'candidate_id' => $candidate->id,
            ]);

            if (! $application->exists) {
                $application->id = Str::uuid()->toString();
            }

            $application->fill([
                'source' => $source,
                'status' => Application::STATUS_APPLIED,
                'parsed_profile' => json_encode($parsed),
            ])->save();

            $created[] = $application;
        }

        return $created;
    }

    protected function calculateExperienceYears(array $experience): int
    {
        $totalYears = 0;
        foreach ($experience as $entry) {
            $years = $entry['duration_years'] ?? $entry['duration'] ?? 0;
            $totalYears += (int) $years;
        }

        return $totalYears;
    }
}
