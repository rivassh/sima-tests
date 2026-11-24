<?php

declare(strict_types=1);

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Candidate;
use App\Models\JobPost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="HR Job Posts",
 *     description="HR job posts"
 * )
 *
 * Lists job posts with per-status candidate counts for the per-job kanban.
 *
 * `job_posts.status` is an enum of `active|closed|draft`, so "inactive" is
 * modelled here as `closed` + `draft`. The candidate board columns are the
 * fixed set `applied|reviewed|shortlisted|rejected|hired` (archived excluded).
 */
class JobPostController extends Controller
{
    /**
     * Candidate statuses surfaced as kanban columns, in board order.
     *
     * @var list<string>
     */
    private const BOARD_STATUSES = ['applied', 'reviewed', 'shortlisted', 'rejected', 'hired'];

    /**
     * GET /api/v1/hr/jobs?status=active|inactive|all&q=
     *
     * @OA\Get(
     *     path="/api/v1/hr/jobs",
     *     tags={"HR Job Posts"},
     *     summary="List job posts",
     *     description="List job posts with per-status candidate counts.",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Job posts",
     *         @OA\JsonContent(type="object")
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $status = (string) $request->input('status', 'active');
        $q = trim((string) $request->input('q', ''));

        $query = JobPost::query();

        if ($status === 'active') {
            $query->where('status', 'active');
        } elseif ($status === 'inactive') {
            $query->whereIn('status', ['closed', 'draft']);
        }
        // 'all' (or anything else) applies no status constraint.

        if ($q !== '') {
            $query->where(function ($query) use ($q) {
                $query->where('title', 'like', "%{$q}%")
                    ->orWhere('company', 'like', "%{$q}%");
            });
        }

        $jobs = $query->orderByDesc('id')->get();

        $countsByJob = $this->candidateCountsByJob();
        $boardStatusCountsByJob = $this->candidateBoardStatusCountsByJob();

        $data = $jobs->map(function (JobPost $job) use ($countsByJob, $boardStatusCountsByJob): array {
            $statusCounts = $countsByJob[$job->id] ?? [];
            $boardStatusCounts = $boardStatusCountsByJob[$job->id] ?? [];

            $byStatus = [];
            $candidateCount = 0;
            foreach (self::BOARD_STATUSES as $statusKey) {
                $count = (int) ($statusCounts[$statusKey] ?? 0);
                $byStatus[$statusKey] = $count;
                $candidateCount += $count;
            }

            // Fallback for empty/unmigrated/unbackfilled board_status: derive a
            // usable board column map from internal statuses so the kanban can
            // render columns/cards when candidates exist but board_status is
            // missing. Authoritative board_status remains preferred when present.
            if ($boardStatusCounts === [] && $candidateCount > 0) {
                $boardStatusCounts = $this->boardStatusFallbackFromStatusCounts($statusCounts);
            }

            return [
                'id' => $job->id,
                'title' => $job->title,
                'company' => $job->company,
                'location' => $job->location,
                'status' => $job->status,
                'candidate_count' => $candidateCount,
                'candidates_by_status' => $byStatus,
                'candidates_by_board_status' => $boardStatusCounts,
            ];
        })->values();

        return response()->json(['data' => $data]);
    }

    /**
     * Aggregate candidate counts per job and status in a single query.
     *
     * @return array<int, array<string, int>>
     */
    private function candidateCountsByJob(): array
    {
        $rows = Candidate::query()
            ->whereNotNull('job_post_id')
            ->selectRaw('job_post_id, status, COUNT(*) as aggregate')
            ->groupBy('job_post_id', 'status')
            ->get();

        $byJob = [];
        foreach ($rows as $row) {
            $jobId = (int) $row->job_post_id;
            $status = $row->status ?? Candidate::STATUS_APPLIED;
            $byJob[$jobId][$status] = (int) $row->aggregate;
        }

        return $byJob;
    }

    /**
     * Aggregate candidate counts per job and job-board status (`board_status`)
     * in a single query. Null `board_status` values are skipped so the board
     * columns only ever contain real JobVision application-status labels.
     *
     * @return array<int, array<string, int>>
     */
    private function candidateBoardStatusCountsByJob(): array
    {
        $rows = Candidate::query()
            ->whereNotNull('job_post_id')
            ->whereNotNull('board_status')
            ->selectRaw('job_post_id, board_status, COUNT(*) as aggregate')
            ->groupBy('job_post_id', 'board_status')
            ->get();

        $byJob = [];
        foreach ($rows as $row) {
            $jobId = (int) $row->job_post_id;
            $boardStatus = $row->board_status;

            if (! is_string($boardStatus) || $boardStatus === '') {
                continue;
            }

            $byJob[$jobId][$boardStatus] = (int) $row->aggregate;
        }

        return $byJob;
    }

    /**
     * Build a fallback board-status column map from internal status counts.
     *
     * @param array<string, int> $statusCounts
     * @return array<string, int>
     */
    private function boardStatusFallbackFromStatusCounts(array $statusCounts): array
    {
        $map = [];

        foreach (self::BOARD_STATUSES as $statusKey) {
            $count = (int) ($statusCounts[$statusKey] ?? 0);
            if ($count > 0) {
                $map[$statusKey] = $count;
            }
        }

        if ($map !== []) {
            return $map;
        }

        foreach ($statusCounts as $statusKey => $count) {
            $count = (int) $count;
            if ($count <= 0 || $statusKey === 'archived' || $statusKey === '') {
                continue;
            }
            $map[(string) $statusKey] = $count;
        }

        return $map;
    }
}