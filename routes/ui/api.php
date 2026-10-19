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
    Route::get('ui/dashboard-schema', [GenerativeUISchemaController::class, 'dashboardSchema']);

    // Assessment endpoints
    Route::apiResource('assessments', AssessmentController::class)
        ->only(['index', 'show', 'store'])
        ->scoped([
            'assessment' => 'candidate_id',
        ]);

    Route::post('assessments/{candidateId}', [AssessmentController::class, 'assess'])
        ->where('candidateId', '[0-9a-f-]+');

    // Talent acquisition endpoints
    Route::post('talent/screen', [TalentAcquisitionController::class, 'screen'])
        ->middleware('throttle:screen,1');
    Route::post('talent/shortlist-top', [TalentAcquisitionController::class, 'shortlistTop'])
        ->middleware('throttle:screen,1');
    Route::get('talent/screening/{jobId}', [TalentAcquisitionController::class, 'screeningStatus'])
        ->where('jobId', '[0-9a-f-]+')
        ->middleware('throttle:screen,1');
});
