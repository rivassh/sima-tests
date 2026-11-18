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
            return view('dashboard');
        })->name('hr.users');

        Route::get('candidates', function () {
            return view('hr.candidates');
        })->name('hr.candidates');

        Route::get('candidates/{id}', function (\Illuminate\Http\Request $request, string $id) {
            $user = $request->user();
            if (! $user || ! (method_exists($user, 'hasRole') && $user->hasRole('admin'))) {
                return redirect('/chat');
            }

            return app(\App\Modules\HR\Http\Controllers\CandidateProfileController::class)->show($id);
        })->name('hr.candidates.show');

        Route::get('kanban', function (\Illuminate\Http\Request $request) {
            $user = $request->user();
            if (! $user || ! (method_exists($user, 'hasRole') && $user->hasRole('admin'))) {
                return redirect('/chat');
            }

            return view('hr.kanban');
        })->name('hr.kanban');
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
