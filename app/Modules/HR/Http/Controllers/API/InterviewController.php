<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Candidate;
use App\Models\Interview;
use App\Models\InterviewEvaluation;
use App\Models\JobOffer;
use App\Models\User;
use App\Services\Talent\Scheduling\InterviewIcsService;
use App\Services\Talent\Scheduling\InterviewReminderService;
use App\Services\Talent\Scheduling\InterviewScheduler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Annotations as OA;
use Symfony\Component\HttpFoundation\Response;

class InterviewController extends Controller
{
    public function __construct(
        protected InterviewScheduler $scheduler,
        protected InterviewIcsService $icsService,
        protected InterviewReminderService $reminderService
    ) {}

    /**
     * List interviews (with optional filters).
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $query = Interview::with(['candidate', 'interviewer', 'participants.user']);

        if ($request->filled('candidate_id')) {
            $query->where('candidate_id', $request->input('candidate_id'));
        }

        if ($request->filled('interviewer_id')) {
            $query->where('interviewer_id', $request->input('interviewer_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('from') && $request->filled('to')) {
            $query->whereBetween('scheduled_at', [$request->input('from'), $request->input('to')]);
        }

        $interviews = $query->orderBy('scheduled_at')->paginate(
            min(max((int) $request->input('per_page', 20), 1), 100)
        );

        return response()->json([
            'data' => $interviews->items(),
            'meta' => [
                'current_page' => $interviews->currentPage(),
                'last_page' => $interviews->lastPage(),
                'total' => $interviews->total(),
                'per_page' => $interviews->perPage(),
            ],
        ]);
    }

    /**
     * Get available interview slots for an interviewer on a date (task-wbs-029).
     *
     * @param Request $request
     * @param string  $interviewerId
     * @return JsonResponse
     */
    public function slots(Request $request, string $interviewerId): JsonResponse
    {
        $validated = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'duration_minutes' => 'sometimes|integer|min:15|max:480',
        ]);

        $user = User::find($interviewerId);
        if ($user === null) {
            return response()->json(['message' => 'Interviewer not found.'], 404);
        }

        $durationMinutes = isset($validated['duration_minutes']) ? (int) $validated['duration_minutes'] : InterviewScheduler::SLOT_DURATION_MINUTES;
        $slots = $this->scheduler->availableSlots($interviewerId, $validated['date'], $durationMinutes);

        return response()->json([
            'data' => [
                'interviewer_id' => $interviewerId,
                'date' => $validated['date'],
                'duration_minutes' => $durationMinutes,
                'slots' => $slots,
            ],
        ]);
    }

    /**
     * Schedule a new interview (task-wbs-028). Rejects on interviewer conflict.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'candidate_id' => 'required|uuid|exists:candidates,id',
            'job_post_id' => 'nullable|integer|exists:job_posts,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'sometimes|string|in:phone,video,onsite,technical,culture',
            'scheduled_at' => 'required|date',
            'duration_minutes' => 'sometimes|integer|min:15|max:480',
            'interviewer_id' => 'nullable|integer|exists:users,id',
            'timezone' => 'sometimes|string|max:64',
            'location' => 'nullable|string|max:500',
            'video_link' => 'nullable|url|max:500',
            'agenda' => 'nullable|string',
        ]);

        $durationMinutes = isset($validated['duration_minutes']) ? (int) $validated['duration_minutes'] : InterviewScheduler::SLOT_DURATION_MINUTES;

        $interview = $this->scheduler->bookSlot(array_merge($validated, [
            'duration_minutes' => $durationMinutes,
        ]));

        if ($interview === null) {
            return response()->json([
                'message' => 'Interviewer has a conflicting interview at this time.',
            ], 409);
        }

        $interview->load(['candidate', 'interviewer']);

        return response()->json([
            'message' => 'Interview scheduled successfully.',
            'data' => $interview,
        ], 201);
    }

    /**
     * Show a specific interview.
     *
     * @param string $id
     * @return JsonResponse
     */
    public function show(string $id): JsonResponse
    {
        $interview = Interview::with(['candidate', 'interviewer', 'participants.user'])->find($id);

        if ($interview === null) {
            return response()->json(['message' => 'Interview not found.'], 404);
        }

        return response()->json([
            'data' => $interview,
        ]);
    }

    /**
     * Update an interview (task-wbs-028 conflict detection on reschedule).
     *
     * @param Request $request
     * @param string  $id
     * @return JsonResponse
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $interview = Interview::find($id);

        if ($interview === null) {
            return response()->json(['message' => 'Interview not found.'], 404);
        }

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'sometimes|nullable|string',
            'type' => 'sometimes|string|in:phone,video,onsite,technical,culture',
            'status' => 'sometimes|string|in:scheduled,in_progress,completed,cancelled,no_show',
            'scheduled_at' => 'sometimes|date',
            'duration_minutes' => 'sometimes|integer|min:15|max:480',
            'interviewer_id' => 'sometimes|nullable|integer|exists:users,id',
            'timezone' => 'sometimes|string|max:64',
            'location' => 'sometimes|nullable|string|max:500',
            'video_link' => 'sometimes|nullable|url|max:500',
            'agenda' => 'sometimes|nullable|string',
            'interviewer_notes' => 'sometimes|nullable|string',
        ]);

        // validated() omits absent keys: missing interviewer_id keeps the
        // current interviewer, explicit null clears it.
        $newInterviewerId = array_key_exists('interviewer_id', $validated)
            ? ($validated['interviewer_id'] !== null ? (string) $validated['interviewer_id'] : null)
            : ($interview->interviewer_id !== null ? (string) $interview->interviewer_id : null);
        $newScheduledAt = $validated['scheduled_at'] ?? $interview->scheduled_at?->toIso8601String();
        $newDuration = $validated['duration_minutes'] ?? $interview->duration_minutes;

        if ($newInterviewerId !== null && $this->scheduler->detectConflict($newInterviewerId, $newScheduledAt, $newDuration, $id)) {
            return response()->json([
                'message' => 'Interviewer has a conflicting interview at this time.',
            ], 409);
        }

        $interview->update($validated);
        $interview->load(['candidate', 'interviewer']);

        return response()->json([
            'message' => 'Interview updated successfully.',
            'data' => $interview,
        ]);
    }

    /**
     * Cancel an interview.
     *
     * @param string $id
     * @return JsonResponse
     */
    public function destroy(string $id): JsonResponse
    {
        $interview = Interview::find($id);

        if ($interview === null) {
            return response()->json(['message' => 'Interview not found.'], 404);
        }

        $interview->update(['status' => 'cancelled']);

        return response()->json([
            'message' => 'Interview cancelled.',
        ]);
    }

    /**
     * Download ICS calendar invite for an interview (task-wbs-030).
     *
     * @param string $id
     * @return Response
     */
    public function ics(string $id): Response
    {
        $interview = Interview::with(['candidate', 'interviewer'])->find($id);

        if ($interview === null) {
            return response()->json(['message' => 'Interview not found.'], 404);
        }

        $content = $this->icsService->generate($interview);

        return response($content)
            ->header('Content-Type', 'text/calendar; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="' . $this->icsService->filename($interview) . '"');
    }

    /**
     * Get interviews for a specific candidate.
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

        $interviews = $candidate->interviews()
            ->with(['interviewer', 'participants.user'])
            ->orderBy('scheduled_at', 'desc')
            ->get();

        return response()->json([
            'data' => $interviews,
        ]);
    }

    /**
     * Queue interview reminders due at the given offset (task-wbs-031).
     * One SendInterviewReminder job per due interview is pushed onto the
     * queue (retrying on delivery failure); `sent` mirrors `dispatched`
     * for backwards compatibility with the previous synchronous response.
     *
     * @param Request $request
     * @param int     $offsetMinutes
     * @return JsonResponse
     */
    public function reminders(Request $request, int $offsetMinutes): JsonResponse
    {
        if ($offsetMinutes <= 0) {
            return response()->json([
                'message' => 'The offset must be a positive number of minutes.',
            ], 422);
        }

        $dispatched = $this->reminderService->queueDueReminders($offsetMinutes);

        return response()->json([
            'message' => "Reminders dispatched for {$offsetMinutes}-minute offset.",
            'data' => [
                'offset_minutes' => $offsetMinutes,
                'dispatched' => $dispatched,
                'sent' => $dispatched,
            ],
        ]);
    }
}
