<?php

namespace App\Modules\Assessment;

use App\Database\Models\Candidate;
use App\Database\Repositories\CandidateRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssessmentController
{
    protected CandidateRepository $candidateRepository;

    public function __construct(?CandidateRepository $candidateRepository = null)
    {
        $this->candidateRepository = $candidateRepository ?? new CandidateRepository();
    }

    public function assess(Request $request, string $candidateId): JsonResponse
    {
        $validated = $request->validate([
            'technical_score' => 'required|numeric|between:0,100',
            'cultural_score' => 'required|numeric|between:0,100',
            'feedback' => 'required|string|max:2000',
            'interviewer' => 'required|string|max:255',
            'interview_date' => 'sometimes|date',
        ]);

        $candidate = $this->candidateRepository->findById($candidateId);
        if ($candidate === null) {
            return response()->json([
                'success' => false,
                'message' => 'Candidate not found',
            ], 404);
        }

        $overallScore = ($validated['technical_score'] + $validated['cultural_score']) / 2;

        $assessment = [
            'candidate_id' => $candidateId,
            'technical_score' => $validated['technical_score'],
            'cultural_score' => $validated['cultural_score'],
            'overall_score' => round($overallScore, 2),
            'feedback' => $validated['feedback'],
            'interviewer' => $validated['interviewer'],
            'interview_date' => $validated['interview_date'] ?? now()->toDateString(),
            'created_at' => now()->toISOString(),
        ];

        return response()->json([
            'success' => true,
            'assessment' => $assessment,
        ]);
    }

    public function show(string $candidateId): JsonResponse
    {
        $candidate = $this->candidateRepository->findById($candidateId);
        if ($candidate === null) {
            return response()->json([
                'success' => false,
                'message' => 'Candidate not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'candidate_id' => $candidateId,
            'candidate' => $candidate->toArray(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $page = (int)($request->input('page', 1));
        $perPage = (int)($request->input('per_page', 20));

        $result = $this->candidateRepository->findAll($page, $perPage);

        $data = array_map(fn($c) => $c->toArray(), $result['data']);

        return response()->json([
            'success' => true,
            'data' => $data,
            'total' => $result['total'],
            'page' => $result['page'],
            'per_page' => $result['per_page'],
        ]);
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
