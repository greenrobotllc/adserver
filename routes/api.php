<?php

use App\Http\Controllers\Api\CustomAdRpmController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Custom ad RPM API (token authenticated, see Settings > API token)
|--------------------------------------------------------------------------
*/

Route::middleware(['throttle:api', 'api.token'])->group(function () {
    // Legacy form-encoded endpoint: POST /api  action=rpm|verify, addkey, value, token
    Route::post('/', [CustomAdRpmController::class, 'legacy'])->name('api.legacy');

    // POST /api/custom-ads/{slug}/rpm  {"rpm": 1.25}
    Route::post('custom-ads/{slug}/rpm', [CustomAdRpmController::class, 'update'])->name('api.custom-ads.rpm');
});
