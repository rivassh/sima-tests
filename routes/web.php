<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\AdminLoginController;
use App\Http\Controllers\Admin\GuardrailSettingsController;
use App\Modules\Chat\Http\Controllers\Admin\TopicAdminController;
use App\Modules\HR\Http\Controllers\CandidateProfileController;
use App\Modules\Chat\Services\TopicRegistry;

if (config('auth.admin_login.enabled')) {
    Route::redirect('/login', '/admin/login')->name('login');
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
        $topics = app(TopicRegistry::class)->all();
        return view('chat', ['chatId' => $chat, 'topics' => $topics]);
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
            return view('dashboard');
        })->name('hr.users');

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
        Route::get('chat/topics', [TopicAdminController::class, 'index'])->name('admin.chat.topics.index');
        Route::post('chat/topics', [TopicAdminController::class, 'store'])->name('admin.chat.topics.store');
        Route::put('chat/topics/{topic}', [TopicAdminController::class, 'update'])->name('admin.chat.topics.update');
        Route::delete('chat/topics/{topic}', [TopicAdminController::class, 'destroy'])->name('admin.chat.topics.destroy');
        Route::post('chat/topics/sync', [TopicAdminController::class, 'sync'])->name('admin.chat.topics.sync');
    });
});
