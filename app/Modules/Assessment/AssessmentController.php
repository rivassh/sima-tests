<?php

namespace App\Modules\Assessment;

use App\Models\Candidate;
use App\Models\CandidateAssessment;
use App\Modules\Assessment\Services\AssessmentSchedulingService;
use App\Modules\Assessment\Services\AssessmentScoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Assessment",
 *     description="Assessment — create, show, update, assess, schedule"
 * )
 */
class AssessmentController
{
    protected $schedulingService;
    protected $scoringService;

    public function __construct(
        AssessmentSchedulingService $schedulingService,
        AssessmentScoringService $scoringService
    ) {
        $this->schedulingService = $schedulingService;
        $this->scoringService = $scoringService;
    }

    /**
     * Store a new assessment for a candidate.
     *
     * @OA\Post(
     *     path="/api/v1/assessments",
     *     tags={"Assessment"},
     *     summary="Create assessment",
     *     description="Store a new assessment for a candidate.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"candidate_id","technical_score","cultural_score"},
     *             @OA\Property(property="candidate_id", type="string"),
     *             @OA\Property(property="job_title", type="string"),
     *             @OA\Property(property="technical_score", type="number", format="float"),
     *             @OA\Property(property="cultural_score", type="number", format="float"),
     *             @OA\Property(property="reasoning", type="array"),
     *             @OA\Property(property="shortlisted", type="boolean")
     *         )
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="Assessment created",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=404, description="Candidate not found"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'candidate_id' => 'required|string|exists:candidates,id',
            'job_title' => 'sometimes|string|max:255',
            'technical_score' => 'required|numeric|between:0,1',
            'cultural_score' => 'required|numeric|between:0,1',
            'reasoning' => 'sometimes|array',
            'shortlisted' => 'sometimes|boolean',
        ]);

        $candidate = Candidate::find($validated['candidate_id']);
        if ($candidate === null) {
            return response()->json([
                'success' => false,
                'error' => 'Not found',
                'message' => 'Candidate not found',
            ], 404);
        }

        $overallScore = ($validated['technical_score'] + $validated['cultural_score']) / 2;

        $assessment = CandidateAssessment::create([
            'id' => (string) Str::uuid(),
            'candidate_id' => $validated['candidate_id'],
            'job_title' => $validated['job_title'] ?? null,
            'technical_score' => $validated['technical_score'],
            'cultural_score' => $validated['cultural_score'],
            'overall_score' => $overallScore,
            'reasoning' => $validated['reasoning'] ?? null,
            'shortlisted' => $validated['shortlisted'] ?? false,
        ]);

        return response()->json([
            'success' => true,
            'assessment' => $assessment->toArray(),
        ], 201);
    }

    /**
     * Update an assessment.
     *
     * @OA\Put(
     *     path="/api/v1/assessments/{assessment}",
     *     tags={"Assessment"},
     *     summary="Update assessment",
     *     description="Update an assessment.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="assessment",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string", example="candidate_id")
     *     ),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Assessment updated",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=404, description="Assessment not found"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function update(Request $request, string $assessmentId): JsonResponse
    {
        $validated = $request->validate([
            'technical_score' => 'sometimes|numeric|between:0,1',
            'cultural_score' => 'sometimes|numeric|between:0,1',
            'reasoning' => 'sometimes|array',
            'shortlisted' => 'sometimes|boolean',
            'job_title' => 'sometimes|string|max:255',
            'status' => 'sometimes|in:scheduled,in_progress,completed,rejected',
        ]);

        $assessment = CandidateAssessment::find($assessmentId);
        if ($assessment === null) {
            return response()->json([
                'success' => false,
                'error' => 'Not found',
                'message' => 'Assessment not found',
            ], 404);
        }

        $assessment->fill($validated);

        if (array_key_exists('technical_score', $validated) || array_key_exists('cultural_score', $validated)) {
            $technical = $validated['technical_score'] ?? $assessment->technical_score;
            $cultural = $validated['cultural_score'] ?? $assessment->cultural_score;
            $assessment->overall_score = ($technical + $cultural) / 2;
        }

        $assessment->save();

        return response()->json([
            'success' => true,
            'assessment' => $assessment->toArray(),
        ]);
    }

    /**
     * Get assessment by ID.
     *
     * @OA\Get(
     *     path="/api/v1/assessments/{assessment}",
     *     tags={"Assessment"},
     *     summary="Get assessment",
     *     description="Get an assessment by ID.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="assessment",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string", example="candidate_id")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Assessment",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=404, description="Assessment not found")
     * )
     */
    public function show(string $assessmentId): JsonResponse
    {
        $assessment = CandidateAssessment::with('candidate')->find($assessmentId);
        if ($assessment === null) {
            return response()->json([
                'success' => false,
                'error' => 'Not found',
                'message' => 'Assessment not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'assessment' => $assessment->toArray(),
        ]);
    }

    /**
     * List assessments.
     *
     * @OA\Get(
     *     path="/api/v1/assessments",
     *     tags={"Assessment"},
     *     summary="List assessments",
     *     description="List assessments with pagination.",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Assessments list",
     *         @OA\JsonContent(type="object")
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $page = (int)($request->input('page', 1));
        $perPage = (int)($request->input('per_page', 20));

        $assessments = CandidateAssessment::with('candidate')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'success' => true,
            'assessments' => $assessments->items(),
            'pagination' => [
                'current_page' => $assessments->currentPage(),
                'last_page' => $assessments->lastPage(),
                'total' => $assessments->total(),
                'per_page' => $assessments->perPage(),
            ],
        ]);
    }

    /**
     * Assess a candidate.
     *
     * @OA\Post(
     *     path="/api/v1/assessments/{candidateId}",
     *     tags={"Assessment"},
     *     summary="Assess candidate",
     *     description="Assess a candidate.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="candidateId",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string", example="candidate_uuid")
     *     ),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"technical_score","cultural_score","feedback","interviewer"},
     *             @OA\Property(property="technical_score", type="number", minimum=0, maximum=100),
     *             @OA\Property(property="cultural_score", type="number", minimum=0, maximum=100),
     *             @OA\Property(property="feedback", type="string"),
     *             @OA\Property(property="interviewer", type="string"),
     *             @OA\Property(property="interview_date", type="string", format="date")
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Assessment result",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=404, description="Candidate not found"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function assess(Request $request, string $candidateId): JsonResponse
    {
        $validated = $request->validate([
            'technical_score' => 'required|numeric|between:0,100',
            'cultural_score' => 'required|numeric|between:0,100',
            'feedback' => 'required|string|max:2000',
            'interviewer' => 'required|string|max:255',
            'interview_date' => 'sometimes|date',
        ]);

        $candidate = Candidate::find($candidateId);
        if ($candidate === null) {
            return response()->json([
                'success' => false,
                'error' => 'Not found',
                'message' => 'Candidate not found',
            ], 404);
        }

        $technicalScore = $validated['technical_score'] / 100;
        $culturalScore = $validated['cultural_score'] / 100;

        $overallScore = ($technicalScore + $culturalScore) / 2;

        return response()->json([
            'success' => true,
            'assessment' => [
                'candidate_id' => $candidateId,
                'technical_score' => round($technicalScore, 3),
                'cultural_score' => round($culturalScore, 3),
                'overall_score' => round($overallScore, 3),
                'feedback' => $validated['feedback'],
                'interviewer' => $validated['interviewer'],
                'interview_date' => $validated['interview_date'] ?? now()->toDateString(),
                'created_at' => now()->toISOString(),
            ],
        ]);
    }

    /**
     * Schedule assessments for shortlisted candidates.
     *
     * @OA\Post(
     *     path="/api/v1/assessments/shortlist/{shortlist}/schedule",
     *     tags={"Assessment"},
     *     summary="Schedule assessments",
     *     description="Schedule assessments for shortlisted candidates.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="shortlist",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\RequestBody(
     *         @OA\JsonContent(
     *             @OA\Property(property="template_type", type="string", enum={"technical","behavioral","cognitive"}),
     *             @OA\Property(property="candidate_ids", type="array"),
     *             @OA\Property(property="options", type="array")
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Assessments scheduled",
     *         @OA\JsonContent(type="object")
     *     )
     * )
     */
    public function schedule(Request $request, string $shortlistId): JsonResponse
    {
        $validated = $request->validate([
            'template_type' => 'sometimes|in:technical,behavioral,cognitive',
            'candidate_ids' => 'sometimes|array',
            'options' => 'sometimes|array',
        ]);

        try {
            $assessments = $this->schedulingService->scheduleForMultipleShortlisted(
                $shortlistId,
                $validated['candidate_ids'] ?? null,
                $validated
            );

            return response()->json([
                'success' => true,
                'message' => 'Assessments scheduled successfully',
                'count' => $assessments->count(),
                'assessments' => $assessments->map(fn($a) => $a->toArray())->toArray(),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Scheduling failed',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Schedule assessments with template.
     *
     * @OA\Post(
     *     path="/api/v1/assessments/shortlist/{shortlist}/schedule/template",
     *     tags={"Assessment"},
     *     summary="Schedule with template",
     *     description="Schedule assessments with template.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="shortlist",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"template_type"},
     *             @OA\Property(property="template_type", type="string", enum={"technical","behavioral","cognitive"}),
     *             @OA\Property(property="candidate_ids", type="array")
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Assessments scheduled with template",
     *         @OA\JsonContent(type="object")
     *     )
     * )
     */
    public function scheduleWithTemplate(Request $request, string $shortlistId): JsonResponse
    {
        $validated = $request->validate([
            'template_type' => 'required|in:technical,behavioral,cognitive',
            'candidate_ids' => 'sometimes|array',
        ]);

        try {
            $assessments = $this->schedulingService->scheduleForMultipleShortlisted(
                $shortlistId,
                $validated['candidate_ids'] ?? null,
                ['template_type' => $validated['template_type']]
            );

            return response()->json([
                'success' => true,
                'message' => 'Assessments scheduled with ' . $validated['template_type'] . ' template',
                'count' => $assessments->count(),
                'assessments' => $assessments->map(fn($a) => $a->toArray())->toArray(),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Scheduling failed',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function scoringLogic(array $criteria, array $scores): array
    {
        $totalWeight = array_sum($criteria);
        $weightedScore = 0;

        foreach ($criteria as $criterion => $weight) {
            $weightedScore += ($scores[$criterion] ?? 0) * ($weight / $totalWeight);
        }

        return [
            'overall_score' => round($weightedScore, 2),
            'breakdown' => array_map(fn($criterion, $weight) => [
                'criterion' => $criterion,
                'weight' => $weight / $totalWeight,
                'score' => $scores[$criterion] ?? 0,
                'weighted_score' => round(($scores[$criterion] ?? 0) * ($weight / $totalWeight), 2),
            ], array_keys($criteria), $criteria),
        ];
    }
}