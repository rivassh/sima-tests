<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\IndexCandidatesRequest;
use App\Models\Candidate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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
}
