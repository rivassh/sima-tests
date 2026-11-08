<?php

namespace App\Modules\ATS\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Http\Controllers\Controller;
use App\Modules\ATS\Models\JobPost;
use App\Modules\ATS\Models\Application;
use App\Modules\ATS\Models\Shortlist;
use App\Modules\ATS\Models\Application as ApplicationModel;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use App\Modules\ATS\Services\Screening\ScreeningOrchestrator;
use App\Modules\ATS\Services\Shortlist\ShortlistGenerator;
use App\Modules\ATS\Services\Crawlers\CrawlerOrchestrator;
use App\Modules\ATS\Services\Shortlist\ShortlistItem;

/**
 * ATS (Applicant Tracking System) Controller.
 *
 * Provides API endpoints for job post management, candidate screening,
 * and executive shortlist generation.
 *
 * @package App\Modules\ATS\Controllers
 */
class ATSController extends Controller
{
    protected ScreeningOrchestrator $screeningOrchestrator;
    protected ShortlistGenerator $shortlistGenerator;
    protected CrawlerOrchestrator $crawlerOrchestrator;

    public function __construct(
        ScreeningOrchestrator $screeningOrchestrator,
        ShortlistGenerator $shortlistGenerator,
        CrawlerOrchestrator $crawlerOrchestrator,
    ) {
        $this->screeningOrchestrator = $screeningOrchestrator;
        $this->shortlistGenerator = $shortlistGenerator;
        $this->crawlerOrchestrator = $crawlerOrchestrator;
    }

    /**
     * Create a new job post.
     *
     * @param Request $request HTTP request
     * @return JsonResponse JSON response with created job post
     */
    public function createJobPost(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255',
            'description' => 'sometimes|string',
            'requirements' => 'sometimes|array',
            'department' => 'nullable|string|max:100',
            'location' => 'nullable|string|max:200',
            'employment_type' => 'nullable|string|max:50',
            'openings' => 'nullable|integer|min:1',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'error' => 'Validation failed',
                'messages' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => $data['external_id'] ?? Str::uuid()->toString(),
            'source' => $data['source'] ?? 'ats',
            'title' => $data['title'],
            'description' => $data['description'] ?? '',
            'department' => $data['department'] ?? null,
            'location' => $data['location'] ?? null,
            'employment_type' => $data['employment_type'] ?? null,
            'openings' => $data['openings'] ?? 1,
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'job_post' => $jobPost->toArray(),
        ], 201);
    }

    /**
     * Get a job post by ID.
     *
     * @param string $id Job post UUID
     * @return JsonResponse JSON response with job post
     */
    public function getJobPost(string $id): JsonResponse
    {
        $jobPost = JobPost::find($id);

        if (!$jobPost) {
            return response()->json([
                'success' => false,
                'error' => 'Not found',
                'message' => 'Job post not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'job_post' => $jobPost->toArray(),
        ], 200);
    }

    /**
     * List applications for a job post.
     *
     * @param string $id Job post UUID
     * @return JsonResponse JSON response with applications
     */
    public function listApplications(string $id): JsonResponse
    {
        $jobPost = JobPost::find($id);

        if (!$jobPost) {
            return response()->json([
                'success' => false,
                'error' => 'Not found',
                'message' => 'Job post not found',
            ], 404);
        }

        $applications = Application::where('job_post_id', $id)
            ->with('candidate')
            ->orderBy('applied_at', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'applications' => $applications->map(fn($a) => $a->toArray()),
        ], 200);
    }

    /**
     * Screen a specific candidate application.
     *
     * @param Request $request HTTP request
     * @param string $applicationId Application UUID
     * @return JsonResponse JSON response with screening results
     */
    public function screenApplication(Request $request, string $applicationId): JsonResponse
    {
        $application = Application::find($applicationId);

        if (!$application) {
            return response()->json([
                'success' => false,
                'error' => 'Not found',
                'message' => 'Application not found',
            ], 404);
        }

        $jobPost = JobPost::find($application->job_post_id);
        if (!$jobPost) {
            return response()->json([
                'success' => false,
                'error' => 'Not found',
                'message' => 'Job post not found',
            ], 404);
        }

        $requirementsMatrix = $jobPost->requirements_matrix;

        if (empty($requirementsMatrix)) {
            $matrix = $this->screeningOrchestrator->extractRequirementsFromJob($jobPost, $jobPost->description ?? '');
        } else {
            $matrix = $requirementsMatrix;
        }

        $result = $this->screeningOrchestrator->screenCandidate($application, $matrix);

        return response()->json([
            'success' => true,
            'application_id' => $application->id,
            'candidate_id' => $application->candidate_id,
            'screening_score' => $result['technical_score'] ?? 0.0,
            'verdicts' => $result['verdicts'] ?? [],
            'reasoning' => $result['reasoning'] ?? '',
        ], 200);
    }

    /**
     * Screen all candidates for a job post.
     *
     * @param Request $request HTTP request
     * @param string $jobPostId Job post UUID
     * @return JsonResponse JSON response with all screening results
     */
    public function screenAllCandidates(Request $request, string $jobPostId): JsonResponse
    {
        $jobPost = JobPost::find($jobPostId);

        if (!$jobPost) {
            return response()->json([
                'success' => false,
                'error' => 'Not found',
                'message' => 'Job post not found',
            ], 404);
        }

        $requirementsMatrix = $jobPost->requirements_matrix;

        if (empty($requirementsMatrix)) {
            $matrix = $this->screeningOrchestrator->extractRequirementsFromJob($jobPost, $jobPost->description ?? '');
        } else {
            $matrix = $requirementsMatrix;
        }

        $applications = Application::where('job_post_id', $jobPostId)
            ->whereIn('status', [ApplicationModel::STATUS_APPLIED, ApplicationModel::STATUS_REVIEWED])
            ->get();

        $results = [];

        foreach ($applications as $application) {
            $result = $this->screeningOrchestrator->screenCandidate($application, $matrix);

            $results[] = [
                'application_id' => $application->id,
                'candidate_id' => $application->candidate_id,
                'candidate_name' => $application->candidate->full_name ?? 'Unknown',
                'screening_score' => $result['technical_score'] ?? 0.0,
                'verdicts' => $result['verdicts'] ?? [],
                'reasoning' => $result['reasoning'] ?? '',
            ];
        }

        return response()->json([
            'success' => true,
            'results' => $results,
            'total_screened' => count($results),
        ], 200);
    }

    /**
     * Generate executive shortlist for a job post.
     *
     * @param Request $request HTTP request
     * @param string $jobPostId Job post UUID
     * @return JsonResponse JSON response with shortlist
     */
    public function generateShortlist(Request $request, string $jobPostId): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'limit' => 'nullable|integer|min:1|max:20',
        ]);

        $jobPost = JobPost::find($jobPostId);

        if (!$jobPost) {
            return response()->json([
                'success' => false,
                'error' => 'Not found',
                'message' => 'Job post not found',
            ], 404);
        }

        $limit = $validator->validated()['limit'] ?? 5;

        $shortlist = $this->shortlistGenerator->generate($jobPost, $limit);

        return response()->json([
            'success' => true,
            'shortlist' => $shortlist->toArray(),
        ], 200);
    }

    /**
     * Get shortlist by ID.
     *
     * @param string $shortlistId Shortlist UUID
     * @return JsonResponse JSON response with shortlist details
     */
    public function getShortlist(string $shortlistId): JsonResponse
    {
        $shortlist = Shortlist::with('items.candidate')->find($shortlistId);

        if (!$shortlist) {
            return response()->json([
                'success' => false,
                'error' => 'Not found',
                'message' => 'Shortlist not found',
            ], 404);
        }

        $items = $shortlist->items->map(fn($item) => [
            'rank' => $item->rank,
            'overall_score' => $item->overall_score,
            'candidate_id' => $item->candidate_id,
            'rationale' => $item->rationale,
            'verdicts' => $item->verdicts,
        ]);

        return response()->json([
            'success' => true,
            'shortlist' => [
                'id' => $shortlist->id,
                'name' => $shortlist->name,
                'rationale' => $shortlist->rationale,
                'limit' => $shortlist->limit,
                'status' => $shortlist->status,
                'generated_at' => $shortlist->generated_at,
                'candidates' => $items,
            ],
        ], 200);
    }

    /**
     * Create applications from crawler data.
     *
     * @param Request $request HTTP request
     * @param string $jobPostId Job post UUID
     * @param string $source Crawler source (jobvision, linkedin, jobinja)
     * @return JsonResponse JSON response with created applications
     */
    public function createFromCrawler(Request $request, string $jobPostId, string $source = 'jobvision'): JsonResponse
    {
        $jobPost = JobPost::find($jobPostId);

        if (!$jobPost) {
            return response()->json([
                'success' => false,
                'error' => 'Not found',
                'message' => 'Job post not found',
            ], 404);
        }

        $crawled = $this->crawlerOrchestrator->crawlAndCreateApplications($jobPost, $source);

        return response()->json([
            'success' => true,
            'applications_created' => count($crawled),
            'message' => sprintf('%d candidates imported from %s', count($crawled), $source),
        ], 201);
    }
}