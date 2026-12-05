<?php

declare(strict_types=1);

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Candidate;
use App\Services\Search\Services\SearchService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="HR Candidate Search",
 *     description="HR candidate search"
 * )
 *
 * Elasticsearch-backed candidate search for the HR kanban board.
 *
 * Delegates the heavy lifting to the existing {@see SearchService} (BM25 +
 * hybrid query against the `sima_candidates` index). When Elasticsearch is
 * unreachable the endpoint degrades gracefully to a SQL `LIKE` search so the
 * board never returns a 500. Results always carry a `status` field so the
 * frontend can group them into kanban columns.
 */
class CandidateKanbanSearchController extends Controller
{
    /**
     * Upper bound for a single page of search results.
     */
    private const MAX_LIMIT = 100;

    public function __construct(private readonly SearchService $searchService)
    {
    }

    /**
     * Search candidates across all statuses (frontend groups by status).
     *
     * @param Request $request
     * @return JsonResponse
     *
     * @OA\Get(
     *     path="/api/v1/hr/candidates/search",
     *     tags={"HR Candidate Search"},
     *     summary="Search candidates",
     *     description="Search candidates across all statuses.",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Search results",
     *         @OA\JsonContent(type="object")
     *     )
     * )
     */
    public function search(Request $request): JsonResponse
    {
        $limit = (int) $request->input('limit', 20);
        $limit = max(1, min($limit, self::MAX_LIMIT));
        $offset = max(0, (int) $request->input('offset', 0));

        $q = trim((string) $request->input('q', ''));
        $skills = $this->normalizeSkills($request->input('skills'));
        $jobPostId = $this->nullableInt($request, 'job_post_id');

        $params = [
            'q' => $q,
            'skills' => $skills,
            'location' => $this->nullableString($request, 'location'),
            'experience_min' => $this->nullableInt($request, 'experience_min'),
            'experience_max' => $this->nullableInt($request, 'experience_max'),
            'employment_type' => $this->nullableString($request, 'employment_type'),
            'education_level' => $this->nullableString($request, 'education_level'),
            'limit' => $limit,
            'offset' => $offset,
        ];

        // Free text is handled by SearchService as a multi_match clause. The
        // SQL fallback below still uses it as a LIKE term.

        // The Elasticsearch `sima_candidates` index does not carry
        // `job_post_id`, so a per-job search cannot be satisfied by it. Prefer
        // the SQL path whenever a job filter is present to keep results scoped
        // to the selected job.
        if ($jobPostId !== null) {
            $fallback = $this->sqlFallback($q, $skills, $request, $limit, $offset, $jobPostId);

            return response()->json([
                'results' => $fallback['results'],
                'total' => $fallback['total'],
                'took' => 0,
                'source' => 'database',
                'degraded' => true,
            ]);
        }

        try {
            $result = $this->searchService->searchCandidates($params);

            return response()->json([
                'results' => $this->decorateResults($result['results'] ?? []),
                'total' => (int) ($result['total'] ?? 0),
                'took' => (int) ($result['took'] ?? 0),
                'source' => 'elasticsearch',
                'degraded' => false,
            ]);
        } catch (\Throwable $e) {
            $fallback = $this->sqlFallback($q, $skills, $request, $limit, $offset, $jobPostId);

            return response()->json([
                'results' => $fallback['results'],
                'total' => $fallback['total'],
                'took' => 0,
                'source' => 'database',
                'degraded' => true,
            ]);
        }
    }

    /**
     * Normalise the `skills` input into a list of strings.
     *
     * Accepts a comma/space separated string or an array. Empty values are
     * filtered out so an all-empty input yields `[]`.
     *
     * @param mixed $raw
     * @return list<string>
     */
    private function normalizeSkills(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[,،\s]+/u', $raw) ?: [];
        }

        if (!is_array($raw)) {
            return [];
        }

        $skills = array_values(array_filter(array_map(
            static fn ($s) => trim((string) $s),
            $raw
        ), static fn ($s) => $s !== ''));

        return array_values(array_unique($skills));
    }

    /**
     * Ensure ES result rows always expose a `status` (and `education_level`)
     * so the kanban board can group them even when the index omits them.
     *
     * @param array<int, array<string, mixed>> $results
     * @return array<int, array<string, mixed>>
     */
    private function decorateResults(array $results): array
    {
        return array_map(static function (array $row): array {
            $row['status'] = $row['status'] ?? 'applied';
            $row['education_level'] = $row['education_level'] ?? null;
            $rawBoard = $row['board_status'] ?? null;
            $status = is_string($row['status']) && $row['status'] !== '' ? $row['status'] : 'applied';
            $effectiveBoard = (is_string($rawBoard) && trim($rawBoard) !== '')
                ? trim($rawBoard)
                : (in_array($status, ['applied', 'reviewed', 'shortlisted', 'rejected', 'hired'], true) ? $status : 'applied');
            $row['board_status'] = $effectiveBoard;
            $row['board_status_label'] = (is_string($rawBoard) && trim($rawBoard) !== '')
                ? trim($rawBoard)
                : Candidate::boardLabelForStatus($effectiveBoard);

            return $row;
        }, $results);
    }

    /**
     * SQL `LIKE` fallback used when Elasticsearch is unavailable.
     *
     * @param string $q
     * @param list<string> $skills
     * @param Request $request
     * @param int $limit
     * @param int $offset
     * @param int|null $jobPostId
     * @return array{results: array<int, array<string, mixed>>, total: int}
     */
    private function sqlFallback(string $q, array $skills, Request $request, int $limit, int $offset, ?int $jobPostId = null): array
    {
        $query = Candidate::query()
            ->where(function ($query) {
                $query->whereNull('status')->orWhere('status', '!=', 'archived');
            });

        if ($jobPostId !== null) {
            $query->where('job_post_id', $jobPostId);
        }

        if ($q !== '') {
            $query->where(function (Builder $query) use ($q) {
                $query->where('full_name', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhere('location', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%");
                $this->applySkillsLike($query, [$q]);
            });
        }

        if (!empty($skills)) {
            $query->where(function (Builder $query) use ($skills) {
                $this->applySkillsLike($query, $skills);
            });
        }

        $location = $this->nullableString($request, 'location');
        if ($location !== null) {
            $query->where('location', 'like', "%{$location}%");
        }

        $experienceMin = $this->nullableInt($request, 'experience_min');
        if ($experienceMin !== null) {
            $query->where('experience_years', '>=', $experienceMin);
        }

        $experienceMax = $this->nullableInt($request, 'experience_max');
        if ($experienceMax !== null) {
            $query->where('experience_years', '<=', $experienceMax);
        }

        $employmentType = $this->nullableString($request, 'employment_type');
        if ($employmentType !== null) {
            $query->where('employment_type', $employmentType);
        }

        $educationLevel = $this->nullableString($request, 'education_level');
        if ($educationLevel !== null) {
            $query->where('education_level', $educationLevel);
        }

        $total = (clone $query)->count();

        $rows = $query->orderBy('created_at', 'desc')
            ->offset($offset)
            ->limit($limit)
            ->get();

        return [
            'results' => $rows->map(static function (Candidate $c): array {
                $rawBoard = $c->board_status;
                $effectiveBoard = (is_string($rawBoard) && trim($rawBoard) !== '')
                    ? trim($rawBoard)
                    : $c->resolvedBoardStatus();

                return [
                    'id' => $c->id,
                    'first_name' => $c->first_name,
                    'last_name' => $c->last_name,
                    'full_name' => $c->full_name,
                    'email' => $c->email,
                    'phone' => $c->phone,
                    'skills' => $c->skills ?? [],
                    'experience_years' => (int) $c->experience_years,
                    'expected_salary' => $c->expected_salary,
                    'location' => $c->location,
                    'employment_type' => $c->employment_type,
                    'education_level' => $c->education_level,
                    'status' => $c->status ?? 'applied',
                    'board_status' => $effectiveBoard,
                    'board_status_label' => (is_string($rawBoard) && trim($rawBoard) !== '')
                        ? trim($rawBoard)
                        : Candidate::boardLabelForStatus($effectiveBoard),
                    'source' => $c->source,
                    'match_score' => null,
                ];
            })->values()->all(),
            'total' => $total,
        ];
    }

    /**
     * OR-apply `LIKE` matches against the `skills` JSON column, using a
     * driver-appropriate cast so the query runs on both PostgreSQL
     * (`skills::text ilike`) and SQLite/MySQL (`skills like`).
     *
     * @param Builder $query
     * @param list<string> $terms
     */
    private function applySkillsLike(Builder $query, array $terms): void
    {
        // NOTE: leading-wildcard LIKE/ILIKE on the cast jsonb `skills` column
        // cannot use a btree/GIN index, so this degraded path is a full scan.
        // Acceptable for the ES-down fallback; if the candidates table grows
        // large, add a `pg_trgm` GIN index on a `skills_text` generated column
        // (or index `skills::text` via trigram ops) to keep fallback searches
        // indexed. See the HR Kanban search plan for the follow-up.
        $isPostgres = DB::connection()->getDriverName() === 'pgsql';

        foreach ($terms as $term) {
            if ($isPostgres) {
                $query->orWhereRaw('skills::text ilike ?', ["%{$term}%"]);
            } else {
                $query->orWhere('skills', 'like', "%{$term}%");
            }
        }
    }

    /**
     * Read a nullable integer request input.
     */
    private function nullableInt(Request $request, string $key): ?int
    {
        if (! $request->filled($key)) {
            return null;
        }

        return (int) $request->input($key);
    }

    /**
     * Read a nullable, trimmed string request input.
     */
    private function nullableString(Request $request, string $key): ?string
    {
        $value = $request->input($key);

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}