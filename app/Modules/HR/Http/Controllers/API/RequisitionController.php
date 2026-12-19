<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Requisition;
use App\Modules\HR\Services\BudgetTrackingService;
use App\Modules\HR\Services\HeadcountForecastService;
use App\Modules\HR\Services\RequisitionService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class RequisitionController extends Controller
{
    protected RequisitionService $requisitionService;
    protected HeadcountForecastService $headcountForecastService;
    protected BudgetTrackingService $budgetTrackingService;

    public function __construct(
        RequisitionService $requisitionService,
        HeadcountForecastService $headcountForecastService,
        BudgetTrackingService $budgetTrackingService,
    ) {
        $this->requisitionService = $requisitionService;
        $this->headcountForecastService = $headcountForecastService;
        $this->budgetTrackingService = $budgetTrackingService;
    }

    public function index(Request $request): JsonResponse
    {
        $query = Requisition::with(['department', 'requestedBy', 'approvedBy'])
            ->when($request->has('status'), fn($q) => $q->where('status', $request->input('status')))
            ->when($request->has('department_id'), fn($q) => $q->where('department_id', $request->input('department_id')))
            ->when($request->has('priority'), fn($q) => $q->where('priority', $request->input('priority')))
            ->orderBy('created_at', 'desc');

        $requests = $request->input('per_page', 20);
        $perPage = min(max($requests, 1), 100);

        $requisitions = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $requisitions->map($this->present)->toArray(),
            'total' => $requisitions->total(),
            'current_page' => $requisitions->currentPage(),
            'last_page' => $requisitions->lastPage(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $requisition = Requisition::with(['department', 'requestedBy', 'approvedBy', 'approvalSteps.approver'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'requisition' => $this->present($requisition),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'department_id' => 'required|exists:departments,id',
            'job_post_id' => 'nullable|exists:ats_job_posts,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'headcount' => 'required|integer|min:1',
            'openings' => 'nullable|integer|min:1',
            'employment_type' => 'nullable|string|max:50',
            'location' => 'nullable|string|max:255',
            'budget' => 'nullable|numeric|min:0',
            'salary_range_min' => 'nullable|numeric',
            'salary_range_max' => 'nullable|numeric',
            'required_skills' => 'nullable|array',
            'required_experience_years' => 'nullable|integer',
            'required_education' => 'nullable|string',
            'priority' => 'nullable|in:low,medium,high,critical',
            'notes' => 'nullable|string',
            'expected_hire_date' => 'nullable|date',
        ]);

        $requisition = $this->requisitionService->createRequisition($validated, $request->user());

        return response()->json([
            'success' => true,
            'requisition' => $this->present($requisition),
        ], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $requisition = Requisition::findOrFail($id);

        if (!$requisition->isDraft() && !$requisition->canBeApproved()) {
            return response()->json([
                'error' => 'Cannot edit requisition in current state',
                'message' => sprintf('Cannot edit requisition with status %s', $requisition->status),
            ], 422);
        }

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|nullable|string',
            'department_id' => 'sometimes|required|exists:departments,id',
            'headcount' => 'sometimes|required|integer|min:1',
            'employment_type' => 'sometimes|nullable|string|max:50',
            'location' => 'sometimes|nullable|string|max:255',
            'budget' => 'sometimes|nullable|numeric|min:0',
            'priority' => 'sometimes|nullable|in:low,medium,high,critical',
            'notes' => 'sometimes|nullable|string',
            'expected_hire_date' => 'sometimes|nullable|date',
            'metadata' => 'sometimes|array',
        ]);

        $requisition->update($validated);

        // Track budget changes
        if ($request->has('budget')) {
            $previousBudget = $requisition->getAttribute('budget') ?? null;
            if ($previousBudget !== $validated['budget'] && $previousBudget !== null) {
                $this->budgetTrackingService->trackDepartmentBudget(
                    $requisition->department_id ?? 0,
                    $validated['budget'],
                    sprintf('Budget updated on requisition %s', $requisition->id)
                );
            }
        }

        return response()->json([
            'success' => true,
            'requisition' => $this->present($requisition->refresh()),
        ]);
    }

    public function destroy(string $id): JsonResponse
    {
        $requisition = Requisition::find($id);

        if (!$requisition) {
            return response()->json(['message' => 'Requisition not found'], 404);
        }

        if (!$requisition->isDraft() && !$requisition->canBeApproved()) {
            return response()->json([
                'message' => 'Cannot delete requisition in current state',
            ], 422);
        }

        $requisition->delete();

        return response()->json(['message' => 'Requisition deleted successfully']);
    }

    public function submit(string $id): JsonResponse
    {
        $requisition = Requisition::findOrFail($id);

        if (!$requisition->isDraft() && !$requisition->canBeApproved()) {
            return response()->json([
                'error' => 'Requisition cannot be submitted',
                'message' => sprintf('Status is %s', $requisition->status),
            ], 422);
        }

        $submitted = $this->requisitionService->submitForApproval($requisition, $request->user());

        return response()->json([
            'success' => true,
            'message' => sprintf('Requisition %s submitted for approval', $requisition->id),
            'requisition' => $this->present($requisition),
        ]);
    }

    public function approve(string $id): JsonResponse
    {
        $requisition = Requisition::findOrFail($id);

        $decision = $request->input('decision', 'approve');

        if (!in_array($decision, ['approve', 'reject'])) {
            return response()->json([
                'error' => 'Invalid decision',
                'message' => 'Decision must be "approve" or "reject"',
            ], 422);
        }

        $this->requisitionService->processApprovalStep(
            $requisition,
            $request->user(),
            $decision,
            $request->input('comments')
        );

        return response()->json([
            'success' => true,
            'requisition' => $this->present($requisition->refresh()),
        ]);
    }

    public function reject(string $id): JsonResponse
    {
        $requisition = Requisition::findOrFail($id);

        $this->requisitionService->rejectRequisition(
            $requisition,
            $request->user(),
            $request->input('reason') ?? 'Rejected by approver'
        );

        return response()->json([
            'success' => true,
            'requisition' => $this->present($requisition),
        ]);
    }

    public function fulfill(string $id): JsonResponse
    {
        $requisition = Requisition::findOrFail($id);

        $this->requisitionService->fulfillRequisition($requisition);

        return response()->json([
            'success' => true,
            'message' => sprintf('Requisition %s fulfilled', $requisition->id),
            'requisition' => $this->present($requisition),
        ]);
    }

    public function pendingApprovals(): JsonResponse
    {
        $approvals = $this->requisitionService->getPendingApprovals($request->user());

        return response()->json([
            'success' => true,
            'approvals' => $approvals->map($this->present),
            'total' => count($approvals),
        ]);
    }

    public function forecast(int $departmentId, int $month = null): JsonResponse
    {
        $month = $month ?? date('n');
        $forecast = $this->headcountForecastService->forecastDepartmentHeadcount(
            $departmentId,
            $month,
            ['net_change' => 0]
        );

        return response()->json([
            'success' => true,
            'forecast' => $this->present($forecast),
        ]);
    }

    public function budgetSummary(int $departmentId): JsonResponse
    {
        $summary = $this->budgetTrackingService->getDepartmentBudgetSummary($departmentId);

        return response()->json([
            'success' => true,
            'summary' => $summary,
        ]);
    }

    public function budgetHistory(int $departmentId): JsonResponse
    {
        $history = $this->budgetTrackingService->getBudgetHistory($departmentId);

        return response()->json([
            'success' => true,
            'history' => $history->map(function ($h) {
                return [
                    'id' => $h->id,
                    'amount' => $h->amount,
                    'effective_date' => $h->effective_date,
                    'changed_by' => $h->changed_by,
                    'reason' => $h->reason,
                    'created_at' => $h->created_at,
                ];
            })->toArray(),
        ]);
    }

    public function companyForecast(): JsonResponse
    {
        $forecast = $this->headcountForecastService->getOrganizationWideForecast();

        return response()->json([
            'success' => true,
            'forecast' => $forecast,
        ]);
    }

    protected function present(Requisition $requisition): array
    {
        return [
            'id' => $requisition->id,
            'department_id' => $requisition->department_id,
            'department_name' => $requisition->department ? $requisition->department->name : null,
            'job_post_id' => $requisition->jobPostId ?? $requisition->job_post_id,
            'title' => $requisition->title,
            'description' => $requisition->description,
            'headcount' => $requisition->headcount,
            'openings' => $requisition->openings,
            'employment_type' => $requisition->employment_type,
            'location' => $requisition->location,
            'budget' => $requisition->budget,
            'salary_range_min' => $requisition->salary_range_min,
            'salary_range_max' => $requisition->salary_range_max,
            'required_skills' => $requisition->required_skills ?? [],
            'required_experience_years' => $requisition->required_experience_years,
            'required_education' => $requisition->required_education,
            'priority' => $requisition->priority,
            'status' => $requisition->status,
            'requested_by' => $requisition->requested_by,
            'approved_by' => $requisition->approved_by,
            'rejection_reason' => $requisition->rejection_reason,
            'expected_hire_date' => $requisition->expected_hire_date,
            'notes' => $requisition->notes,
            'metadata' => $requisition->metadata,
            'source' => $requisition->source,
            'posted_at' => $requisition->posted_at,
            'created_at' => $requisition->created_at,
            'updated_at' => $requisition->updated_at,
            'approval_chain' => $requisition->approvalSteps()->map(fn($step) => [
                'level' => $step->level,
                'approver_id' => $step->approver_id,
                'status' => $step->status,
            ])->toArray(),
        ];
    }
}