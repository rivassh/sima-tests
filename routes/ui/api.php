<?php

use App\Http\Controllers\Examples\EmailSimilarityExampleController;
use App\Http\Controllers\EscalationController;
use App\Http\Controllers\GenerativeUI\GenerativeUISchemaController;
use App\Http\Controllers\RBAC\AuditController;
use App\Http\Controllers\RBAC\PermissionController;
use App\Http\Controllers\RBAC\RoleController;
use App\Http\Controllers\RBAC\UserController;
use App\Http\Controllers\Search\SearchController;
use App\Http\Controllers\TalentAcquisitionController;
use App\Modules\Assessment\AssessmentController;
use App\Modules\Chat\Http\Controllers\ChatController;
use App\Modules\Chat\Http\Middleware\StreamGuardMiddleware;
use App\Modules\HR\Http\Controllers\API\DepartmentController;
use App\Modules\HR\Http\Controllers\API\FormAssignmentController;
use App\Modules\HR\Http\Controllers\API\FormSubmissionReviewController;
use App\Modules\HR\Http\Controllers\API\JobPostController;
use App\Modules\HR\Http\Controllers\API\MyFormsController;
use App\Modules\MobileAuth\Controllers\MobileAuthController;
use App\Modules\ATS\Controllers\ATSController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| These routes are loaded by the service provider within the "api" middleware
| group. The ApiVersion middleware is applied to all API responses so that
 * every response carries an X-API-Version header reflecting the negotiated
 * version (currently v1 by default).
*/

use App\Http\Controllers\AI\HealthController;

Route::middleware(['api', \App\Http\Middleware\ApiVersionMiddleware::class])->group(function () {
    /*
     * Health and Queue endpoints (unauthenticated)
     */
    Route::get('health', [HealthController::class, 'check']);
    Route::get('queue/health', [HealthController::class, 'queueHealth']);
    /*
     * Versioned route groups — currently v1. Add additional version groups
     * (e.g. v2) as new API iterations are released. Version negotiation
     * via Accept header can be added later.
    */
    Route::prefix('v1')->group(function () {
        // v3.0 Deterministic Screening endpoints
        Route::prefix('v3/screening')->middleware('\App\Http\Middleware\ApiAuthMiddleware')->group(function () {
            Route::post('verify', [\App\Http\Controllers\Screening\V3\VerificationController::class, 'verify']);
            Route::post('screen', [\App\Http\Controllers\Screening\V3\VerificationController::class, 'screenSima']);
            Route::get('schema', [\App\Http\Controllers\Screening\V3\VerificationController::class, 'schema']);
        });
        // Health check endpoint (unauthenticated)
        Route::get('health', [HealthController::class, 'check'])->name('v1.health');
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

            // Scheduling endpoints
            Route::post('assessments/shortlist/{shortlist}/schedule', [AssessmentController::class, 'schedule'])
                ->where('shortlist', '[0-9a-f-]+')
                ->name('assessments.shortlist.schedule');

            Route::post('assessments/shortlist/{shortlist}/schedule/template', [AssessmentController::class, 'scheduleWithTemplate'])
                ->where('shortlist', '[0-9a-f-]+')
                ->name('assessments.schedule.with-template');
        });

        // Talent acquisition endpoints
        Route::middleware('\\App\\Http\\Middleware\\ApiAuthMiddleware')->group(function () {
            Route::post('talent/screen', [TalentAcquisitionController::class, 'screen']);
            Route::post('talent/shortlist-top', [TalentAcquisitionController::class, 'shortlistTop']);
            Route::get('talent/screening/{jobId}', [TalentAcquisitionController::class, 'screeningStatus'])
                ->where('jobId', '[0-9a-f-]+');
        });

        // ATS module endpoints (authenticated)
        Route::middleware(['\\App\\Http\\Middleware\\ApiAuthMiddleware'])->prefix('ats')->group(function () {
            Route::post('job-posts', [ATSController::class, 'createJobPost'])->name('ats.job-posts.create');
            Route::get('job-posts/{id}', [ATSController::class, 'getJobPost'])->name('ats.job-posts.show');
            Route::get('job-posts/{id}/applications', [ATSController::class, 'listApplications'])->name('ats.job-posts.applications');

            Route::post('job-posts/{id}/screen/{applicationId}', [ATSController::class, 'screenApplication'])->name('ats.screen.application');
            Route::post('job-posts/{id}/screen-all', [ATSController::class, 'screenAllCandidates'])->name('ats.screen.all');

            Route::post('job-posts/{id}/shortlist', [ATSController::class, 'generateShortlist'])->name('ats.shortlist.generate');
            Route::get('shortlists/{id}', [ATSController::class, 'getShortlist'])->name('ats.shortlists.show');

            Route::post('job-posts/{id}/import/{source}', [ATSController::class, 'createFromCrawler'])->name('ats.crawler.import');
        });

        // HR department management endpoints
        Route::prefix('hr')->middleware(['\App\Http\Middleware\ApiAuthMiddleware'])->group(function () {
            Route::get('departments', [DepartmentController::class, 'index']);
            Route::post('departments', [DepartmentController::class, 'store']);
            Route::get('departments/{id}', [DepartmentController::class, 'show']);
            Route::put('departments/{id}', [DepartmentController::class, 'update']);
            Route::delete('departments/{id}', [DepartmentController::class, 'destroy']);
            Route::get('departments/{id}/employees', [DepartmentController::class, 'employees']);
            Route::get('stats', [App\Modules\HR\Http\Controllers\API\UserController::class, 'statsOverview']);

            // Candidate management endpoints (search, filter, view)
            Route::get('candidates-stats', [App\Modules\HR\Http\Controllers\API\CandidateController::class, 'stats']);
            Route::get('candidates/filters', [App\Modules\HR\Http\Controllers\API\CandidateController::class, 'filters']);
            Route::get('candidates/search', [App\Modules\HR\Http\Controllers\API\CandidateKanbanSearchController::class, 'search'])
                ->name('hr.candidates.search');
            Route::get('candidates', [App\Modules\HR\Http\Controllers\API\CandidateController::class, 'index']);
            Route::get('candidates/kanban', [App\Modules\HR\Http\Controllers\API\CandidateController::class, 'kanban'])->name('hr.candidates.kanban');
            Route::get('candidates/{id}', [App\Modules\HR\Http\Controllers\API\CandidateController::class, 'show']);
            Route::get('candidates/{id}/stage-history', [App\Modules\HR\Http\Controllers\API\CandidateController::class, 'stageHistory'])->name('hr.candidates.stage-history');
            Route::get('candidates/{id}/card', [App\Modules\HR\Http\Controllers\API\CandidateController::class, 'card'])->name('hr.candidates.card');
            Route::post('candidates/{id}/resume', [App\Modules\HR\Http\Controllers\API\CandidateController::class, 'resumeUpload'])->name('hr.candidates.resume');
            Route::get('candidates/{id}/resume-status', [App\Modules\HR\Http\Controllers\API\CandidateController::class, 'resumeStatus'])->name('hr.candidates.resume-status');
            Route::get('dashboard', [App\Modules\HR\Http\Controllers\API\CandidateController::class, 'dashboard'])->name('api.v1.hr.dashboard');

            // Interview scheduling + slots (task-wbs-028, task-wbs-029)
            Route::get('interviews', [App\Modules\HR\Http\Controllers\API\InterviewController::class, 'index']);
            Route::get('interviews/slots/{interviewerId}', [App\Modules\HR\Http\Controllers\API\InterviewController::class, 'slots'])->name('hr.interviews.slots');
            Route::post('interviews', [App\Modules\HR\Http\Controllers\API\InterviewController::class, 'store'])->name('hr.interviews.store');
            Route::get('interviews/{id}', [App\Modules\HR\Http\Controllers\API\InterviewController::class, 'show'])->name('hr.interviews.show');
            Route::put('interviews/{id}', [App\Modules\HR\Http\Controllers\API\InterviewController::class, 'update'])->name('hr.interviews.update');
            Route::delete('interviews/{id}', [App\Modules\HR\Http\Controllers\API\InterviewController::class, 'destroy'])->name('hr.interviews.destroy');
            Route::get('interviews/candidate/{candidateId}', [App\Modules\HR\Http\Controllers\API\InterviewController::class, 'forCandidate'])->name('hr.interviews.for-candidate');
            Route::get('interviews/{id}/ics', [App\Modules\HR\Http\Controllers\API\InterviewController::class, 'ics'])->name('hr.interviews.ics');
            Route::get('interviews/reminders/{offsetMinutes}', [App\Modules\HR\Http\Controllers\API\InterviewController::class, 'reminders'])->name('hr.interviews.reminders');

            // Job offer workflow (task-wbs-034)
            Route::get('job-offers', [App\Modules\HR\Http\Controllers\API\JobOfferController::class, 'index']);
            Route::post('job-offers', [App\Modules\HR\Http\Controllers\API\JobOfferController::class, 'store'])->name('hr.job-offers.store');
            Route::get('job-offers/{id}', [App\Modules\HR\Http\Controllers\API\JobOfferController::class, 'show'])->name('hr.job-offers.show');
            Route::put('job-offers/{id}', [App\Modules\HR\Http\Controllers\API\JobOfferController::class, 'update'])->name('hr.job-offers.update');
            Route::post('job-offers/{id}/accept', [App\Modules\HR\Http\Controllers\API\JobOfferController::class, 'accept'])->name('hr.job-offers.accept');
            Route::post('job-offers/{id}/reject', [App\Modules\HR\Http\Controllers\API\JobOfferController::class, 'reject'])->name('hr.job-offers.reject');
            Route::get('job-offers/candidate/{candidateId}', [App\Modules\HR\Http\Controllers\API\JobOfferController::class, 'forCandidate'])->name('hr.job-offers.for-candidate');

            // Interviewer evaluation form (task-wbs-033)
            Route::post('interviews/{interviewId}/evaluations', [App\Modules\HR\Http\Controllers\API\InterviewEvaluationController::class, 'store'])->name('hr.interviews.evaluations.store');
            Route::get('interviews/{interviewId}/evaluations', [App\Modules\HR\Http\Controllers\API\InterviewEvaluationController::class, 'show'])->name('hr.interviews.evaluations.show');
            Route::get('interviews/{interviewId}/evaluations/has-evaluated', [App\Modules\HR\Http\Controllers\API\InterviewEvaluationController::class, 'hasEvaluated'])->name('hr.interviews.evaluations.has-evaluated');
            // Per-job kanban: list jobs with candidate counts
            Route::get('jobs', [JobPostController::class, 'index'])->name('hr.jobs.index');

            // Form assignments (HR/Manager)
            Route::get('form-assignments', [FormAssignmentController::class, 'index']);
            Route::post('form-assignments', [FormAssignmentController::class, 'store']);
            Route::get('form-assignments/{id}', [FormAssignmentController::class, 'show']);
            Route::put('form-assignments/{id}', [FormAssignmentController::class, 'update']);
            Route::delete('form-assignments/{id}', [FormAssignmentController::class, 'destroy']);
            Route::post('form-assignments/{id}/assign', [FormAssignmentController::class, 'assign']);
            // SIMA-owned forms (checklist, structured) - legacy send endpoint
            Route::post('form-assignments/{id}/send', [FormAssignmentController::class, 'send']);
            // ProcessMaker-first: list available PM4 processes
            Route::get('processes', [FormAssignmentController::class, 'processes']);
            // ProcessMaker-first: start PM4 process and return web-entry link
            Route::post('processes/{processId}/start', [FormAssignmentController::class, 'start']);
            Route::get('form-assignments/{id}/submissions', [FormAssignmentController::class, 'submissions']);
            Route::get('form-assignments/{id}/stats', [FormAssignmentController::class, 'stats']);

            // Form submission reviews
            Route::get('form-submissions/pending-review', [FormSubmissionReviewController::class, 'pending']);
            Route::post('form-submissions/{id}/approve', [FormSubmissionReviewController::class, 'approve']);
            Route::post('form-submissions/{id}/reject', [FormSubmissionReviewController::class, 'reject']);
            Route::post('form-submissions/{id}/resync', [FormSubmissionReviewController::class, 'resync']);

            // Fargostar case management (ProcessMaker-backed)
            Route::get('fargostar/cases/{bucket}', [App\Modules\HR\Http\Controllers\API\FargostarCaseController::class, 'index'])
                ->name('hr.fargostar.cases.api');
            Route::post('fargostar/cases/{caseId}/complete', [App\Modules\HR\Http\Controllers\API\FargostarCaseController::class, 'complete'])
                ->name('hr.fargostar.cases.complete');

            // Personnel document management (Req2)
            Route::get('form-assignments/{assignmentId}/documents', [MyFormsController::class, 'documents']);
            Route::post('form-assignments/{assignmentId}/documents', [MyFormsController::class, 'uploadDocument']);
            Route::delete('form-assignments/{assignmentId}/documents/{documentId}', [MyFormsController::class, 'deleteDocument']);
        });

        // Audit log endpoints (authenticated; task-wbs-071: was public)
        Route::middleware(['\\App\\Http\\Middleware\\ApiAuthMiddleware'])->prefix('audit')->group(function () {
            Route::get('logs', [AuditController::class, 'index']);
            Route::get('stats', [AuditController::class, 'statistics']);
        });

        // Candidate search endpoints
        Route::middleware(['\\App\\Http\\Middleware\\ApiAuthMiddleware'])->prefix('search')->group(function () {
            Route::get('candidates', [SearchController::class, 'searchCandidates']);
            Route::get('autocomplete', [SearchController::class, 'autocomplete']);
            Route::get('facets', [SearchController::class, 'facets']);
            Route::get('popular', [SearchController::class, 'popular']);
            Route::get('dashboard-stats', [SearchController::class, 'dashboardStats']);
        });

        // Permission escalation endpoints
        Route::middleware(['\\App\\Http\\Middleware\\ApiAuthMiddleware'])->prefix('escalation')->group(function () {
            Route::post('grant', [EscalationController::class, 'grant']);
            Route::post('revoke', [EscalationController::class, 'revoke']);
        });

// Email Similarity Example endpoints (for testing)
    Route::middleware(['\\App\\Http\\Middleware\\ApiAuthMiddleware'])->prefix('example/email-similarity')->group(function () {
        Route::post('check', [EmailSimilarityExampleController::class, 'checkSimilarity']);
        Route::post('store', [EmailSimilarityExampleController::class, 'storeFingerprint']);
        Route::get('stats', [EmailSimilarityExampleController::class, 'getStats']);
        Route::delete('clear', [EmailSimilarityExampleController::class, 'clearFingerprints']);
    });

    // RBAC management endpoints (authenticated, role-gated)
        Route::middleware(['\\App\\Http\\Middleware\\ApiAuthMiddleware'])->prefix('rbac')->group(function () {
            Route::get('roles', [RoleController::class, 'index']);
            Route::post('roles', [RoleController::class, 'store']);
            Route::get('roles/{id}', [RoleController::class, 'show']);
            Route::put('roles/{id}', [RoleController::class, 'update']);
            Route::delete('roles/{id}', [RoleController::class, 'destroy']);
            Route::get('permissions', [PermissionController::class, 'index']);
            Route::post('permissions', [PermissionController::class, 'store']);
            Route::get('permissions/{id}', [PermissionController::class, 'show']);
            Route::put('permissions/{id}', [PermissionController::class, 'update']);
            Route::delete('permissions/{id}', [PermissionController::class, 'destroy']);
            Route::get('users', [UserController::class, 'index']);
            Route::get('users/{user}', [UserController::class, 'show']);
            Route::put('users/{user}', [UserController::class, 'update']);
            Route::delete('users/{user}', [UserController::class, 'destroy']);
            Route::get('users/{user}/audit-logs', [UserController::class, 'auditLogs']);
        });

        // Chat endpoints (ported from cchat.adlr.ir) — now require authentication
        // App/version info (public - no authentication required)
        Route::get('app/version', [\App\Http\Controllers\AppInfoController::class, 'version'])
            ->name('app.version');

        Route::middleware(['auth:sanctum'])->group(function () {
            // User profile
            Route::get('profile', [\App\Http\Controllers\ProfileController::class, 'show'])
                ->name('profile.show');
            Route::put('profile', [\App\Http\Controllers\ProfileController::class, 'update'])
                ->name('profile.update');

            // My forms (employee)
            Route::get('my-forms', [MyFormsController::class, 'index']);
            Route::get('my-forms/{assignmentId}', [MyFormsController::class, 'show']);
            Route::post('my-forms/{assignmentId}/draft', [MyFormsController::class, 'saveDraft']);
            Route::post('my-forms/{assignmentId}/submit', [MyFormsController::class, 'submit']);
            Route::post('my-forms/{assignmentId}/files', [MyFormsController::class, 'uploadFile']);
            Route::delete('my-forms/{assignmentId}/files/{fileId}', [MyFormsController::class, 'deleteFile']);

            // ProcessMaker-backed flows (PM4 request/task linkage + resolution)
            Route::post('my-forms/{assignmentId}/link-request', [MyFormsController::class, 'linkRequest']);
            Route::get('my-forms/{assignmentId}/task', [MyFormsController::class, 'task']);
            // 1st evaluation: plain OpenAI chat-completions payload
            Route::post('chat/completions', [ChatController::class, 'completions'])
                ->name('chat.completions')
                ->middleware(StreamGuardMiddleware::class);

            // Explicit data collection action; bypasses the LLM completion flow.
            Route::post('chat/collect', [ChatController::class, 'collectJobVisionData'])
                ->name('chat.collect');

            // Progress polling snapshot for an in-flight JobVision collection.
            // POST /api/v1/chat/collect starts a collection; this endpoint
            // returns {current, total, remaining} so the chat UI can display
            // live progress while the user waits for completion.
            Route::get('chat/collect/status', [ChatController::class, 'getCollectStatus'])
                ->name('chat.collect.status');

            // Deterministic (LLM-free) counts of the tables the assistant answers from.
            Route::get('chat/stats', [ChatController::class, 'stats'])
                ->name('chat.stats');
            Route::post('chat/jobvision/token', [ChatController::class, 'storeJobVisionToken'])
                ->name('chat.jobvision.token');

            // 2nd evaluation: legacy RAG payload with collection_id + top_k
            Route::post('chat/query', [ChatController::class, 'query'])
                ->name('chat.query');

            // Knowledge collections available for RAG-grounded queries
            Route::get('chat/collections', [ChatController::class, 'collections'])
                ->name('chat.collections');

            // Persist selected chat topic to session
            Route::post('chat/topic', [ChatController::class, 'setTopic'])
                ->name('chat.topic');
        });

        // Conversation creation is open to guests (no auth) so guest chat can
        // persist a conversation and be traced by guest_uuid. History reads
        // still require authentication for access control.
        Route::post('chat/conversations', [ChatController::class, 'createConversation'])
            ->middleware('throttle:chat_conversations')
            ->name('chat.conversations.create');

        Route::middleware(['auth:sanctum'])->group(function () {
            // Conversation history endpoints (require authenticated user for access control)
            Route::get('chat/conversations', [ChatController::class, 'conversations'])
                ->name('chat.conversations');
            Route::get('chat/conversations/{conversationId}', [ChatController::class, 'conversationMessages'])
                ->where('conversationId', '[0-9]+|[0-9a-fA-F-]{36}')
                ->name('chat.conversation.messages');
        });
    });

    // Talent acquisition endpoints (duplicate section removed)
    // HR department management endpoints (duplicate section removed)
    // Audit log endpoints (duplicate section removed)
    // Candidate search endpoints (duplicate section removed)
    // Permission escalation endpoints (duplicate section removed)
    // Mobile-only authentication endpoints (public, no auth middleware)
    Route::middleware(['api'])->group(function () {
        Route::post('mobile-auth/send-otp', [\App\Modules\MobileAuth\Controllers\MobileAuthController::class, 'sendOtp'])
            ->name('mobile-auth.send-otp');
        Route::post('mobile-auth/verify-otp', [\App\Modules\MobileAuth\Controllers\MobileAuthController::class, 'verifyOtp'])
            ->name('mobile-auth.verify-otp');
    });

    // Health check endpoint
    Route::get('health', [\App\Http\Controllers\AI\HealthController::class, 'check'])
        ->name('health')
        ->withoutMiddleware(['\\App\\Http\\Middleware\\ApiAuthMiddleware']);

    // RBAC management endpoints (authenticated, role-gated) (duplicate section removed)
});

/*
|--------------------------------------------------------------------------
| v2 API Routes
|--------------------------------------------------------------------------
|
| Versioned API endpoints v2. Uses the same controllers but with newer
| contracts. Version is resolved via ApiVersionMiddleware.
|
*/
Route::middleware(['api', 'apiVersion'])->prefix('v2')->group(function () {
    Route::get('health', [\App\Http\Controllers\AI\HealthController::class, 'index'])
        ->name('v2.health');

    Route::middleware(['auth:sanctum'])->group(function () {
        Route::post('chat/completions', [ChatController::class, 'completions'])
            ->name('v2.chat.completions')
            ->middleware(StreamGuardMiddleware::class)
            ->middleware('throttle:chat_completions');

        Route::post('chat/query', [ChatController::class, 'query'])
            ->name('v2.chat.query')
            ->middleware('throttle:chat_query');

        Route::get('chat/collections', [ChatController::class, 'collections'])
            ->name('v2.chat.collections')
            ->middleware('throttle:chat_query');
    });
});
