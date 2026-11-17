<?php

use Illuminate\Support\Facades\Route;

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

        Route::get('kanban', function () {
            return view('hr.kanban');
        })->name('hr.kanban');
    });
});
