<?php

use App\Http\Controllers\AlertController;
use App\Http\Controllers\AlertRuleController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\ReadingController;
use App\Http\Controllers\ReadingIngestController;
use App\Http\Controllers\SensorController;
use App\Http\Controllers\SensorKeyController;
use App\Http\Controllers\SensorStatusController;
use App\Http\Controllers\WebhookDeliveryController;
use App\Http\Controllers\WebhookEndpointController;
use Illuminate\Support\Facades\Route;

// --- Sensors (machine auth: tenant API key) ---------------------------------
Route::post('readings', [ReadingIngestController::class, 'store'])
    ->middleware(['throttle:readings', 'sensor.key']);

// --- Dashboard (user auth + X-Tenant-ID) ------------------------------------
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('me', [AuthController::class, 'me']);

    Route::middleware('tenant')->group(function () {
        Route::apiResource('sensors', SensorController::class);
        Route::get('sensors/{sensor}/readings', [ReadingController::class, 'index']);
        Route::get('sensor-status', [SensorStatusController::class, 'index']);

        Route::apiResource('alert-rules', AlertRuleController::class);
        Route::get('alerts', [AlertController::class, 'index']);

        Route::apiResource('webhook-endpoints', WebhookEndpointController::class);
        Route::get('webhook-deliveries', [WebhookDeliveryController::class, 'index']);
        Route::get('webhook-deliveries/{webhook_delivery}', [WebhookDeliveryController::class, 'show']);
        Route::post('webhook-deliveries/{webhook_delivery}/resend', [WebhookDeliveryController::class, 'resend']);

        Route::get('members', [MemberController::class, 'index']);
        Route::post('members', [MemberController::class, 'store']);
        Route::put('members/{userId}', [MemberController::class, 'update'])->whereNumber('userId');
        Route::delete('members/{userId}', [MemberController::class, 'destroy'])->whereNumber('userId');

        Route::post('sensor-key/rotate', [SensorKeyController::class, 'rotate']);
    });
});
