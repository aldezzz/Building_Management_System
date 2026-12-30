<?php

use App\Http\Controllers\BmsController;
use App\Http\Controllers\EnergyController;
use App\Http\Controllers\WaterUsageController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [BmsController::class, 'loginPage'])->name('login');
Route::get('/logout', [BmsController::class, 'logoutRedirect'])->name('logout');
Route::get('/tv', [BmsController::class, 'tvMode'])->name('tv');
Route::get('/', [BmsController::class, 'dashboard']);

Route::prefix('api')->group(function () {
    Route::get('/version', [BmsController::class, 'version']);
    Route::get('/me', [BmsController::class, 'me']);
    Route::post('/switch-role', [BmsController::class, 'switchRole']);
    Route::post('/login', [BmsController::class, 'login']);
    Route::post('/logout', [BmsController::class, 'logout']);

    Route::get('/overview', [BmsController::class, 'overview']);
    Route::get('/rooms', [BmsController::class, 'rooms']);
    Route::put('/rooms/{id}', [BmsController::class, 'updateRoom']);
    Route::get('/readings', [BmsController::class, 'readings']);
    Route::get('/trend', [BmsController::class, 'readings']);

    Route::get('/alarms', [BmsController::class, 'alarms']);
    Route::post('/alarms/{id}/ack', [BmsController::class, 'ackAlarm']);
    Route::post('/alarms/{id}/clear', [BmsController::class, 'clearAlarm']);

    Route::get('/settings', [BmsController::class, 'getSettings']);
    Route::put('/settings', [BmsController::class, 'saveSettings']);
    Route::post('/settings/test', [BmsController::class, 'testNotification']);
    Route::get('/notifications', [BmsController::class, 'notifications']);
    Route::get('/audit', [BmsController::class, 'auditLogs']);

    Route::get('/users', [BmsController::class, 'users']);
    Route::post('/users', [BmsController::class, 'saveUser']);
    Route::delete('/users/{username}', [BmsController::class, 'deleteUser']);

    Route::post('/ai/summary', [BmsController::class, 'aiSummary']);

    Route::get('/water-usage/dashboard', [WaterUsageController::class, 'dashboard']);
    Route::post('/water-usage/logs', [WaterUsageController::class, 'store']);
    Route::post('/water-usage/sync-sheets', [WaterUsageController::class, 'syncSheets']);
    Route::post('/water-usage/sheets-webhook', [WaterUsageController::class, 'sheetsWebhook']);
    Route::put('/water-usage/logs/{id}', [WaterUsageController::class, 'update'])->whereNumber('id');
    Route::delete('/water-usage/logs/{id}', [WaterUsageController::class, 'destroy'])->whereNumber('id');
    Route::get('/water-usage/export', [WaterUsageController::class, 'export']);

    Route::get('/energy/overview', [EnergyController::class, 'overview']);
    Route::get('/energy/dashboard', [EnergyController::class, 'dashboard']);
    Route::get('/energy/cubical', [EnergyController::class, 'cubical']);
    Route::get('/energy/export', [EnergyController::class, 'export']);

    Route::get('/report', [BmsController::class, 'report']);
    Route::post('/sim', [BmsController::class, 'simulate']);
});

Route::get('/api/model/{name}', function (string $name) {
    $safe = basename($name);
    if (!preg_match('/^[a-zA-Z0-9._-]+\.(glb|gltf)$/', $safe)) {
        abort(404);
    }
    $path = public_path('models/' . $safe);
    $gzPath = $path . '.gz';
    $acceptsGzip = str_contains((string) request()->header('Accept-Encoding', ''), 'gzip');
    if ($acceptsGzip && is_file($gzPath)) {
        return response()->file($gzPath, [
            'Content-Type' => 'model/gltf-binary',
            'Content-Encoding' => 'gzip',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }
    if (!is_file($path)) {
        abort(404);
    }
    return response()->file($path, [
        'Content-Type' => 'model/gltf-binary',
        'Cache-Control' => 'public, max-age=31536000, immutable',
        'Access-Control-Allow-Origin' => '*',
    ]);
});
