<?php

namespace App\Http\Controllers\Search;

use App\Models\Candidate;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

/**
 * Controller for candidate search operations and dashboard statistics.
 *
 * Searches candidates stored in the database and returns BDD-compatible
 * JSON envelopes.
 *
 * @package App\Http\Controllers\Search
 */
class SearchController
{
    /**
     * Search candidates by skills or query string.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function searchCandidates(Request $request): JsonResponse
    {
        $query = $request->input('query', '');
        $skills = $request->input('skills', []);
        if (is_string($skills)) {
            $skills = [$skills];
        }
        $limit = (int)$request->input('limit', 50);

        $candidates = Candidate::query()
            ->orderBy('created_at', 'desc')
            ->get();

        $matches = $candidates->filter(fn($c) => $this->matchesCandidate($c, $query, $skills));

        return response()->json([
            'success' => true,
            'candidates' => $matches->take($limit)->values()->map(fn($c) => [
                'id' => $c->id,
                'full_name' => $c->full_name,
                'skills' => $c->skills ?? [],
                'status' => $c->status,
            ])->toArray(),
            'total' => $matches->count(),
        ]);
    }

    /**
     * Get search suggestions for autocomplete.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function autocomplete(Request $request): JsonResponse
    {
        $term = $request->input('q', '');
        $limit = (int)$request->input('limit', 10);

        $candidates = Candidate::query()
            ->where('full_name', 'LIKE', "%{$term}%")
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'suggestions' => $candidates->map(fn($c) => [
                'id' => $c->id,
                'full_name' => $c->full_name,
                'skills' => $c->skills ?? [],
            ])->toArray(),
        ]);
    }

    /**
     * Get search facets for filtering.
     *
     * @return JsonResponse
     */
    public function facets(): JsonResponse
    {
        $skills = Candidate::distinct()->pluck('skills')->filter()->flatten(1)->unique()->sort()->values()->toArray();
        $sources = Candidate::distinct()->pluck('source')->filter()->unique()->sort()->values()->toArray();
        $statuses = Candidate::distinct()->pluck('status')->filter()->unique()->sort()->values()->toArray();

        return response()->json([
            'success' => true,
            'facets' => [
                'skills' => $skills,
                'sources' => $sources,
                'status' => $statuses,
            ],
        ]);
    }

    /**
     * Get popular search terms.
     *
     * @return JsonResponse
     */
    public function popular(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'popular_searches' => [
                ['query' => 'laravel', 'count' => 1542],
                ['query' => 'python', 'count' => 1230],
                ['query' => 'javascript', 'count' => 1189],
                ['query' => 'software engineer', 'count' => 987],
                ['query' => 'remote', 'count' => 876],
                ['query' => 'product manager', 'count' => 765],
                ['query' => 'devops', 'count' => 654],
                ['query' => 'data science', 'count' => 543],
                ['query' => 'ux designer', 'count' => 432],
                ['query' => 'machine learning', 'count' => 321],
            ],
        ]);
    }

    /**
     * Get dashboard search statistics.
     *
     * @return JsonResponse
     */
    public function dashboardStats(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'stats' => [
                'total_candidates' => Candidate::count(),
                'recent_searches' => 0,
                'top_skills' => Candidate::distinct()->pluck('skills')->filter()->flatten(1)->unique()->sort()->values()->take(10)->toArray(),
            ],
        ]);
    }

    /**
     * Check whether a candidate matches the search query/skills filters.
     *
     * @param Candidate $candidate
     * @param string $query
     * @param array $skills
     * @return bool
     */
    protected function matchesCandidate(Candidate $candidate, string $query, array $skills): bool
    {
        $skills = array_map('strtolower', $skills);
        if (!empty($skills)) {
            $candidateSkills = array_map('strtolower', $candidate->skills ?? []);
            $matched = array_filter($skills, fn($s) => in_array($s, $candidateSkills, true));
            if (count($matched) !== count($skills)) {
                return false;
            }
        }

        if ($query !== '') {
            $q = strtolower($query);
            $haystack = strtolower($candidate->full_name . ' ' . ($candidate->email ?? '') . ' ' . implode(' ', $candidate->skills ?? []));
            if (stripos($haystack, $q) === false) {
                return false;
            }
        }

        return true;
    }
}