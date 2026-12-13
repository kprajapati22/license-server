<?php

use App\Http\Controllers\Api\LicenseController;
use App\Http\Controllers\Api\ReleaseUploadController;
use App\Http\Controllers\Api\UpdateController;
use Illuminate\Support\Facades\Route;

/*
| Called by installs of the author's products (RankPilot AI:
| App\Services\License\LicenseClient). Each request names its product.
| Throttled per IP so purchase codes cannot be guessed.
*/
Route::prefix('v1')->middleware('throttle:30,1')->group(function () {
    Route::post('/licenses/activate', [LicenseController::class, 'activate'])->middleware('throttle:10,1');
    Route::post('/licenses/check', [LicenseController::class, 'check']);
    Route::post('/licenses/deactivate', [LicenseController::class, 'deactivate']);
    Route::post('/updates/latest', [UpdateController::class, 'latest']);
});

Route::get('/v1/updates/download/{release}/{activation}', [UpdateController::class, 'download'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('updates.download');

// Signed packages from the GitHub release workflow; stored as drafts.
Route::post('/v1/releases', ReleaseUploadController::class)->middleware('throttle:10,1');
