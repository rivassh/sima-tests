<?php

namespace App\Modules\ATS\Services\Crawlers;

use App\Models\Candidate;
use App\Modules\ATS\Models\JobPost;
use App\Modules\ATS\Models\Application;
use App\Services\Talent\CandidateSourceFactory;
use App\Services\Talent\Crawlers\JobVisionCrawler;
use App\Services\Talent\Crawlers\JobinjaCrawler;
use Illuminate\Support\Str;

class CrawlerOrchestrator
{
    public function __construct(
        protected CandidateSourceFactory $sourceFactory,
    ) {
    }

    public function crawlAndCreateApplications(JobPost $jobPost, string $source = 'jobvision'): array
    {
        $crawlers = [
            'jobvision' => new JobVisionCrawler(),
            'jobinja' => new JobinjaCrawler(),
        ];

        $crawler = $crawlers[$source] ?? null;
        if ($crawler === null) {
            throw new \InvalidArgumentException("Unsupported source: {$source}");
        }

        $rawProfiles = $crawler->fetch($jobPost->title);

        $created = [];

        foreach ($rawProfiles as $rawProfile) {
            $parsed = $this->sourceFactory->make($source)->parse($rawProfile);

            $candidate = Candidate::firstOrNew([
                'external_id' => $parsed['external_id'] ?? Str::uuid()->toString(),
                'source' => $source,
            ]);

            if (! $candidate->exists) {
                $candidate->id = Str::uuid()->toString();
            }

            $candidate->fill([
                'full_name' => $parsed['full_name'] ?? '',
                'skills' => $parsed['skills'] ?? [],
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
                'parsed_profile' => $parsed,
            ])->save();

            $created[] = $application;
        }

        return $created;
    }
}
