<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\IndexCandidatesRequest;
use App\Models\Candidate;
use Illuminate\Http\JsonResponse;

class CandidateController extends Controller
{
    /**
     * Display a listing of candidates with search and filtering.
     *
     * @param IndexCandidatesRequest $request
     * @return JsonResponse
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
                // Surface the job-board status on every row so the kanban board
                // can group candidates by their JobVision application status.
                $row['board_status'] = $row['board_status'] ?? null;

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
     * @return JsonResponse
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
     * @return JsonResponse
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
}
