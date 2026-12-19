<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\HeadcountForecast;
use App\Modules\HR\Models\User;

class HeadcountForecastService
{
    public function forecastDepartmentHeadcount(int $departmentId, int $month, array $data = []): HeadcountForecast
    {
        $department = Department::findOrFail($departmentId);

        // Get historical data for forecasting
        $historicalData = $this->getHistoricalData($departmentId);

        $forecast = HeadcountForecast::forDepartment($departmentId, $month);

        // Calculate forecast based on historical trends
        $forecast->fill([
            'headcount_actual' => $historicalData['headcount_actual'] ?? $department->headcount ?? 0,
            'headcount_forecast' => $this->calculateForecast($historicalData, $data),
            'hire_rate_actual' => $historicalData['hire_rate_actual'] ?? $this->calculateCurrentHireRate($departmentId),
            'hire_rate_forecast' => $data['hire_rate_forecast'] ?? $this->calculateForecastHireRate($historicalData),
            'turnover_rate_actual' => $historicalData['turnover_rate_actual'] ?? $this->calculateCurrentTurnoverRate($departmentId),
            'turnover_rate_forecast' => $data['turnover_rate_forecast'] ?? $this->calculateForecastTurnoverRate($historicalData),
            'new_hires_forecast' => $this->calculateForecastNewHires($forecast->headcount_forecast, $forecast->turnover_rate_forecast, $data['attrition_target'] ?? 0.1),
            'departures_forecast' => $this->calculateForecastDepartures($forecast->headcount_forecast, $forecast->turnover_rate_forecast),
            'net_headcount_change' => $data['net_change'] ?? ($forecast->new_hires_forecast - $forecast->departures_forecast),
        ]);

        return $forecast->save() ? $forecast : null;
    }

    public function getDepartmentForecastHistory(int $departmentId, int $years = 3): Collection
    {
        $year = date('Y');
        $quarter = ceil(date('n') / 3);

        return HeadcountForecast::where('department_id', $departmentId)
            ->where('year', '>=', $year - $years + 1)
            ->orderBy('year', 'desc')
            ->orderBy('quarter', 'desc')
            ->get()
            ->map(function ($forecast) {
                $months = ['Q1', 'Q2', 'Q3', 'Q4'];
                $forecast->quarter_label = $months[$forecast->quarter - 1] ?? "Q{$forecast->quarter}";
                return $forecast;
            });
    }

    public function getDepartmentQuarterlySummary(int $departmentId): Collection
    {
        return HeadcountForecast::where('department_id', $departmentId)
            ->where('year', date('Y'))
            ->orderBy('quarter')
            ->get()
            ->map(function ($forecast) {
                $forecast->trend = $this->calculateTrend($forecast->quarter - 1 < 1 ? null : $forecast->quarter - 1, $forecast, $departmentId);
                return $forecast;
            });
    }

    public function getOrganizationWideForecast(): Collection
    {
        $departments = Department::all();

        $companySummary = $departments->map(function ($department) {
            $latestForecast = HeadcountForecast::where('department_id', $department->id)
                ->where('year', date('Y'))
                ->orderBy('quarter', 'desc')
                ->first();

            return [
                'department_id' => $department->id,
                'department_name' => $department->name,
                'current_headcount' => $department->headcount ?? 0,
                'quarterly_forecast' => $latestForecast ? $latestForecast->headcount_forecast : 0,
                'avg_annual_growth' => $latestForecast ? $this->calculateDepartmentGrowth($department->id) : 0,
            ];
        });

        $companyTotal = $companySummary->sum('quarterly_forecast');

        return collect([
            'departments' => $companySummary,
            'company_total' => $companyTotal,
            'last_updated' => now(),
        ]);
    }

    protected function getHistoricalData(int $departmentId): array
    {
        return HeadcountForecast::where('department_id', $departmentId)
            ->orderBy('year', 'desc')
            ->orderBy('quarter', 'desc')
            ->limit(4)
            ->get()
            ->map(function ($forecast) {
                $quarterMonths = ['Q1' => [1, 2, 3], 'Q2' => [4, 5, 6], 'Q3' => [7, 8, 9], 'Q4' => [10, 11, 12]];
                return [
                    'headcount_actual' => $forecast->headcount_actual ?? 0,
                    'hire_rate_actual' => $forecast->hire_rate_actual ?? 0,
                    'turnover_rate_actual' => $forecast->turnover_rate_actual ?? 0,
                ];
            })
            ->toArray();
    }

    protected function calculateForecast(array $historicalData, array $data): int
    {
        if (empty($historicalData)) {
            return $data['headcount'] ?? 0;
        }

        $avgCurrentHeadcount = collect($historicalData)->sum('headcount_actual') / count($historicalData);

        $avgHireRate = collect($historicalData)->sum('hire_rate_actual') / count($historicalData);
        $avgTurnoverRate = collect($historicalData)->sum('turnover_rate_actual') / count($historicalData);

        $currentQuarter = date('n') <= 3 ? 1 : (date('n') <= 6 ? 2 : (date('n') <= 9 ? 3 : 4));

        return (int) round($avgCurrentHeadcount + ($avgHireRate * 4 - $avgTurnoverRate * 4) / 12 * $currentQuarter);
    }

    protected function calculateCurrentHireRate(int $departmentId): float
    {
        return Department::where('id', $departmentId)
            ->with('employees')
            ->get()
            ->avg(function ($dept) {
                $total = $dept->employees->count();
                $hired = $dept->employees->where('status', 'active')->count();

                return $total > 0 ? ($hired / $total) : 0;
            });
    }

    protected function calculateCurrentTurnoverRate(int $departmentId): float
    {
        $department = Department::where('id', $departmentId)
            ->with(['employees' => function ($query) {
                $query->where('status', 'terminated');
            }])
            ->first();

        $total = $department->employees->count();

        return $total > 0 ? ($total / $total) : 0;
    }

    protected function calculateForecastHireRate(array $historicalData): float
    {
        return collect($historicalData)->avg('hire_rate_actual') * 1.1; // 10% growth assumption
    }

    protected function calculateForecastTurnoverRate(array $historicalData): float
    {
        return collect($historicalData)->avg('turnover_rate_actual') * 0.9; // 10% reduction assumption
    }

    protected function calculateForecastNewHires(int $currentHeadcount, float $turnoverRate, float $attritionTarget = 0.1): int
    {
        $effectiveTurnover = max(0, $turnoverRate - $attritionTarget);

        return (int) round($currentHeadcount * $effectiveTurnover);
    }

    protected function calculateForecastDepartures(int $currentHeadcount, float $turnoverRate): int
    {
        return (int) round($currentHeadcount * $turnoverRate);
    }

    protected function calculateTrend(int $prevQuarter, HeadcountForecast $currentForecast, int $departmentId): array
    {
        if ($prevQuarter === null) {
            return [
                'direction' => 'stable',
                'change_rate' => 0,
                'confidence' => 'low',
            ];
        }

        $prevForecast = HeadcountForecast::where('department_id', $departmentId)
            ->where('quarter', $prevQuarter)
            ->where('year', $currentForecast->year)
            ->first();

        if (! $prevForecast) {
            return [
                'direction' => 'stable',
                'change_rate' => 0,
                'confidence' => 'low',
            ];
        }

        $change = $currentForecast->headcount_forecast - $prevForecast->headcount_forecast;

        return [
            'direction' => $change > 0 ? 'up' : ($change < 0 ? 'down' : 'stable'),
            'change_rate' => $change,
            'confidence' => 'medium',
        ];
    }

    protected function calculateDepartmentGrowth(int $departmentId): float
    {
        $quarters = HeadcountForecast::where('department_id', $departmentId)
            ->where('year', '>=', date('Y') - 1)
            ->where('year', '<=', date('Y'))
            ->orderBy('year')
            ->orderBy('quarter')
            ->get()
            ->pluck('headcount_actual');

        if ($quarters->count() < 2) {
            return 0;
        }

        $latest = $quarters->last();
        $previous = $quarters->first();

        return ($latest - $previous) / $previous;
    }
}