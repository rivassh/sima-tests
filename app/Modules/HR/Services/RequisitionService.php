<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Requisition;
use App\Modules\HR\Models\RequisitionApprovalStep;
use App\Modules\HR\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RequisitionService
{
    public function createRequisition(array $data, User $requester): Requisition
    {
        $data['status'] = Requisition::STATUS_DRAFT;
        $data['requested_by'] = $requester->id;
        $data['priority'] = $data['priority'] ?? Requisition::PRIORITY_MEDIUM;
        $data['source'] = $data['source'] ?? 'hr';

        $requisition = Requisition::create($data);

        // Create default approval step for the requester
        $this->createApprovalStep($requisition, $requester, 1);

        return $requisition;
    }

    public function submitForApproval(Requisition $requisition, User $submitter): bool
    {
        if (!$requisition->canBeApproved()) {
            return false;
        }

        $requisition->update(['status' => Requisition::STATUS_PENDING]);

        // Create initial approval step at level 1
        return $this->createApprovalStep($requisition, $submitter, 1);
    }

    public function processApprovalStep(Requisition $requisition, User $approver, string $decision, ?string $comments = null): bool
    {
        $approvalStep = $requisition->approvalSteps()
            ->where('approver_id', $approver->id)
            ->where('status', RequisitionApprovalStep::STATUS_PENDING)
            ->latest('level')
            ->first();

        if (!$approvalStep) {
            return false;
        }

        DB::transaction(function () use ($requisition, $approvalStep, $decision, $comments) => {
            if ($decision === 'approve') {
                $approvalStep->update([
                    'status' => RequisitionApprovalStep::STATUS_APPROVED,
                    'approved_at' => now(),
                ]);

                $nextLevel = $approvalStep->level + 1;
                $totalLevels = $requisition->approvalSteps()->max('level') ?? 1;

                if ($nextLevel > $totalLevels) {
                    // All approvals complete, mark requisition as approved
                    $requisition->update(['status' => Requisition::STATUS_APPROVED, 'approved_at' => now()]);
                } else {
                    // Create next approval step
                    $this->createApprovalStep($requisition, null, $nextLevel);
                }
            } elseif ($decision === 'reject') {
                $approvalStep->update([
                    'status' => RequisitionApprovalStep::STATUS_REJECTED,
                    'rejected_at' => now(),
                    'comments' => $comments,
                ]);

                $requisition->update(['status' => Requisition::STATUS_REJECTED, 'rejection_reason' => $comments]);
            }
        });

        return true;
    }

    public function rejectRequisition(Requisition $requisition, User $requester, string $reason): bool
    {
        $requisition->update([
            'status' => Requisition::STATUS_REJECTED,
            'rejection_reason' => $reason,
        ]);

        return true;
    }

    public function fulfillRequisition(Requisition $requisition): bool
    {
        $requisition->update(['status' => Requisition::STATUS_FULFILLED]);

        // Optionally create applications from fulfilled requisition
        return true;
    }

    public function getPendingApprovals(User $approver, int $maxLevel = null): Collection
    {
        $query = RequisitionApprovalStep::pending()
            ->where('approver_role', $approver->getRoleNames()->first() ?? '');

        if ($maxLevel) {
            $query->where('level', '<=', $maxLevel);
        }

        return $query->with('requisition')->get();
    }

    public function getRequisitionApprovalChain(Requisition $requisition): Collection
    {
        return $requisition->approvalSteps()
            ->with('approver')
            ->orderBy('level')
            ->get();
    }

    protected function createApprovalStep(Requisition $requisition, ?User $approver, int $level): RequisitionApprovalStep
    {
        $approverId = $approver ? $approver->id : null;
        $approverRole = $approver ? $approver->getRoleNames()->first() ?? '' : '';

        return RequisitionApprovalStep::create([
            'requisition_id' => $requisition->id,
            'level' => $level,
            'approver_id' => $approverId,
            'approver_role' => $approverRole,
            'status' => RequisitionApprovalStep::STATUS_PENDING,
        ]);
    }
}