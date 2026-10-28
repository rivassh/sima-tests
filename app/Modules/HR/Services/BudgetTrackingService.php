<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\DepartmentBudgetHistory;

class BudgetTrackingService
{
    public function trackDepartmentBudget(int $departmentId, float $amount, ?string $reason = null): DepartmentBudgetHistory
    {
        $department = Department::findOrFail($departmentId);

        return DB::transaction(function () use ($department, $amount, $reason) {
            $history = new DepartmentBudgetHistory([
                'department_id' => $department->id,
                'amount' => $amount,
                'effective_date' => date('Y-m-d'),
                'changed_by' => auth()->user()->name ?? 'system',
                'reason' => $reason ?? 'budget adjustment',
            ]);

            return $history->save();
        }) ? $history : null;
    }

    public function getDepartmentBudgetSummary(int $departmentId): array
    {
        $department = Department::with(['employees', 'employeeTransferHistory'])
            ->findOrFail($departmentId);

        // Calculate salary burn based on employees
        $salaryBurn = 0;
        foreach ($department->employees as $employee) {
            if (isset($employee->salary)) {
                $salaryBurn += $employee->salary;
            } else {
                // Estimate from employment type
                $baseSalary = match ($employee->employment_type) {
                    'full_time' => 50000,
                    'part_time' => 20000,
                    'contract' => 35000,
                    'intern' => 15000,
                    default => 30000,
                };
                $salaryBurn += $baseSalary * ($employee->status === 'active' ? 1 : 0);
            }
        }

        // Get budget history records
        $budgetHistory = DepartmentBudgetHistory::where('department_id', $departmentId)->latest()->first();

        return [
            'department_id' => $department->id,
            'department_name' => $department->name,
            'current_headcount' => $department->headcount ?? 0,
            'estimated_monthly_salary_burn' => $salaryBurn,
            'department_budget' => $department->budget ?? 0,
            'total_forecasted_spend' => $this->calculateForecastSpend($department),
            'budget_status' => $this->checkBudgetStatus($department, $budgetHistory, $salaryBurn),
            'last_updated' => now(),
        ];
    }

    public function calculateForecastSpend(Department $department): float
    {
        // Calculate projected spend based on forecast headcount
        $forecastHeadcount = $department->headcount ?? 0;
        $monthlyBurnRate = ($department->budget ?? 0) > 0 ? ($department->budget / max($forecastHeadcount, 1)) : 0;

        return $monthlyBurnRate * $forecastHeadcount;
    }

    protected function checkBudgetStatus(Department $department, ?DepartmentBudgetHistory $lastRecord, float $salaryBurn): array
    {
        $budget = $department->budget ?? 0;

        if ($budget <= 0) {
            return ['status' => 'no_budget', 'percentage' => 0, 'warning' => 'No budget set for this department'];
        }

        $spendRatio = $salaryBurn / max($budget, 0);

        if ($spendRatio <= 0.7) {
            return ['status' => 'healthy', 'percentage' => round($spendRatio * 100), 'warning' => null];
        }

        if ($spendRatio <= 0.9) {
            return ['status' => 'caution', 'percentage' => round($spendRatio * 100), 'warning' => 'Budget approaching limit'];
        }

        return ['status' => 'at_risk', 'percentage' => round($spendRatio * 100), 'warning' => 'Budget exceeded'];
    }

    public function getBudgetHistory(int $departmentId): Collection
    {
        return DepartmentBudgetHistory::where('department_id', $departmentId)
            ->orderBy('effective_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();
    }
}