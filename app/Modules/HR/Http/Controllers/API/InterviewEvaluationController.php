<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Interview;
use App\Models\InterviewEvaluation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use OpenApi\Annotations as OA;

class InterviewEvaluationController extends Controller
{
    /**
     * Submit an interviewer evaluation for an interview (task-wbs-033).
     *
     * @param Request $request
     * @param string  $interviewId
     * @return JsonResponse
     */
    public function store(Request $request, string $interviewId): JsonResponse
    {
        $interview = Interview::find($interviewId);

        if ($interview === null) {
            return response()->json(['message' => 'Interview not found.'], 404);
        }

        $validated = $request->validate([
            'overall_rating' => 'required|integer|min:1|max:5',
            'technical_rating' => 'sometimes|nullable|integer|min:1|max:5',
            'communication_rating' => 'sometimes|nullable|integer|min:1|max:5',
            'culture_fit_rating' => 'sometimes|nullable|integer|min:1|max:5',
            'strengths' => 'sometimes|nullable|string',
            'concerns' => 'sometimes|nullable|string',
            'recommendation' => 'sometimes|nullable|string',
            'hire_decision' => 'sometimes|nullable|in:hire,no_hire,maybe',
        ]);

        $evaluation = InterviewEvaluation::updateOrCreate(
            [
                'interview_id' => $interviewId,
                'interviewer_id' => $request->user()->id,
            ],
            $validated
        );

        $evaluation->load(['interview', 'interviewer']);

        return response()->json([
            'message' => 'Evaluation submitted successfully.',
            'data' => $evaluation,
        ], $evaluation->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Get evaluations for an interview.
     *
     * @param string $interviewId
     * @return JsonResponse
     */
    public function show(string $interviewId): JsonResponse
    {
        $interview = Interview::find($interviewId);

        if ($interview === null) {
            return response()->json(['message' => 'Interview not found.'], 404);
        }

        $evaluations = $interview->evaluations()->with('interviewer')->get();

        return response()->json([
            'data' => $evaluations,
        ]);
    }

    /**
     * Check if the current user has already evaluated an interview.
     *
     * @param Request $request
     * @param string  $interviewId
     * @return JsonResponse
     */
    public function hasEvaluated(Request $request, string $interviewId): JsonResponse
    {
        $interview = Interview::find($interviewId);

        if ($interview === null) {
            return response()->json(['message' => 'Interview not found.'], 404);
        }

        $evaluated = InterviewEvaluation::where('interview_id', $interviewId)
            ->where('interviewer_id', $request->user()->id)
            ->exists();

        return response()->json([
            'data' => ['evaluated' => $evaluated],
        ]);
    }
}
