<?php

declare(strict_types=1);

namespace App\Services\Talent\Crawlers;

use App\Models\Candidate;
use App\Exceptions\JobVisionTokenExpiredException;
use App\Services\Talent\Sources\JobVisionSource;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * JobVisionTalentPoolCrawler
 *
 * Crawls candidates from the JobVision talent pool (folder 126099).
 * The talent pool contains ~33,000 candidates that the employer has access to.
 *
 * Flow:
 * 1. Get all CV IDs from folder 126099 using GetListOfFolderItems
 * 2. Batch CV IDs and get summaries via GetListOfCvSummariesAndMetadata
 * 3. Parse summary data into candidate profiles
 * 4. Persist as Candidate records
 */
class JobVisionTalentPoolCrawler
{
    private const FOLDER_ID = 126099;
    private const BATCH_SIZE = 50;

    public function __construct(
        private JobVisionApiClient $apiClient,
        private JobVisionSource $source,
        private JobVisionProgressTracker $progressTracker
    ) {}

    /**
     * Crawl all candidates from the talent pool folder.
     *
     * @param int|null $limit Maximum number of candidates to process (null = no limit)
     * @param bool $dryRun If true, skip database persistence
     * @param int $batchSize Number of candidates to process per batch (default 50)
     * @return array{success: bool, total_stored: int, total_failed: int, total_processed: int, error?: string}
     */
    public function crawlAll(?int $limit = null, bool $dryRun = false, int $batchSize = 50): array
    {
        Log::info('Starting talent pool crawl', ['folder_id' => self::FOLDER_ID, 'limit' => $limit, 'dry_run' => $dryRun, 'batch_size' => $batchSize]);

        // Step 1: Get all CV IDs from the folder
        $cvIds = $this->getAllCvIdsFromFolder();
        $totalCvIds = count($cvIds);

        if ($limit !== null && $limit > 0) {
            $cvIds = array_slice($cvIds, 0, $limit);
        }

        $totalCvIds = count($cvIds);

        if ($totalCvIds === 0) {
            Log::warning('No CV IDs found in talent pool folder', ['folder_id' => self::FOLDER_ID]);
            return [
                'success' => true,
                'total_stored' => 0,
                'total_failed' => 0,
                'total_processed' => 0,
            ];
        }

        Log::info('Found CV IDs in talent pool', [
            'folder_id' => self::FOLDER_ID,
            'total_cv_ids' => $totalCvIds,
        ]);

        // Initialize progress tracker
        $this->progressTracker->update(0, $totalCvIds);

        $totalStored = 0;
        $totalFailed = 0;
        $processed = 0;

        // Step 2: Process in batches
        foreach (array_chunk($cvIds, $batchSize) as $batchIndex => $batchCvIds) {
            $result = $this->processBatch($batchCvIds, $dryRun);

            $totalStored += $result['stored'] ?? 0;
            $totalFailed += $result['failed'] ?? 0;
            $processed += count($batchCvIds);

            // Update progress
            $remaining = max(0, $totalCvIds - $processed);
            $this->progressTracker->update($processed, $remaining);

            Log::info('Talent pool batch processed', [
                'batch' => $batchIndex + 1,
                'batch_size' => count($batchCvIds),
                'stored' => $result['stored'] ?? 0,
                'failed' => $result['failed'] ?? 0,
                'total_stored' => $totalStored,
                'total_failed' => $totalFailed,
                'remaining' => $remaining,
            ]);

            // Small delay to avoid rate limiting
            if ($batchIndex % 10 === 9) {
                usleep(100000); // 100ms
            }
        }

        Log::info('Talent pool crawl completed', [
            'total_cv_ids' => $totalCvIds,
            'total_stored' => $totalStored,
            'total_failed' => $totalFailed,
        ]);

        return [
            'success' => true,
            'total_stored' => $totalStored,
            'total_failed' => $totalFailed,
            'total_processed' => $processed,
        ];
    }

    /**
     * Get all CV IDs from the talent pool folder.
     *
     * The API returns all CV IDs in one response (no pagination for folder items).
     *
     * @return array<int>
     */
    private function getAllCvIdsFromFolder(): array
    {
        try {
            $cvIds = $this->apiClient->getFolderItems(self::FOLDER_ID, '');

            return array_values(array_unique(array_filter($cvIds, 'is_numeric')));

        } catch (JobVisionTokenExpiredException $e) {
            Log::error('JobVision token is missing or expired. Run `php artisan jobvision:set-token` to configure credentials.', [
                'folder_id' => self::FOLDER_ID,
                'error' => $e->getMessage(),
            ]);
            return [];

        } catch (\Exception $e) {
            Log::error('Error getting folder items', ['error' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * Process a batch of CV IDs.
     *
     * @param array<int> $cvIds
     * @param bool $dryRun
     * @return array{stored: int, failed: int}
     */
    private function processBatch(array $cvIds, bool $dryRun = false): array
    {
        $stored = 0;
        $failed = 0;

        try {
            $summaries = $this->apiClient->getCvSummaries($cvIds);

            foreach ($summaries as $summary) {
                try {
                    if (!$dryRun) {
                        if (!$this->persistCandidateFromSummary($summary)) {
                            $failed++;
                        } else {
                            $stored++;
                        }
                    } else {
                        // In dry-run mode, count as stored for reporting
                        $stored++;
                    }
                } catch (\Exception $e) {
                    $failed++;
                    Log::warning('Failed to persist candidate from summary', [
                        'cv_id' => $summary['cvId'] ?? 'unknown',
                        'error' => $e->getMessage(),
                    ]);
                }
            }

        } catch (\Exception $e) {
            Log::error('Error processing batch', [
                'cv_ids' => $cvIds,
                'error' => $e->getMessage(),
            ]);
            $failed = count($cvIds);
        }

        return ['stored' => $stored, 'failed' => $failed];
    }

    /**
     * Persist a candidate from CV summary data.
     *
     * @param array<string, mixed> $summary
     * @return bool
     */
    private function persistCandidateFromSummary(array $summary): bool
    {
        $cvId = $summary['cvId'] ?? null;
        $trackingCode = $summary['trackingCode'] ?? null;

        if (!$cvId) {
            return false;
        }

        $externalId = (string) $cvId;

        // Build payload from CV summary
        $payload = $this->buildPayloadFromSummary($summary);

        // Parse through JobVisionSource
        $profile = $this->source->parse($payload);

        $candidate = Candidate::firstOrNew([
            'external_id' => $externalId,
            'source' => 'jobvision_talent_pool',
        ]);

        if (!$candidate->exists) {
            $candidate->id = (string) Str::uuid();
        }

        $candidate->fill([
            'full_name' => $profile['full_name'] ?? '',
            'first_name' => $payload['personal_info']['first_name'] ?? null,
            'last_name' => $payload['personal_info']['last_name'] ?? null,
            'email' => $payload['personal_info']['email'] ?? null,
            'phone' => $payload['personal_info']['phone'] ?? null,
            'location' => $payload['personal_info']['location'] ?? null,
            'status' => Candidate::STATUS_APPLIED, // Talent pool candidates are treated as applied/available
            'board_status' => 'Talent Pool',
            'job_post_id' => null,
            'skills' => $profile['skills'] ?? [],
            'experience_years' => $this->extractExperienceYears($profile),
            'education_level' => $this->extractEducationLevel($profile),
            'raw_profile' => [
                'raw_text' => $profile['raw_text'] ?? '',
                'experience' => $profile['experience'] ?? [],
                'education' => $profile['education'] ?? [],
                'public_profiles' => $profile['public_profiles'] ?? [],
                'cv_summary' => $summary,
                'tracking_code' => $trackingCode,
                'folder_id' => self::FOLDER_ID,
                'is_accessible' => $summary['isAccessible'] ?? false,
                'cv_filled_percent' => $summary['cvFilledPercent'] ?? null,
                'last_activity_time' => $summary['lastActivityTime'] ?? null,
                'last_update_time' => $summary['lastUpdateTime'] ?? null,
            ],
        ])->save();

        return true;
    }

    /**
     * Build candidate payload from CV summary.
     *
     * @param array<string, mixed> $summary
     * @return array<string, mixed>
     */
    private function buildPayloadFromSummary(array $summary): array
    {
        $basicInfo = $summary['basicInfo'] ?? [];
        $contactData = $summary['contactData'] ?? [];
        $educationInfo = $summary['educationInfo'] ?? [];

        $fullName = $basicInfo['fullName']['titleFa'] ?? '';
        $firstName = $basicInfo['firstName']['titleFa'] ?? '';
        $lastName = $basicInfo['lastName']['titleFa'] ?? '';

        // Extract skills from available data
        $skills = $this->extractSkillsFromSummary($summary);

        // Build work history from available data
        $workHistory = $this->extractWorkHistoryFromSummary($summary);

        // Build education history
        $educationHistory = $this->extractEducationHistoryFromSummary($summary);

        // Build resume text
        $resumeText = $this->buildResumeTextFromSummary($summary);

        return [
            'candidate_id' => (string) ($summary['cvId'] ?? ''),
            'personal_info' => [
                'full_name' => $fullName,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $contactData['email'] ?? null,
                'phone' => $contactData['mobileNumber'] ?? $contactData['phoneNumber'] ?? null,
                'location' => $summary['address'] ?? ($basicInfo['residenceCity']['titleFa'] ?? $basicInfo['residenceCity']['titleEn'] ?? $basicInfo['residenceCity']['title'] ?? null),
            ],
            'skills' => $skills,
            'work_history' => $workHistory,
            'education_history' => $educationHistory,
            'public_profiles' => $this->extractPublicProfilesFromSummary($summary),
            'resume_text' => $resumeText,
        ];
    }

    /**
     * Extract skills from CV summary.
     */
    private function extractSkillsFromSummary(array $summary): array
    {
        $skills = [];

        // From total work experiences in job categories
        foreach ($summary['listOfTotalWorkExperiencesInJobCategories'] ?? [] as $entry) {
            // jobCategory is an object with title, or we have jobCategoryId
            $title = $entry['jobCategory']['title'] ?? $entry['jobCategoryId'] ?? null;
            if ($title) {
                $skills[] = (string) $title;
            }
        }

        // From last work experience
        $lastWorkTitle = $summary['lastWorkExperienceTitle'] ?? null;
        if (is_array($lastWorkTitle)) {
            $lastWorkTitle = $lastWorkTitle['titleFa'] ?? $lastWorkTitle['titleEn'] ?? null;
        }
        if ($lastWorkTitle) {
            $skills[] = (string) $lastWorkTitle;
        }

        // From last education
        $lastEducationTitle = $summary['lastEducationTitle'] ?? null;
        if (is_array($lastEducationTitle)) {
            $lastEducationTitle = $lastEducationTitle['titleFa'] ?? $lastEducationTitle['titleEn'] ?? null;
        }
        if ($lastEducationTitle) {
            $skills[] = (string) $lastEducationTitle;
        }

        return array_values(array_unique(array_filter($skills)));
    }

    /**
     * Extract work history from CV summary.
     */
    private function extractWorkHistoryFromSummary(array $summary): array
    {
        $history = [];

        // Total work experience in job categories
        foreach ($summary['listOfTotalWorkExperiencesInJobCategories'] ?? [] as $entry) {
            $title = $entry['jobCategory']['title'] ?? $entry['jobCategoryId'] ?? '';
            $history[] = [
                'title' => (string) $title,
                'company' => '',
                'start_date' => '',
                'end_date' => '',
                'duration_years' => (float) ($entry['totalWorkExperiencesInJobCategory'] ?? $entry['totalYears'] ?? 0),
                'description' => '',
            ];
        }

        // Last work experience title
        $lastWorkTitle = $summary['lastWorkExperienceTitle'] ?? null;
        if (is_array($lastWorkTitle)) {
            $lastWorkTitle = $lastWorkTitle['titleFa'] ?? $lastWorkTitle['titleEn'] ?? '';
        }
        if ($lastWorkTitle) {
            $history[] = [
                'title' => (string) $lastWorkTitle,
                'company' => '',
                'start_date' => '',
                'end_date' => '',
                'duration_years' => 0,
                'description' => 'Last known position',
            ];
        }

        return $history;
    }

    /**
     * Extract education history from CV summary.
     */
    private function extractEducationHistoryFromSummary(array $summary): array
    {
        $history = [];

        $educationInfo = $summary['educationInfo'] ?? [];
        if (is_array($educationInfo)) {
            foreach ($educationInfo as $entry) {
                $history[] = [
                    'degree' => $entry['educationLevel']['title'] ?? $entry['degree'] ?? '',
                    'institution' => $entry['universityName'] ?? $entry['school'] ?? '',
                    'field_of_study' => $entry['educationField']['title'] ?? $entry['field'] ?? '',
                    'start_date' => '',
                    'end_date' => '',
                    'graduation_date' => '',
                ];
            }
        }

        // Last education title
        $lastEducationTitle = $summary['lastEducationTitle'] ?? null;
        if (is_array($lastEducationTitle)) {
            $lastEducationTitle = $lastEducationTitle['titleFa'] ?? $lastEducationTitle['titleEn'] ?? '';
        }
        if ($lastEducationTitle && empty($history)) {
            $history[] = [
                'degree' => (string) $lastEducationTitle,
                'institution' => '',
                'field_of_study' => '',
                'start_date' => '',
                'end_date' => '',
                'graduation_date' => '',
            ];
        }

        return $history;
    }

    /**
     * Extract public profiles from CV summary.
     */
    private function extractPublicProfilesFromSummary(array $summary): array
    {
        $profiles = [];

        $contactData = $summary['contactData'] ?? [];
        $linkedIn = $contactData['linkedInUrl'] ?? null;

        if ($linkedIn) {
            $profiles[] = ['platform' => 'linkedin', 'url' => $linkedIn, 'username' => ''];
        }

        return $profiles;
    }

    /**
     * Build resume text from CV summary.
     */
    private function buildResumeTextFromSummary(array $summary): string
    {
        $parts = [];

        $basicInfo = $summary['basicInfo'] ?? [];

        if (!empty($basicInfo['aboutMe']['titleFa'])) {
            $parts[] = $basicInfo['aboutMe']['titleFa'];
        }

        $lastEducation = $summary['lastEducationTitle'] ?? null;
        if (is_array($lastEducation)) {
            $lastEducation = $lastEducation['titleFa'] ?? $lastEducation['titleEn'] ?? null;
        }
        if ($lastEducation) {
            $parts[] = 'Education: ' . $lastEducation;
        }

        $lastWork = $summary['lastWorkExperienceTitle'] ?? null;
        if (is_array($lastWork)) {
            $lastWork = $lastWork['titleFa'] ?? $lastWork['titleEn'] ?? null;
        }
        if ($lastWork) {
            $parts[] = 'Last role: ' . $lastWork;
        }

        $totalExp = $summary['totalWorkExperience'] ?? null;
        if ($totalExp) {
            $parts[] = 'Total experience: ' . $totalExp;
        }

        $skills = $this->extractSkillsFromSummary($summary);
        if (!empty($skills)) {
            $parts[] = 'Skills: ' . implode(', ', $skills);
        }

        return implode("\n", $parts);
    }

    /**
     * Extract experience years from profile.
     */
    private function extractExperienceYears(array $profile): int
    {
        $years = 0.0;

        foreach ($profile['experience'] ?? [] as $entry) {
            $years = max($years, (float) ($entry['duration_years'] ?? 0));
        }

        return (int) round($years);
    }

    /**
     * Extract education level from profile.
     */
    private function extractEducationLevel(array $profile): ?string
    {
        foreach ($profile['education'] ?? [] as $entry) {
            if (!empty($entry['degree'])) {
                return $entry['degree'];
            }
        }

        return null;
    }
}