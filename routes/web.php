<?php

use App\Http\Controllers\BmsController;
use Illuminate\Support\Facades\Route;

Route::get('/', [BmsController::class, 'dashboard']);

Route::prefix('api')->group(function () {
    Route::get('/me', [BmsController::class, 'me']);
    Route::post('/switch-role', [BmsController::class, 'switchRole']);
    Route::post('/login', [BmsController::class, 'login']);
    Route::post('/logout', [BmsController::class, 'logout']);

    Route::get('/overview', [BmsController::class, 'overview']);
    Route::get('/rooms', [BmsController::class, 'rooms']);
    Route::put('/rooms/{id}', [BmsController::class, 'updateRoom']);
    Route::get('/readings', [BmsController::class, 'readings']);

    Route::get('/alarms', [BmsController::class, 'alarms']);
    Route::post('/alarms/{id}/ack', [BmsController::class, 'ackAlarm']);
    Route::post('/alarms/{id}/clear', [BmsController::class, 'clearAlarm']);

    Route::get('/settings', [BmsController::class, 'getSettings']);
    Route::put('/settings', [BmsController::class, 'saveSettings']);
    Route::post('/settings/test', [BmsController::class, 'testNotification']);

    Route::get('/users', [BmsController::class, 'users']);
    Route::post('/users', [BmsController::class, 'saveUser']);

    Route::get('/report', [BmsController::class, 'report']);
    Route::post('/sim', [BmsController::class, 'simulate']);
});
