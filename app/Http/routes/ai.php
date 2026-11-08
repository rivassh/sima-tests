<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AI\HealthController;
use App\Http\Controllers\AI\ChatController;

/**
 * AI Service Routes
 * Endpoints for AI-powered features in the ســـیــمـا platform.
 */

Route::middleware(['api'])->prefix('ai')->group(function () {
    // Health check endpoint
    Route::get('/health', [HealthController::class, 'check'])
        ->name('ai.health');

    // Chat endpoint for AI interactions
    Route::post('/chat', [ChatController::class, 'chat'])
        ->name('ai.chat');

    // Streaming chat endpoint
    Route::post('/chat/stream', [ChatController::class, 'stream'])
        ->name('ai.chat.stream');
});