<?php

use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Controllers\Api\TelemetryIngestController;
use App\Http\Controllers\IoT\IotMonitoringController;
use Illuminate\Support\Facades\Route;

// Endpoint IoT Edge yang diproteksi X-Device-Key (failure-only auth throttle dikelola di AuthenticateDeviceApiKey)
Route::middleware(['device.key', 'throttle:device-ingest'])->group(function () {
    Route::post('/v1/telemetry/ingest', [TelemetryIngestController::class, 'store']);
    // Legacy route compatibility for existing firmware
    Route::post('/rsc-data', [TelemetryIngestController::class, 'store']);
});

// Endpoint Kontrol Relai Aktuator: requires a logged-in guru/admin/superuser, and remains simulation-only
// until an ESP32 downlink and positive hardware ACK are verified.
Route::middleware(['web', 'auth', 'role:guru,admin,admin_sekolah,super_admin_sekolah,superuser'])->post('/v1/devices/relay/toggle', [IotMonitoringController::class, 'toggleRelay']);

// AI Gemini recommendation routes decommissioned (unused feature removed pre-deploy).

// Endpoint Midtrans Snap Webhook & Callback
Route::middleware('throttle:webhook')->group(function () {
    Route::post('/v1/payments/webhook', [PaymentWebhookController::class, 'handle']);
    Route::post('/payment/callback', [PaymentWebhookController::class, 'handle']);
});
