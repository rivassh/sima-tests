<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Candidate;
use App\Models\JobOffer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Annotations as OA;

class JobOfferController extends Controller
{
    /**
     * List job offers (with optional filters).
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $query = JobOffer::with(['candidate', 'jobPost', 'createdBy']);

        if ($request->filled('candidate_id')) {
            $query->where('candidate_id', $request->input('candidate_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $offers = $query->orderBy('created_at', 'desc')
            ->paginate(min(max((int) $request->input('per_page', 20), 1), 100));

        return response()->json([
            'data' => $offers->items(),
            'meta' => [
                'current_page' => $offers->currentPage(),
                'last_page' => $offers->lastPage(),
                'total' => $offers->total(),
                'per_page' => $offers->perPage(),
            ],
        ]);
    }

    /**
     * Create a job offer (task-wbs-034).
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'candidate_id' => 'required|uuid|exists:candidates,id',
            'job_post_id' => 'nullable|uuid|exists:job_posts,id',
            'position_title' => 'required|string|max:255',
            'salary_amount' => 'required|numeric|min:0',
            'currency' => 'sometimes|string|size:3',
            'employment_type' => 'sometimes|string|in:full_time,part_time,contract,internship',
            'start_date' => 'sometimes|nullable|date',
            'benefits' => 'sometimes|nullable|string',
            'terms' => 'sometimes|nullable|string',
            'status' => 'sometimes|string|in:draft,sent,accepted,rejected,withdrawn',
            'created_by' => 'sometimes|nullable|uuid|exists:users,id',
        ]);

        $offer = JobOffer::create(array_merge($validated, [
            'status' => $validated['status'] ?? 'draft',
        ]));

        $offer->load(['candidate', 'jobPost', 'createdBy']);

        return response()->json([
            'message' => 'Job offer created successfully.',
            'data' => $offer,
        ], 201);
    }

    /**
     * Show a specific job offer.
     *
     * @param string $id
     * @return JsonResponse
     */
    public function show(string $id): JsonResponse
    {
        $offer = JobOffer::with(['candidate', 'jobPost', 'createdBy'])->find($id);

        if ($offer === null) {
            return response()->json(['message' => 'Job offer not found.'], 404);
        }

        return response()->json([
            'data' => $offer,
        ]);
    }

    /**
     * Update a job offer (task-wbs-034).
     *
     * @param Request $request
     * @param string  $id
     * @return JsonResponse
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $offer = JobOffer::find($id);

        if ($offer === null) {
            return response()->json(['message' => 'Job offer not found.'], 404);
        }

        $validated = $request->validate([
            'position_title' => 'sometimes|string|max:255',
            'salary_amount' => 'sometimes|numeric|min:0',
            'currency' => 'sometimes|string|size:3',
            'employment_type' => 'sometimes|string|in:full_time,part_time,contract,internship',
            'start_date' => 'sometimes|nullable|date',
            'benefits' => 'sometimes|nullable|string',
            'terms' => 'sometimes|nullable|string',
            'status' => 'sometimes|string|in:draft,sent,accepted,rejected,withdrawn',
            'rejection_reason' => 'sometimes|nullable|string',
        ]);

        if (isset($validated['status']) && $validated['status'] === 'sent' && $offer->status === 'draft') {
            $validated['sent_at'] = now();
        }

        if (isset($validated['status']) && in_array($validated['status'], ['accepted', 'rejected'])) {
            $validated['responded_at'] = now();
        }

        $offer->update($validated);
        $offer->load(['candidate', 'jobPost', 'createdBy']);

        return response()->json([
            'message' => 'Job offer updated successfully.',
            'data' => $offer,
        ]);
    }

    /**
     * Accept a job offer (task-wbs-034).
     *
     * @param string $id
     * @return JsonResponse
     */
    public function accept(string $id): JsonResponse
    {
        $offer = JobOffer::find($id);

        if ($offer === null) {
            return response()->json(['message' => 'Job offer not found.'], 404);
        }

        if (! $offer->canAccept()) {
            return response()->json([
                'message' => 'Job offer cannot be accepted in current status.',
            ], 409);
        }

        $offer->update([
            'status' => 'accepted',
            'responded_at' => now(),
        ]);
        $offer->load(['candidate', 'jobPost', 'createdBy']);

        return response()->json([
            'message' => 'Job offer accepted.',
            'data' => $offer,
        ]);
    }

    /**
     * Reject a job offer (task-wbs-034).
     *
     * @param Request $request
     * @param string  $id
     * @return JsonResponse
     */
    public function reject(Request $request, string $id): JsonResponse
    {
        $offer = JobOffer::find($id);

        if ($offer === null) {
            return response()->json(['message' => 'Job offer not found.'], 404);
        }

        if (! $offer->canReject()) {
            return response()->json([
                'message' => 'Job offer cannot be rejected in current status.',
            ], 409);
        }

        $validated = $request->validate([
            'rejection_reason' => 'sometimes|nullable|string',
        ]);

        $offer->update([
            'status' => 'rejected',
            'responded_at' => now(),
            'rejection_reason' => $validated['rejection_reason'] ?? null,
        ]);
        $offer->load(['candidate', 'jobPost', 'createdBy']);

        return response()->json([
            'message' => 'Job offer rejected.',
            'data' => $offer,
        ]);
    }

    /**
     * Get job offers for a specific candidate.
     *
     * @param string $candidateId
     * @return JsonResponse
     */
    public function forCandidate(string $candidateId): JsonResponse
    {
        $candidate = Candidate::find($candidateId);

        if ($candidate === null) {
            return response()->json(['message' => 'Candidate not found.'], 404);
        }

        $offers = $candidate->jobOffers()->orderBy('created_at', 'desc')->get();

        return response()->json([
            'data' => $offers,
        ]);
    }
}
