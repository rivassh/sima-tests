<?php

use Illuminate\Support\Facades\Route;
use App\Modules\HR\Http\Controllers\API\UserController;
use App\Modules\HR\Http\Controllers\API\DepartmentController;
use App\Modules\HR\Http\Controllers\API\DocumentController;
use App\Modules\HR\Http\Controllers\API\OrgChartController;
use App\Modules\HR\Http\Controllers\API\CandidateController;
use App\Modules\HR\Http\Controllers\API\RequisitionController;

/*
|--------------------------------------------------------------------------
| HR API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register HR API routes for the application.
| These routes are loaded by the ServiceProvider within a group
| which contains the "api" middleware group and HR prefix.
|
*/

Route::middleware(['auth:sanctum', 'api'])->prefix('hr')->group(function () {
    // User/Employee routes
    Route::apiResource('users', UserController::class)
        ->except(['create', 'edit'])
        ->scoped([
            'user' => 'id',
        ]);
    
    Route::get('users/{user}/subordinates', [UserController::class, 'subordinates']);
    Route::get('users/{user}/reporting-line', [UserController::class, 'reportingLine']);
    Route::get('users/{user}/documents', [UserController::class, 'documents']);
    
    // Department routes
    Route::apiResource('departments', DepartmentController::class)
        ->except(['create', 'edit'])
        ->scoped([
            'department' => 'id',
        ]);
    
    Route::get('departments/tree', [DepartmentController::class, 'tree']);
    Route::get('departments/{department}/employees', [DepartmentController::class, 'employees']);
    Route::get('departments/{department}/budget-history', [DepartmentController::class, 'budgetHistory']);
    
    // Document routes
    Route::apiResource('documents', DocumentController::class)
        ->except(['create', 'edit'])
        ->scoped([
            'document' => 'id',
        ]);
    
    Route::get('documents/download/{document}', [DocumentController::class, 'download']);
    Route::get('documents/preview/{document}', [DocumentController::class, 'preview']);
    
    // Candidate management routes
    Route::get('candidates', [CandidateController::class, 'index']);
    Route::get('candidates/filters', [CandidateController::class, 'filters']);
    Route::get('candidates-stats', [CandidateController::class, 'stats']);
    Route::get('candidates/{id}', [CandidateController::class, 'show']);
    
    // Organizational chart routes
    Route::get('org-chart', [OrgChartController::class, 'generate']);
    Route::get('org-chart/user/{user}', [OrgChartController::class, 'userChart']);
    Route::get('org-chart/department/{department}', [OrgChartController::class, 'departmentChart']);
    
    // Statistics and reports
    Route::get('stats/overview', [UserController::class, 'statsOverview']);
    Route::get('stats/departments', [DepartmentController::class, 'statsByDepartment']);
});

// Requisition and workforce planning routes
Route::middleware(['auth:sanctum', 'api', 'role:admin,hiring_manager,hr'])->prefix('hr')->group(function () {
    // Requisition management
    Route::get('requisitions', [RequisitionController::class, 'index']);
    Route::get('requisitions/{requisition}', [RequisitionController::class, 'show']);
    Route::post('requisitions', [RequisitionController::class, 'store']);
    Route::put('requisitions/{requisition}', [RequisitionController::class, 'update']);
    Route::delete('requisitions/{requisition}', [RequisitionController::class, 'destroy']);

    // Requisition workflow
    Route::post('requisitions/{requisition}/submit', [RequisitionController::class, 'submit']);
    Route::post('requisitions/{requisition}/approve', [RequisitionController::class, 'approve']);
    Route::post('requisitions/{requisition}/reject', [RequisitionController::class, 'reject']);
    Route::post('requisitions/{requisition}/fulfill', [RequisitionController::class, 'fulfill']);

    // Approval dashboard
    Route::get('approvals/pending', [RequisitionController::class, 'pendingApprovals']);

    // Headcount forecasting
    Route::get('forecast/headcount/{department}', [RequisitionController::class, 'forecast']);
    Route::get('forecast/company-wide', [RequisitionController::class, 'companyForecast']);

    // Budget tracking
    Route::get('budget/{department}', [RequisitionController::class, 'budgetSummary']);
    Route::get('budget/{department}/history', [RequisitionController::class, 'budgetHistory']);
});
