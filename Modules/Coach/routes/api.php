<?php

use Illuminate\Support\Facades\Route;
use Modules\Coach\Http\Controllers\CoachController;

Route::middleware(['auth:sanctum', 'abilities:full-access'])->prefix('v1')->group(function () {
    Route::apiResource('coaches', CoachController::class)
        ->only(['index', 'show'])
        ->names('coach');

    Route::get('coach/status', [CoachController::class, 'status'])->name('coach.status');
    Route::post('coach/chat', [CoachController::class, 'chat'])
        ->middleware('throttle:30,1')
        ->name('coach.chat');

    Route::get('coach/sessions', [CoachController::class, 'listSessions'])->name('coach.sessions.index');
    Route::post('coach/sessions', [CoachController::class, 'storeSession'])->name('coach.sessions.store');
    Route::get('coach/sessions/{session}/messages', [CoachController::class, 'listMessages'])->name('coach.sessions.messages.index');
    Route::post('coach/sessions/{session}/messages', [CoachController::class, 'storeMessage'])
        ->middleware('throttle:30,1')
        ->name('coach.sessions.messages.store');
});
