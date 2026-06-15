<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FeatureSettingsController;
use App\Http\Controllers\Api\FcmTokenController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\QuestActionController;
use App\Http\Controllers\Api\ReminderEventController;
use App\Http\Controllers\Api\ReminderSettingsController;
use App\Http\Controllers\Api\SyncController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth-register');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
    Route::post('/google/mobile', [AuthController::class, 'googleMobile'])->middleware('throttle:auth-google-mobile');
    Route::post('/apple', [AuthController::class, 'apple'])->middleware('throttle:auth-apple');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:auth-forgot-password');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:auth-reset-password');
    Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('throttle:auth-refresh');
});

Route::get('/feature-settings', [FeatureSettingsController::class, 'index'])->middleware('throttle:feature-settings');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::prefix('account')->group(function () {
        Route::get('/providers', [AccountController::class, 'providers']);
        Route::post('/providers/google/link', [AccountController::class, 'linkGoogle']);
        Route::post('/providers/apple/link', [AccountController::class, 'linkApple']);
        Route::post('/providers/merge', [AccountController::class, 'merge']);
        Route::delete('/providers/{provider}', [AccountController::class, 'unlinkProvider']);
        Route::post('/password/set', [AccountController::class, 'setPassword']);
        Route::delete('/password', [AccountController::class, 'removePassword']);
        Route::post('/password/change', [AccountController::class, 'changePassword']);
        Route::delete('/', [AccountController::class, 'destroy']);
    });

    Route::get('/profile', [ProfileController::class, 'show']);
    Route::match(['put', 'post'], '/profile', [ProfileController::class, 'update']);
    Route::get('/profile/check-username', [ProfileController::class, 'checkUsername']);

    Route::middleware('requires.username')->group(function () {
        Route::post('/fcm-token', [FcmTokenController::class, 'store']);
        Route::get('/reminder-settings', [ReminderSettingsController::class, 'show']);
        Route::put('/reminder-settings', [ReminderSettingsController::class, 'update']);
        Route::post('/reminders/{event}/snooze', [ReminderEventController::class, 'snooze']);
        Route::post('/reminders/{event}/interaction', [ReminderEventController::class, 'logInteraction']);
        Route::post('/quests/{questUuid}/complete', [QuestActionController::class, 'complete']);
        Route::post('/sync', [SyncController::class, 'sync']);
    });
});
