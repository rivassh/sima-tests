<?php

use Illuminate\Support\Facades\Route;
use App\Modules\HR\Http\Controllers\API\OrgChartController;
use App\Modules\HR\Http\Controllers\API\DepartmentController;
use App\Modules\HR\Http\Controllers\API\DocumentController;
use App\Modules\HR\Http\Controllers\API\UserController;

/**
 * HR Service Routes
 * Endpoints for human resources and organizational management.
 */

Route::middleware(['auth:sanctum', 'api'])->prefix('hr')->group(function () {
    // User/employee endpoints
    Route::resource('users', UserController::class)
        ->except(['create', 'edit'])
        ->scoped([
            'user' => 'id',
        ]);

    // Department endpoints
    Route::get('departments/tree', [DepartmentController::class, 'tree']);
    Route::get('departments/{department}/employees', [DepartmentController::class, 'employees']);
    Route::get('departments/{department}/budget-history', [DepartmentController::class, 'budgetHistory']);

    // Document endpoints
    Route::apiResource('documents', DocumentController::class)
        ->except(['create', 'edit'])
        ->scoped([
            'document' => 'id',
        ]);

    // Organizational chart
    Route::get('org-chart', [OrgChartController::class, 'generate']);
    Route::get('org-chart/user/{user}', [OrgChartController::class, 'userChart']);
    Route::get('org-chart/department/{department}', [OrgChartController::class, 'departmentChart']);

    // Statistics
    Route::get('stats/overview', [UserController::class, 'statsOverview']);
    Route::get('stats/departments', [DepartmentController::class, 'statsByDepartment']);
});
