<?php

use App\Http\Controllers\AI\ChatController;
use App\Http\Controllers\AI\HealthController;

Route::prefix('api/ai')->group(function () {
    Route::get('/health', [HealthController::class, 'check']);
    Route::post('/chat', [ChatController::class, 'chat']);
    Route::post('/chat/stream', [ChatController::class, 'stream']);
    Route::get('/models', [HealthController::class, 'listModels']);
    Route::get('/key-usage', [HealthController::class, 'keyUsage']);
    Route::post('/key-rotation', [HealthController::class, 'rotateKeys']);
});