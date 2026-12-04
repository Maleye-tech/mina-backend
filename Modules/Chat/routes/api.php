<?php

use Illuminate\Support\Facades\Route;
use Modules\Chat\Http\Controllers\AmbassadorController;
use Modules\Chat\Http\Controllers\ConversationController;
use Modules\Chat\Http\Controllers\EscalationController;
use Modules\Chat\Http\Controllers\MessageController;

/*
 * API Conversations (module Chat).
 *
 * Toutes les routes exigent un utilisateur authentifié, le jeton
 * « full-access » et un rôle Care (étudiant ou professionnel de santé
 * mentale). Chaque utilisateur n'accède qu'à ses propres conversations.
 */
Route::middleware([
    'auth:sanctum',
    'abilities:full-access',
])->prefix('v1')->name('chat.')->group(function (): void {
    // Orientation ambassadeur accessible aux étudiants
    Route::post('chat/request-ambassador', [ConversationController::class, 'requestAmbassador'])
        ->middleware('role:student')
        ->name('conversations.request-ambassador');

    // Alias cible de l'espace Care : liste et orientation vers un ambassadeur.
    Route::prefix('care/ambassadors')->name('ambassadors.')->middleware('role:student')->group(function (): void {
        Route::get('/', [AmbassadorController::class, 'index'])->name('index');
        Route::post('request', [ConversationController::class, 'requestAmbassador'])->name('request');
    });

    Route::middleware('role:student,ambassador,professional')->prefix('conversations')->name('conversations.')->group(function (): void {
        /*
         * Liste et ouverture des conversations de l'utilisateur.
         */
        Route::get('/', [ConversationController::class, 'index'])->name('index');
        Route::post('/', [ConversationController::class, 'store'])->name('store');
        Route::get('/{conversation}', [ConversationController::class, 'show'])->name('show');

        /*
         * Escalade ambassadeur → professionnel : l'ambassadeur propose, l'étudiant accepte.
         * Aucun accès professionnel n'est ouvert avant le consentement de l'étudiant.
         */
        Route::post('/{conversation}/escalation', [EscalationController::class, 'propose'])
            ->middleware('role:ambassador')
            ->name('escalation.propose');
        Route::post('/{conversation}/escalation/accept', [EscalationController::class, 'accept'])
            ->middleware('role:student')
            ->name('escalation.accept');

        /*
         * Messages d'une conversation : consultation, envoi, suppression, signalement.
         */
        Route::prefix('{conversation}/messages')->name('messages.')->group(function (): void {
            Route::get('/', [MessageController::class, 'index'])->name('index');
            Route::post('/', [MessageController::class, 'store'])
                ->middleware('throttle:chat-messages')
                ->name('store');
            Route::delete('/{message}', [MessageController::class, 'destroy'])->name('destroy');
            Route::post('/{message}/report', [MessageController::class, 'report'])->name('report');
        });
    });
});
