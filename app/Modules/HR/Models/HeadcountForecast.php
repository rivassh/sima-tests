<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class HeadcountForecast extends Model
{
    use SoftDeletes;

    protected $table = 'hr_headcount_forecasts';

    protected $fillable = [
        'id',
        'department_id',
        'year',
        'quarter',
        'headcount_actual',
        'headcount_forecast',
        'hire_rate_actual',
        'hire_rate_forecast',
        'turnover_rate_actual',
        'turnover_rate_forecast',
        'new_hires_forecast',
        'departures_forecast',
        'net_headcount_change',
        'notes',
        'metadata',
    ];

    protected $casts = [
        'year' => 'integer',
        'quarter' => 'integer',
        'headcount_actual' => 'integer',
        'headcount_forecast' => 'integer',
        'hire_rate_actual' => 'decimal:2',
        'hire_rate_forecast' => 'decimal:2',
        'turnover_rate_actual' => 'decimal:2',
        'turnover_rate_forecast' => 'decimal:2',
        'new_hires_forecast' => 'integer',
        'departures_forecast' => 'integer',
        'net_headcount_change' => 'integer',
        'metadata' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function setQuarter(int $month): array
    {
        $month = max(1, min(12, $month));
        $quarter = ceil($month / 3);

        return ['year' => $month <= 3 && $month > 0 ? date('Y') - 1 : date('Y'), 'quarter' => $quarter];
    }

    public static function forDepartment(int $departmentId, int $month = null): HeadcountForecast
    {
        $data = new static();
        $data->department_id = $departmentId;

        if ($month) {
            $quarterData = $data->setQuarter($month);
            $data->year = $quarterData['year'];
            $data->quarter = $quarterData['quarter'];
        }

        // Check for existing forecast
        $existing = static::where('department_id', $departmentId)
            ->where('year', $data->year)
            ->where('quarter', $data->quarter)
            ->first();

        if ($existing) {
            return $existing;
        }

        return $data;
    }
}