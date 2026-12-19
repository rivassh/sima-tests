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
use OpenApi\Annotations as OA;

/**
 * ATS (Applicant Tracking System) Controller.
 *
 * Provides API endpoints for job post management, candidate screening,
 * and executive shortlist generation.
 *
 * @OA\Tag(
 *     name="ATS",
 *     description="Applicant Tracking System — job posts, applications, screening, shortlists"
 * )
 *
 * @package App\Modules\ATS/Controllers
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
     *
     * @OA\Post(
     *     path="/api/v1/ats/job-posts",
     *     tags={"ATS"},
     *     summary="Create job post",
     *     description="Create a new job post.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"title"},
     *             @OA\Property(property="title", type="string", example="Senior Backend Engineer"),
     *             @OA\Property(property="description", type="string"),
     *             @OA\Property(property="requirements", type="array",
 *                 @OA\Items(type="string")
 *             ),
     *             @OA\Property(property="department", type="string", example="Engineering"),
     *             @OA\Property(property="location", type="string", example="Tehran, Iran"),
     *             @OA\Property(property="employment_type", type="string", example="full-time"),
     *             @OA\Property(property="openings", type="integer", example=2)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Job post created",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=422, description="Validation error")
     * )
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
     *
     * @OA\Get(
     *     path="/api/v1/ats/job-posts/{id}",
     *     tags={"ATS"},
     *     summary="Get job post",
     *     description="Get a job post by ID.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string", example="550e8400-e29b-41d4-a716-446655440000")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Job post",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=404, description="Job post not found")
     * )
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
     *
     * @OA\Get(
     *     path="/api/v1/ats/job-posts/{id}/applications",
     *     tags={"ATS"},
     *     summary="List applications",
     *     description="List applications for a job post.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string", example="550e8400-e29b-41d4-a716-446655440000")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Applications",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=404, description="Job post not found")
     * )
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
     *
     * @OA\Post(
     *     path="/api/v1/ats/job-posts/{id}/screen/{applicationId}",
     *     tags={"ATS"},
     *     summary="Screen application",
     *     description="Screen a specific candidate application for a job post.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string", example="550e8400-e29b-41d4-a716-446655440000")
     *     ),
     *     @OA\Parameter(
     *         name="applicationId",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string", example="550e8400-e29b-41d4-a716-446655440000")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Screening results",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="application_id", type="string"),
     *             @OA\Property(property="candidate_id", type="string"),
     *             @OA\Property(property="screening_score", type="number", format="float"),
     *             @OA\Property(property="verdicts", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="reasoning", type="string")
     *         )
     *     ),
     *     @OA\Response(response=404, description="Application or job post not found")
     * )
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
     *
     * @OA\Post(
     *     path="/api/v1/ats/job-posts/{id}/screen-all",
     *     tags={"ATS"},
     *     summary="Screen all candidates",
     *     description="Screen all candidates for a job post.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string", example="550e8400-e29b-41d4-a716-446655440000")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="All screening results",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="results", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="total_screened", type="integer")
     *         )
     *     ),
     *     @OA\Response(response=404, description="Job post not found")
     * )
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
     *
     * @OA\Post(
     *     path="/api/v1/ats/job-posts/{id}/shortlist",
     *     tags={"ATS"},
     *     summary="Generate shortlist",
     *     description="Generate executive shortlist for a job post.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string", example="550e8400-e29b-41d4-a716-446655440000")
     *     ),
     *     @OA\RequestBody(
     *         @OA\JsonContent(
     *             @OA\Property(property="limit", type="integer", minimum=1, maximum=20, example=5)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Shortlist generated",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="shortlist", type="object")
     *         )
     *     ),
     *     @OA\Response(response=404, description="Job post not found")
     * )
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
     *
     * @OA\Get(
     *     path="/api/v1/ats/shortlists/{id}",
     *     tags={"ATS"},
     *     summary="Get shortlist",
     *     description="Get shortlist by ID.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string", example="550e8400-e29b-41d4-a716-446655440000")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Shortlist details",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="shortlist", type="object")
     *         )
     *     ),
     *     @OA\Response(response=404, description="Shortlist not found")
     * )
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
     *
     * @OA\Post(
     *     path="/api/v1/ats/job-posts/{id}/import/{source}",
     *     tags={"ATS"},
     *     summary="Import candidates from crawler",
     *     description="Create applications from crawler data for a job post.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string", example="550e8400-e29b-41d4-a716-446655440000")
     *     ),
     *     @OA\Parameter(
     *         name="source",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string", example="jobvision")
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="Candidates imported",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="applications_created", type="integer"),
     *             @OA\Property(property="message", type="string")
     *         )
     *     ),
     *     @OA\Response(response=404, description="Job post not found")
     * )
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