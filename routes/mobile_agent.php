<?php

declare(strict_types=1);

use App\Http\Controllers\Api\MobileAgent\V1\MobileDeviceController;
use App\Http\Controllers\Api\MobileAgent\V1\MobileDiagnosticsController;
use App\Http\Controllers\Api\MobileAgent\V1\MobileEvidenceController;
use App\Http\Controllers\Api\MobileAgent\V1\MobileMediaController;
use App\Http\Controllers\Api\MobileAgent\V1\MobileSyncController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/mobile-agent/v1')->name('mobile.v1.')->group(function (): void {
    // Public compatibility & collector schema discovery
    Route::middleware(['throttle:60,1'])->group(function (): void {
        Route::get('meta', [MobileDeviceController::class, 'meta'])->name('meta');
        Route::get('collectors', [MobileDeviceController::class, 'collectors'])->name('collectors');
        Route::post('devices/register', [MobileDeviceController::class, 'register'])->name('devices.register');
    });

    // User-authenticated device fleet management (Sanctum user token)
    Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function (): void {
        Route::get('devices', [MobileDeviceController::class, 'index'])->name('devices.index');
        Route::delete('devices/{device}', [MobileDeviceController::class, 'revokeById'])
            ->whereNumber('device')
            ->name('devices.revoke');
    });

    // Device-scoped mobile agent operations (requires non-revoked mobile-agent Sanctum token)
    Route::middleware(['auth:sanctum', 'mobile.device', 'throttle:300,1'])->group(function (): void {
        // Current device management & token lifecycle
        Route::get('device', [MobileDeviceController::class, 'showCurrent'])->name('device.show');
        Route::put('device', [MobileDeviceController::class, 'updateCurrent'])->name('device.update');
        Route::post('device/rotate-token', [MobileDeviceController::class, 'rotateToken'])->name('device.rotate-token');
        Route::post('device/revoke', [MobileDeviceController::class, 'revokeCurrent'])->name('device.revoke');
        Route::post('auth/web-session', [MobileDeviceController::class, 'createWebSession'])->name('auth.web-session');
        Route::delete('device/evidence', [MobileDeviceController::class, 'purgeEvidence'])->name('device.evidence.purge');

        // Universal mobile-evidence-v1 ingestion & batch sync
        Route::post('evidence', [MobileEvidenceController::class, 'store'])->name('evidence.store');
        Route::get('evidence', [MobileEvidenceController::class, 'index'])->name('evidence.index');
        Route::post('sync/batches', [MobileEvidenceController::class, 'storeBatch'])->name('sync.batches.store');
        Route::get('sync/batches/{batchUid}', [MobileEvidenceController::class, 'showBatch'])->name('sync.batches.show');

        // Synchronization configuration & checkpoints
        Route::get('sync/config', [MobileSyncController::class, 'config'])->name('sync.config');
        Route::get('sync/checkpoints', [MobileSyncController::class, 'checkpoints'])->name('sync.checkpoints.index');
        Route::put('sync/checkpoints/{collectorId}', [MobileSyncController::class, 'upsertCheckpoint'])->name('sync.checkpoints.upsert');

        // Direct & resumable chunked media ingestion
        Route::post('media/upload', [MobileMediaController::class, 'uploadDirect'])->name('media.upload');
        Route::post('media/initiate', [MobileMediaController::class, 'initiateChunked'])->name('media.initiate');
        Route::post('media/{uploadUid}/chunk', [MobileMediaController::class, 'uploadChunk'])->name('media.chunk');
        Route::get('media/{uploadUid}', [MobileMediaController::class, 'showStatus'])->name('media.status');
        Route::post('media/{uploadUid}/complete', [MobileMediaController::class, 'completeChunked'])->name('media.complete');

        // Device diagnostics & health reporting
        Route::post('diagnostics', [MobileDiagnosticsController::class, 'store'])->name('diagnostics.store');
        Route::get('diagnostics', [MobileDiagnosticsController::class, 'index'])->name('diagnostics.index');
    });
});
