<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\GenerativeUI\GenerativeUISchemaController;
use App\Http\Controllers\TalentAcquisitionController;
use App\Modules\Assessment\AssessmentController;

/*
|--------------------------------------------------------------------------
| Talent Acquisition API Routes
|--------------------------------------------------------------------------
|
| These routes are loaded by the service provider within a group
| which contains the "api" middleware group.
|
*/

Route::middleware(['api'])->prefix('v1')->group(function () {
    // Generative UI Schema endpoints
    Route::middleware(['\\App\\Http\\Middleware\\ApiAuthMiddleware'])->group(function () {
        Route::post('generative-ui/dashboard-schema', [GenerativeUISchemaController::class, 'dashboardSchema']);
    });

    // Assessment endpoints (authenticated)
    Route::middleware(['\\App\\Http\\Middleware\\ApiAuthMiddleware'])->group(function () {
        Route::apiResource('assessments', AssessmentController::class)
            ->only(['index', 'show', 'store', 'update'])
            ->scoped([
                'assessment' => 'candidate_id',
            ]);

        Route::post('assessments/{candidateId}', [AssessmentController::class, 'assess'])
            ->where('candidateId', '[0-9a-f-]+');
    });

    // Talent acquisition endpoints
    Route::middleware('\\App\\Http\\Middleware\\ApiAuthMiddleware')->group(function () {
        Route::post('talent/screen', [TalentAcquisitionController::class, 'screen']);
        Route::post('talent/shortlist-top', [TalentAcquisitionController::class, 'shortlistTop']);
        Route::get('talent/screening/{jobId}', [TalentAcquisitionController::class, 'screeningStatus'])
            ->where('jobId', '[0-9a-f-]+');
    });

    // HR department management endpoints
    Route::prefix('hr')->group(function () {
        Route::get('departments', [App\Modules\HR\Http\Controllers\API\DepartmentController::class, 'index']);
        Route::post('departments', [App\Modules\HR\Http\Controllers\API\DepartmentController::class, 'store']);
        Route::get('departments/{id}', [App\Modules\HR\Http\Controllers\API\DepartmentController::class, 'show']);
        Route::put('departments/{id}', [App\Modules\HR\Http\Controllers\API\DepartmentController::class, 'update']);
        Route::delete('departments/{id}', [App\Modules\HR\Http\Controllers\API\DepartmentController::class, 'destroy']);
        Route::get('departments/{id}/employees', [App\Modules\HR\Http\Controllers\API\DepartmentController::class, 'employees']);
        Route::get('stats', [App\Modules\HR\Http\Controllers\API\UserController::class, 'statsOverview']);
    });

    // Audit log endpoints
    Route::prefix('audit')->group(function () {
        Route::get('logs', [App\Http\Controllers\RBAC\AuditController::class, 'index']);
        Route::get('stats', [App\Http\Controllers\RBAC\AuditController::class, 'statistics']);
    });

    // Candidate search endpoints
    Route::middleware(['\\App\\Http\\Middleware\\ApiAuthMiddleware'])->prefix('search')->group(function () {
        Route::get('candidates', [App\Http\Controllers\Search\SearchController::class, 'searchCandidates']);
        Route::get('autocomplete', [App\Http\Controllers\Search\SearchController::class, 'autocomplete']);
        Route::get('facets', [App\Http\Controllers\Search\SearchController::class, 'facets']);
        Route::get('popular', [App\Http\Controllers\Search\SearchController::class, 'popular']);
        Route::get('dashboard-stats', [App\Http\Controllers\Search\SearchController::class, 'dashboardStats']);
    });

    // Permission escalation endpoints
    Route::middleware(['\\App\\Http\\Middleware\\ApiAuthMiddleware'])->prefix('escalation')->group(function () {
        Route::post('grant', [App\Http\Controllers\EscalationController::class, 'grant']);
        Route::post('revoke', [App\Http\Controllers\EscalationController::class, 'revoke']);
    });

// Chat endpoints (ported from cchat.adlr.ir)
// 1st evaluation: plain OpenAI chat-completions payload
Route::post('chat/completions', [App\Modules\Chat\Http\Controllers\ChatController::class, 'completions'])
    ->name('chat.completions')
    ->middleware('throttle:chat_completions');

// 2nd evaluation: legacy RAG payload with collection_id + top_k
Route::post('chat/query', [App\Modules\Chat\Http\Controllers\ChatController::class, 'query'])
    ->name('chat.query')
    ->middleware('throttle:chat_query');

// Knowledge collections available for RAG-grounded queries
Route::get('chat/collections', [App\Modules\Chat\Http\Controllers\ChatController::class, 'collections'])
    ->name('chat.collections')
    ->middleware('throttle:chat_query');
});
