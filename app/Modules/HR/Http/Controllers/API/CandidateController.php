<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\IndexCandidatesRequest;
use App\Models\Candidate;
use App\Models\JobOffer;
use App\Services\Talent\Pipeline\CandidatePipeline;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="HR Candidates",
 *     description="HR candidates — index, show, stats, filters"
 * )
 */
class CandidateController extends Controller
{
    /**
     * Display a listing of candidates with search and filtering.
     *
     * @param IndexCandidatesRequest $request
     * @return JsonResponse
     *
     * @OA\Get(
     *     path="/api/v1/hr/candidates",
     *     tags={"HR Candidates"},
     *     summary="List candidates",
     *     description="Display a listing of candidates with search and filtering.",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Candidates list",
     *         @OA\JsonContent(type="object")
     *     )
     * )
     */
    public function index(IndexCandidatesRequest $request): JsonResponse
    {
        $candidateId = $request->validated('candidate_id');
        $search = $request->validated('search');
        $status = $request->validated('status');
        $source = $request->validated('source');
        $jobPostId = $request->validated('job_post_id');
        $perPage = (int) $request->validated('per_page', 20);

        // The kanban board needs the full pipeline, including rejected
        // candidates. Default behaviour (table view) is unchanged: rejected
        // and archived stay excluded unless `include_rejected` is requested.
        $includeRejected = $request->boolean('include_rejected');
        $excludedStatuses = $includeRejected ? ['archived'] : ['archived', 'rejected'];

        $query = Candidate::where(function ($query) use ($excludedStatuses) {
            $query->whereNull('status')
                ->orWhereNotIn('status', $excludedStatuses);
        });

        if ($candidateId !== null) {
            $query->where('id', $candidateId);
        }

        if ($search !== null && $search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('id', $search)
                  ->orWhere('full_name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('location', 'like', "%{$search}%")
                  ->orWhereRaw('skills::text ILIKE ?', ["%{$search}%"]);
            });
        }

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        if ($source !== null && $source !== '') {
            $query->where('source', $source);
        }

        if ($jobPostId !== null) {
            $query->where('job_post_id', $jobPostId);
        }

        $candidates = $query->orderBy('created_at', 'desc')
            ->paginate($perPage);

        $data = collect($candidates->items())
            ->map(static function (Candidate $candidate): array {
                $row = $candidate->toArray();

                // Keep authoritative board_status when present; derive from
                // internal status when null/empty so cards land in sensible
                // columns before migration/backfill parity.
                $rawBoard = $candidate->board_status;
                $effectiveBoard = (is_string($rawBoard) && trim($rawBoard) !== '')
                    ? trim($rawBoard)
                    : $candidate->resolvedBoardStatus();

                $row['board_status'] = $effectiveBoard;
                $row['board_status_label'] = (is_string($rawBoard) && trim($rawBoard) !== '')
                    ? trim($rawBoard)
                    : Candidate::boardLabelForStatus($effectiveBoard);
                $row['board_updated_at'] = $candidate->updated_at?->toIso8601String();
                $row['source'] = $candidate->source;

                return $row;
            })
            ->values()
            ->all();

        return response()->json([
            'data' => $data,
            'meta' => [
                'current_page' => $candidates->currentPage(),
                'last_page' => $candidates->lastPage(),
                'total' => $candidates->total(),
                'per_page' => $candidates->perPage(),
            ],
        ]);
    }

    /**
     * Get available statuses and sources for filter dropdowns.
     *
     * @OA\Get(
     *     path="/api/v1/hr/candidates/filters",
     *     tags={"HR Candidates"},
     *     summary="Candidate filters",
     *     description="Get available statuses and sources for filter dropdowns.",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Filters",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="object")
     *         )
     *     )
     * )
     */
    public function filters(): JsonResponse
    {
        $statuses = \DB::table('candidates')
            ->whereNull('deleted_at')
            ->whereNotNull('status')
            ->whereNotIn('status', ['archived', 'rejected'])
            ->selectRaw('DISTINCT status as val')
            ->pluck('val')
            ->filter()
            ->values()
            ->all();

        $sources = \DB::table('candidates')
            ->whereNull('deleted_at')
            ->whereNotNull('source')
            ->selectRaw('DISTINCT source as val')
            ->pluck('val')
            ->filter()
            ->values()
            ->all();

        return response()->json([
            'data' => [
                'statuses' => $statuses,
                'sources' => $sources,
                'pipeline_stages' => CandidatePipeline::stages(),
            ],
        ]);
    }

    /**
     * Get a candidate's pipeline stage history (task-wbs-024).
     *
     * @OA\Get(
     *     path="/api/v1/hr/candidates/{id}/stage-history",
     *     tags={"HR Candidates"},
     *     summary="Candidate stage history",
     *     description="Returns the canonical pipeline stages plus the candidate's stage change history, newest first.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\Response(
     *         response=200,
     *         description="Stage history",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=404, description="Candidate not found")
     * )
     */
    public function stageHistory(string $id): JsonResponse
    {
        $candidate = Candidate::find($id);

        if ($candidate === null) {
            return response()->json(['message' => 'Candidate not found'], 404);
        }

        $history = $candidate->stageHistories()
            ->with('changedBy:id')
            ->get()
            ->map(static fn ($entry): array => [
                'id' => $entry->id,
                'from_stage' => $entry->from_stage,
                'from_label' => $entry->from_stage !== null
                    ? CandidatePipeline::labelFor($entry->from_stage)
                    : null,
                'to_stage' => $entry->to_stage,
                'to_label' => CandidatePipeline::labelFor($entry->to_stage),
                'changed_by' => $entry->changed_by,
                'changed_by_name' => $entry->changedBy?->name,
                'reason' => $entry->reason,
                'created_at' => $entry->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return response()->json([
            'data' => [
                'candidate_id' => $candidate->id,
                'current_stage' => $candidate->status,
                'current_label' => $candidate->status !== null
                    ? CandidatePipeline::labelFor($candidate->status)
                    : null,
                'pipeline_stages' => CandidatePipeline::stages(),
                'history' => $history,
            ],
        ]);
    }

    /**
     * Get summary statistics for candidates.
     *
     * @OA\Get(
     *     path="/api/v1/hr/candidates-stats",
     *     tags={"HR Candidates"},
     *     summary="Candidate stats",
     *     description="Get summary statistics for candidates.",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Candidate stats",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="object")
     *         )
     *     )
     * )
     */
    public function stats(): JsonResponse
    {
        $total = Candidate::count();
        $applied = Candidate::where('status', 'applied')->count();
        $shortlisted = Candidate::where('status', 'shortlisted')->count();
        $hired = Candidate::where('status', 'hired')->count();

        return response()->json([
            'data' => [
                'total' => $total,
                'applied' => $applied,
                'shortlisted' => $shortlisted,
                'hired' => $hired,
            ],
        ]);
    }

    /**
     * Get kanban board: candidates grouped by pipeline stage.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function kanban(\Illuminate\Http\Request $request): JsonResponse
    {
        $jobPostId = $request->query('job_post_id') !== null ? (int) $request->query('job_post_id') : null;
        $includeRejected = $request->boolean('include_rejected');
        $excludedStatuses = $includeRejected ? ['archived'] : ['archived', 'rejected'];

        $query = Candidate::where(function ($query) use ($excludedStatuses) {
            $query->whereNull('status')
                ->orWhereNotIn('status', $excludedStatuses);
        });

        if ($jobPostId !== null) {
            $query->where('job_post_id', $jobPostId);
        }

        $candidates = $query->orderBy('created_at', 'desc')->get();

        $columns = [];
        foreach (CandidatePipeline::stages() as $stage) {
            $columns[$stage['key']] = [
                'key' => $stage['key'],
                'label' => $stage['label'],
                'order' => $stage['order'],
                'is_terminal' => $stage['is_terminal'],
                'candidates' => [],
                'count' => 0,
            ];
        }

        foreach ($candidates as $candidate) {
            $rawBoard = $candidate->board_status;
            $effectiveBoard = (is_string($rawBoard) && trim($rawBoard) !== '')
                ? trim($rawBoard)
                : $candidate->resolvedBoardStatus();

            $candidateData = $candidate->toArray();
            $candidateData['board_status'] = $effectiveBoard;
            $candidateData['board_status_label'] = (is_string($rawBoard) && trim($rawBoard) !== '')
                ? trim($rawBoard)
                : Candidate::boardLabelForStatus($effectiveBoard);
            $candidateData['board_updated_at'] = $candidate->updated_at?->toIso8601String();

            if (! isset($columns[$effectiveBoard])) {
                $columns[$effectiveBoard] = [
                    'key' => $effectiveBoard,
                    'label' => Candidate::boardLabelForStatus($effectiveBoard),
                    'order' => 99,
                    'is_terminal' => false,
                    'candidates' => [],
                    'count' => 0,
                ];
            }

            $columns[$effectiveBoard]['candidates'][] = $candidateData;
            $columns[$effectiveBoard]['count']++;
        }

        // Sort columns by order
        uasort($columns, static function ($a, $b) {
            return $a['order'] <=> $b['order'];
        });

        return response()->json([
            'data' => [
                'columns' => array_values($columns),
                'total_candidates' => $candidates->count(),
            ],
        ]);
    }

    /**
     * Get candidate card fields for kanban board display (task-wbs-026).
     *
     * @param string $id
     * @return JsonResponse
     */
    public function card(string $id): JsonResponse
    {
        $candidate = Candidate::findOrFail($id);

        return response()->json([
            'data' => $candidate->cardFields(),
        ]);
    }

    /**
     * Upload resume file for a candidate.
     *
     * @param Request $request
     * @param string $id
     * @return JsonResponse
     */
    public function resumeUpload(Request $request, string $id): JsonResponse
    {
        $candidate = Candidate::findOrFail($id);

        $validated = $request->validate([
            'file' => 'required|file|max:10240|mimes:pdf,doc,docx',
        ]);

        $path = $request->file('file')->store('resumes/' . $candidate->id, 'private');

        $candidate->update(['resume_file' => $path]);

        return response()->json([
            'message' => 'Resume uploaded successfully.',
            'data' => [
                'candidate_id' => $candidate->id,
                'resume_file' => $path,
                'file_size' => $request->file('file')->getSize(),
                'mime_type' => $request->file('file')->getMimeType(),
            ],
        ], 201);
    }

    /**
     * Get resume upload status for a candidate.
     *
     * @param string $id
     * @return JsonResponse
     */
    public function resumeStatus(string $id): JsonResponse
    {
        $candidate = Candidate::findOrFail($id);

        return response()->json([
            'data' => [
                'candidate_id' => $candidate->id,
                'has_resume' => ! is_null($candidate->resume_file),
                'resume_file' => $candidate->resume_file,
                'uploaded_at' => $candidate->resume_file ? $candidate->updated_at?->toIso8601String() : null,
            ],
        ]);
    }

    /**
     * Hiring dashboard metrics (task-wbs-035).
     *
     * @return JsonResponse
     */
    public function dashboard(): JsonResponse
    {
        $totalCandidates = Candidate::count();
        $byStatus = Candidate::whereNotNull('status')
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->all();

        $interviewCount = \App\Models\Interview::count();
        $interviewByStatus = \App\Models\Interview::selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->all();

        $offerCount = JobOffer::count();
        $offerByStatus = JobOffer::selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->all();

        $evaluationCount = \App\Models\InterviewEvaluation::count();
        $avgRating = \App\Models\InterviewEvaluation::avg('overall_rating');

        $hireRate = $totalCandidates > 0
            ? round((($byStatus['hired'] ?? 0) / $totalCandidates) * 100, 2)
            : 0;

        return response()->json([
            'data' => [
                'candidates' => [
                    'total' => $totalCandidates,
                    'by_status' => $byStatus,
                    'hire_rate_percent' => $hireRate,
                ],
                'interviews' => [
                    'total' => $interviewCount,
                    'by_status' => $interviewByStatus,
                ],
                'offers' => [
                    'total' => $offerCount,
                    'by_status' => $offerByStatus,
                ],
                'evaluations' => [
                    'total' => $evaluationCount,
                    'average_rating' => $avgRating ? round($avgRating, 2) : null,
                ],
            ],
        ]);
    }
}
