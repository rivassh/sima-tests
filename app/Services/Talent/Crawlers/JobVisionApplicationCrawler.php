<?php

namespace App\Services\Talent\Crawlers;

use App\Models\Candidate;
use App\Models\JobPost;
use App\Services\Talent\Sources\JobVisionSource;
use App\Services\Talent\Crawlers\JobVisionProgressTracker;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * JobVisionApplicationCrawler
 *
 * Ported from cchat. cchat stored applications verbatim in a `job_applications`
 * table; ســـیــمـا stores them as `candidates` rows, so each application payload is
 * run through the JobVisionSource parser and persisted as a real candidate
 * profile (skills, experience, education, raw resume text).
 */
class JobVisionApplicationCrawler
{
    public function __construct(
        private JobVisionApiClient $apiClient,
        private JobVisionSource $source,
        private JobVisionProgressTracker $progressTracker
    ) {}

    /**
     * Crawl applications for every numeric-external-id job post in `job_posts`.
     */
    public function crawlAllApplications(): array
    {
        Log::info('Starting application crawl for all job posts');

        $jobPosts = JobPost::where('source', 'jobvision')->select('id', 'external_id', 'status')->get();

        $totalStored = 0;
        $totalFailed = 0;
        $totalJobPosts = $jobPosts->count();
        $processedJobPosts = 0;

        // Update progress with total job posts count
        $this->progressTracker->update(0, $totalJobPosts);

        foreach ($jobPosts as $jobPost) {
            $processedJobPosts++;

            if (! is_numeric($jobPost->external_id)) {
                Log::info('Skipping non-numeric job post', [
                    'external_id' => $jobPost->external_id,
                    'reason' => 'External ID must be numeric for JobVision API',
                ]);

                // Still update progress for skipped posts
                $this->progressTracker->update($processedJobPosts, max(0, $totalJobPosts - $processedJobPosts));
                continue;
            }

            $result = $this->crawlApplications($jobPost->external_id);

            if ($result['success']) {
                $totalStored += $result['count'] ?? 0;
            } else {
                $totalFailed++;
                Log::error('Failed to crawl job post', [
                    'external_id' => $jobPost->external_id,
                    'error' => $result['error'] ?? 'Unknown error',
                ]);
            }

            // Update progress after each job post
            $this->progressTracker->update($processedJobPosts, max(0, $totalJobPosts - $processedJobPosts));
        }

        Log::info('Application crawl completed for all job posts', [
            'total_stored' => $totalStored,
            'total_failed' => $totalFailed,
        ]);

        return [
            'success' => true,
            'total_stored' => $totalStored,
            'total_failed' => $totalFailed,
        ];
    }

    /**
     * Fetch the application summaries for a job post (without persisting).
     */
    public function getApplications(int|string $jobPostId): array
    {
        $applicationIds = $this->apiClient->getFilteredApplicationIds((int) $jobPostId);
        $summary = $this->apiClient->getListOfApplicationsSummary((int) $jobPostId, $applicationIds);

        if (empty($summary)) {
            return [];
        }

        return $summary;
    }

    /**
     * Crawl and persist applications for a single job post.
     */
    public function crawlApplications(int|string $jobPostId): array
    {
        if (! is_numeric($jobPostId)) {
            return [
                'success' => false,
                'error' => 'Invalid job post ID: must be numeric',
            ];
        }

        $localJobPost = JobPost::where('external_id', $jobPostId)
            ->where('source', 'jobvision')
            ->first();

        if (! $localJobPost) {
            return [
                'success' => false,
                'error' => "Job post not found locally: {$jobPostId}",
            ];
        }

        $applications = $this->getApplications($jobPostId);

        if (empty($applications)) {
            return [
                'success' => false,
                'error' => 'No applications found for this job post',
            ];
        }

        $stored = 0;

        foreach ($applications as $app) {
            $this->persistCandidate($app, $localJobPost);
            $stored++;
        }

        return [
            'success' => true,
            'count' => $stored,
        ];
    }

    /**
     * Persist one JobVision application as a ســـیــمـا candidate.
     *
     * `GetListOfApplicationsSummary` only returns a summary (status, flags, a
     * trimmed `cvSummary`), so the full CV is fetched per application from
     * `GetApplicationDetails2` — that is where the work history, education,
     * software skills and resume text live.
     */
    private function persistCandidate(array $application, JobPost $jobPost): void
    {
        $applicationId = $application['applicationId'] ?? null;

        if (! $applicationId) {
            return;
        }

        $cv = $this->fetchCvDetail((int) $applicationId);
        $payload = $this->buildCandidatePayload($application, $cv);
        $profile = $this->source->parse($payload);

        $candidate = Candidate::firstOrNew([
            'external_id' => (string) $applicationId,
            'source' => 'jobvision',
        ]);

        if (! $candidate->exists) {
            $candidate->id = (string) Str::uuid();
        }

        $candidate->fill([
            'full_name' => $profile['full_name'] ?? '',
            'first_name' => $payload['personal_info']['first_name'] ?? null,
            'last_name' => $payload['personal_info']['last_name'] ?? null,
            'email' => $payload['personal_info']['email'] ?? null,
            'phone' => $payload['personal_info']['phone'] ?? null,
            'location' => $payload['personal_info']['location'] ?? null,
            'status' => Candidate::STATUS_APPLIED,
            'board_status' => $this->extractBoardStatus($application),
            'job_post_id' => $jobPost->id,
            'skills' => $profile['skills'] ?? [],
            'experience_years' => $this->extractExperienceYears($profile),
            'education_level' => $this->extractEducationLevel($profile),
            'raw_profile' => [
                'raw_text' => $profile['raw_text'] ?? '',
                'experience' => $profile['experience'] ?? [],
                'education' => $profile['education'] ?? [],
                'public_profiles' => $profile['public_profiles'] ?? [],
                'software_skills' => $payload['software_skills'] ?? [],
                'courses' => $payload['courses'] ?? [],
                'projects' => $payload['projects'] ?? [],
                'application' => $application,
                'job_post_id' => $jobPost->id,
                'job_post_title' => $jobPost->title,
            ],
        ])->save();
    }

    /**
     * Fetch the full CV for an application, tolerating API hiccups.
     */
    private function fetchCvDetail(int $applicationId): array
    {
        try {
            return $this->apiClient->getApplicationDetails2($applicationId);
        } catch (\Exception $e) {
            Log::warning('Failed to fetch application details', [
                'application_id' => $applicationId,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Map a JobVision application onto the JobVisionSource input shape.
     *
     * JobVision uses camelCase keys (`durationYears`, `jobTitle`) while the
     * source contract uses snake_case (`duration_years`, `title`), so the
     * history entries are translated here instead of teaching the source
     * about the API's spelling.
     */
    private function buildCandidatePayload(array $application, array $details = []): array
    {
        $cv = $details['cvDetail'] ?? [];
        $basicInfo = $cv['basicInfo'] ?? [];
        $contact = $cv['contactData'] ?? [];

        $personal = $application['personalInfo'] ?? $application['personal_info'] ?? [];
        $fullName = $basicInfo['fullName']
            ?? trim(($basicInfo['firstName'] ?? '').' '.($basicInfo['lastName'] ?? ''))
            ?: ($personal['fullName'] ?? $personal['full_name'] ?? $application['fullName'] ?? '');

        $softwareSkills = $this->extractSoftwareSkills($cv);
        $courses = $this->extractCourses($cv);
        $projects = $this->extractProjects($cv);

        $skills = $this->mergeUnique([
            ...array_column($softwareSkills, 'name'),
            ...$courses,
            ...$this->extractJobCategories($cv),
            ...$this->normalizeStringList($application['skills'] ?? []),
        ]);

        return [
            'candidate_id' => $application['applicationId'] ?? $details['applicationId'] ?? null,
            'personal_info' => [
                'full_name' => $fullName,
                'first_name' => $basicInfo['firstName'] ?? null,
                'last_name' => $basicInfo['lastName'] ?? null,
                'email' => $contact['email'] ?? null,
                'phone' => $contact['mobileNumber'] ?? $contact['phoneNumber'] ?? null,
                'location' => $basicInfo['residenceCity']['title'] ?? $cv['address'] ?? null,
            ],
            'skills' => $skills,
            'work_history' => $this->normalizeWorkHistory(
                $cv['listOfWorkExperiences'] ?? $application['workHistory'] ?? $application['work_history'] ?? []
            ),
            'education_history' => $this->normalizeEducationHistory(
                $cv['listOfEducations'] ?? $application['educationHistory'] ?? $application['education_history'] ?? []
            ),
            'public_profiles' => $this->extractPublicProfiles($cv),
            'resume_text' => $this->buildResumeText($cv, $softwareSkills, $courses, $projects),
            'software_skills' => $softwareSkills,
            'courses' => $courses,
            'projects' => $projects,
        ];
    }

    /**
     * Software skills carry a proficiency level that matters for screening
     * ("mastery of SolidWorks/CATIA"), so it is kept alongside the name.
     */
    private function extractSoftwareSkills(array $cv): array
    {
        $skills = [];

        foreach ($cv['listOfSoftwareSkills'] ?? [] as $entry) {
            $name = $entry['software']['title'] ?? $entry['softwareTitle'] ?? null;

            if (! $name) {
                continue;
            }

            $skills[] = [
                'name' => $name,
                'level' => $entry['skillLevel']['title'] ?? $entry['skillLevelTitle'] ?? null,
                'group' => $entry['softwareGroup']['title'] ?? null,
            ];
        }

        return $skills;
    }

    private function extractCourses(array $cv): array
    {
        $courses = [];

        foreach ($cv['listOfCourses'] ?? [] as $entry) {
            $title = $entry['course']['titleFa'] ?? $entry['title'] ?? null;

            if ($title) {
                $courses[] = $title;
            }
        }

        return $courses;
    }

    private function extractProjects(array $cv): array
    {
        $projects = [];

        foreach ($cv['listOfAcademicExperiencesAndProjects'] ?? [] as $entry) {
            $title = $entry['title'] ?? null;

            if ($title) {
                $projects[] = $title;
            }
        }

        return $projects;
    }

    /**
     * Job categories the candidate has experience in (e.g. "مهندسی مکانیک").
     */
    private function extractJobCategories(array $cv): array
    {
        $categories = [];

        foreach ($cv['listOfTotalWorkExperiencesInJobCategories'] ?? [] as $entry) {
            $title = $entry['jobCategory']['title'] ?? null;

            if ($title) {
                $categories[] = $title;
            }
        }

        foreach ($cv['listOfWorkExperiences'] ?? [] as $entry) {
            $title = $entry['jobCategory']['title'] ?? null;

            if ($title) {
                $categories[] = $title;
            }
        }

        return $categories;
    }

    private function extractPublicProfiles(array $cv): array
    {
        $profiles = [];

        foreach ($cv['listOfCvLinks'] ?? [] as $entry) {
            $url = $entry['url'] ?? $entry['link'] ?? null;

            if (! $url) {
                continue;
            }

            $profiles[] = [
                'platform' => $entry['title'] ?? $entry['platform'] ?? '',
                'url' => $url,
                'username' => $entry['username'] ?? '',
            ];
        }

        $linkedIn = $cv['contactData']['linkedInUrl'] ?? null;

        if ($linkedIn) {
            $profiles[] = ['platform' => 'linkedin', 'url' => $linkedIn, 'username' => ''];
        }

        return $profiles;
    }

    /**
     * The resume text is what the screening LLM actually reads, so it is
     * assembled from every free-text field the CV exposes.
     */
    private function buildResumeText(array $cv, array $softwareSkills, array $courses, array $projects): string
    {
        $parts = [];

        if (! empty($cv['aboutMe'])) {
            $parts[] = (string) $cv['aboutMe'];
        }

        if (! empty($cv['lastEducationTitle'])) {
            $parts[] = 'Education: '.$cv['lastEducationTitle'];
        }

        if (! empty($cv['lastWorkExperienceTitle'])) {
            $parts[] = 'Last role: '.$cv['lastWorkExperienceTitle'];
        }

        if ($softwareSkills !== []) {
            $parts[] = 'Software skills: '.implode(', ', array_map(
                fn (array $s) => $s['level'] ? "{$s['name']} ({$s['level']})" : $s['name'],
                $softwareSkills
            ));
        }

        if ($courses !== []) {
            $parts[] = 'Courses: '.implode(', ', $courses);
        }

        if ($projects !== []) {
            $parts[] = 'Projects: '.implode(', ', $projects);
        }

        return implode("\n", $parts);
    }

    private function normalizeStringList(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $normalized = [];

        foreach ($items as $item) {
            if (is_string($item) && $item !== '') {
                $normalized[] = $item;
            } elseif (is_array($item)) {
                $title = $item['title'] ?? $item['name'] ?? null;

                if ($title) {
                    $normalized[] = $title;
                }
            }
        }

        return $normalized;
    }

    private function mergeUnique(array $items): array
    {
        $clean = [];

        foreach ($items as $item) {
            $item = trim((string) $item);

            if ($item !== '') {
                $clean[] = $item;
            }
        }

        return array_values(array_unique($clean));
    }

    private function normalizeWorkHistory(mixed $history): array
    {
        if (! is_array($history)) {
            return [];
        }

        $normalized = [];

        foreach ($history as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $normalized[] = [
                'title' => $entry['title'] ?? $entry['jobTitle'] ?? $entry['job_title'] ?? $entry['roleTitle'] ?? '',
                'company' => $entry['company'] ?? $entry['employerName'] ?? $entry['employer'] ?? $entry['companyTitle'] ?? '',
                'start_date' => $this->formatPeriod($entry['startYear'] ?? $entry['startDate'] ?? $entry['start_date'] ?? null, $entry['startMonth'] ?? null),
                'end_date' => $this->formatPeriod($entry['finishYear'] ?? $entry['endDate'] ?? $entry['end_date'] ?? null, $entry['finishMonth'] ?? null),
                'duration_years' => $this->extractDurationYears($entry),
                'description' => $entry['description'] ?? '',
            ];
        }

        return $normalized;
    }

    private function normalizeEducationHistory(mixed $history): array
    {
        if (! is_array($history)) {
            return [];
        }

        $normalized = [];

        foreach ($history as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $normalized[] = [
                'degree' => $entry['degree'] ?? $entry['degreeTitle'] ?? $entry['educationLevel']['title'] ?? $entry['educationLevel'] ?? '',
                'institution' => $entry['institution'] ?? $entry['universityName'] ?? $entry['school'] ?? '',
                'field_of_study' => $entry['field_of_study'] ?? $entry['field'] ?? $entry['educationField']['title'] ?? $entry['educationFieldType']['title'] ?? '',
                'start_date' => $this->formatPeriod($entry['startYear'] ?? $entry['startDate'] ?? $entry['start_date'] ?? null, null),
                'end_date' => $this->formatPeriod($entry['finishYear'] ?? $entry['endDate'] ?? $entry['end_date'] ?? null, null),
                'graduation_date' => $this->formatPeriod($entry['graduationDate'] ?? $entry['graduation_date'] ?? $entry['finishYear'] ?? null, null),
            ];
        }

        return $normalized;
    }

    /**
     * Build a "YYYY-MM" style period label from a year (and optional month).
     */
    private function formatPeriod(mixed $year, mixed $month = null): string
    {
        if ($year === null || $year === '') {
            return '';
        }

        if (is_numeric($year)) {
            $label = (string) (int) $year;

            if (is_numeric($month) && (int) $month > 0) {
                $label .= '-'.str_pad((string) (int) $month, 2, '0', STR_PAD_LEFT);
            }

            return $label;
        }

        return (string) $year;
    }

    /**
     * JobVision reports duration either in years, in months, as a start/end
     * pair, or as a localized string ("5 سال و 4 ماه") — normalise all four
     * into a fractional year count.
     */
    private function extractDurationYears(array $entry): float
    {
        $years = $entry['durationYears'] ?? $entry['duration_years'] ?? null;

        if (is_numeric($years)) {
            return (float) $years;
        }

        $months = $entry['durationMonths'] ?? $entry['duration_months'] ?? null;

        if (is_numeric($months)) {
            return (float) $months / 12;
        }

        $localized = $entry['duration'] ?? null;

        if (is_string($localized) && $localized !== '') {
            $parsed = $this->parseLocalizedDuration($localized);

            if ($parsed > 0) {
                return $parsed;
            }
        }

        $start = $entry['startDate'] ?? $entry['start_date'] ?? null;
        $end = $entry['endDate'] ?? $entry['end_date'] ?? null;

        if ($start && $end) {
            try {
                $from = new \DateTimeImmutable($start);
                $to = new \DateTimeImmutable($end);

                return round(($to->getTimestamp() - $from->getTimestamp()) / 31557600, 2);
            } catch (\Exception) {
                return 0.0;
            }
        }

        return 0.0;
    }

    /**
     * Parse a Persian duration string such as "5 سال و 4 ماه" or "3 ماه".
     */
    private function parseLocalizedDuration(string $duration): float
    {
        $years = 0;
        $months = 0;

        if (preg_match('/(\d+)\s*(?:سال|ساله)/u', $duration, $m)) {
            $years = (int) $m[1];
        }

        if (preg_match('/(\d+)\s*(?:ماه|ماهه)/u', $duration, $m)) {
            $months = (int) $m[1];
        }

        if ($years === 0 && $months === 0) {
            return 0.0;
        }

        return round($years + ($months / 12), 2);
    }

    private function extractExperienceYears(array $profile): int
    {
        $years = 0.0;

        foreach ($profile['experience'] ?? [] as $entry) {
            $years = max($years, (float) ($entry['duration_years'] ?? 0));
        }

        return (int) round($years);
    }

    private function extractEducationLevel(array $profile): ?string
    {
        $level = null;

        foreach ($profile['education'] ?? [] as $entry) {
            if (! empty($entry['degree'])) {
                $level = $entry['degree'];

                break;
            }
        }

        return $level;
    }

    /**
     * Pull the JobVision application-status display label out of the summary.
     *
     * `GetListOfApplicationsSummary` carries the status as
     * `applicationStatus` (confirmed via a production log dump), shaped like
     * `{"id": 10, "title": "تعین وضعیت نشده", "titleEn": ""}`. The method is
     * defensive: it also recognises the alternative spellings `status`,
     * `statusTitle` and `statusName`, and tolerates a bare string value.
     *
     * @param array<string, mixed> $application
     */
    private function extractBoardStatus(array $application): ?string
    {
        $raw = $application['status']
            ?? $application['applicationStatus']
            ?? $application['statusTitle']
            ?? $application['statusName']
            ?? null;

        if (is_array($raw)) {
            $raw = $raw['title']
                ?? $raw['titleEn']
                ?? $raw['name']
                ?? $raw['titleFa']
                ?? null;
        }

        if (! is_string($raw)) {
            return null;
        }

        $label = trim($raw);

        return $label === '' ? null : $label;
    }
}
