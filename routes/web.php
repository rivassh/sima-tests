<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\AdminLoginController;
use App\Http\Controllers\Admin\GuardrailSettingsController;
use App\Modules\HR\Http\Controllers\CandidateProfileController;

if (config('auth.admin_login.enabled')) {
    Route::get('/admin/login', [AdminLoginController::class, 'show'])->name('admin.login');
    Route::post('/admin/login', [AdminLoginController::class, 'login'])->name('admin.login.submit');
}

Route::middleware('ensureOtp')->group(function () {
    Route::get('/', function () {
        return view('dashboard');
    });

    Route::get('/chat/history', function () {
        return view('chat-history');
    })->name('chat.history');

    Route::get('/chat/{chat?}', function ($chat = null) {
        return view('chat', ['chatId' => $chat]);
    })->name('chat.show');

    Route::get('/profile', function () {
        return view('profile');
    })->name('profile');

    /*
     |--------------------------------------------------------------------------
     | HR Dashboard Routes
     |--------------------------------------------------------------------------
     */

    Route::prefix('hr')->group(function () {
        Route::get('dashboard', function () {
            return view('dashboard');
        })->name('hr.dashboard');

        Route::get('departments', function () {
            return view('dashboard');
        })->name('hr.departments');

        Route::get('users', function () {
            return view('hr.users');
        })->name('hr.users');

        Route::get('users/{user}/edit', function ($user) {
            $u = \App\Modules\HR\Models\User::findOrFail($user);
            return view('hr.user-edit', ['user' => $u]);
        })->name('hr.users.edit');

        Route::get('personnel-file/{userId}', function (string $userId) {
            return view('hr.personnel-file', ['userId' => (int) $userId]);
        })->whereNumber('userId')->name('hr.personnel-file');

        Route::get('my-requests', function () {
            return view('hr.my-requests');
        })->name('hr.my-requests');

        Route::get('inbox', function () {
            return view('hr.inbox');
        })->name('hr.inbox');

        Route::get('process-list', function () {
            return view('hr.process-list');
        })->name('hr.process-list');

        Route::get('candidates', function () {
            return view('hr.candidates');
        })->name('hr.candidates');

        Route::get('candidates/{id}', function (\Illuminate\Http\Request $request, string $id) {
            if (! config('hr.kanban_auth_bypass', false)) {
                $user = $request->user();
                if (! $user || ! (method_exists($user, 'hasRole') && $user->hasRole('admin'))) {
                    return redirect('/chat');
                }
            }

            return app(\App\Modules\HR\Http\Controllers\CandidateProfileController::class)->show($id);
        })->name('hr.candidates.show');

        Route::get('kanban', [\App\Modules\HR\Http\Controllers\HRKanbanViewController::class, 'show'])->name('hr.kanban');
        Route::get('kanban/job/{jobPost}', [\App\Modules\HR\Http\Controllers\HRKanbanViewController::class, 'show'])->name('hr.kanban.job');
    });

    /*
     |--------------------------------------------------------------------------
     | Admin Guardrails Routes
     |--------------------------------------------------------------------------
     */

    Route::prefix('admin')->middleware('role:admin')->group(function () {
        Route::get('guardrails', [GuardrailSettingsController::class, 'index'])->name('admin.guardrails.index');
        Route::post('guardrails/{key}', [GuardrailSettingsController::class, 'update'])->name('admin.guardrails.update');
    });
});

Route::get('hr/my-forms/{assignmentId}', function (string $assignmentId) {
    return view('hr.my-form', ['assignmentId' => $assignmentId]);
})->name('hr.my-forms');
