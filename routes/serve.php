<?php

use App\Http\Controllers\Rewarded\RewardedApiController;
use App\Http\Controllers\ServeAdController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public ad serving
|--------------------------------------------------------------------------
|
| The only unauthenticated application endpoints. Registered outside the
| "web" group (see bootstrap/app.php): no session cookie, no CSRF, CORS
| open to any origin.
|
*/

Route::get('getad/{zone}', [ServeAdController::class, 'script'])
    ->whereNumber('zone')
    ->name('serve.script');

Route::get('getadmobile/{zone}', [ServeAdController::class, 'mobile'])
    ->whereNumber('zone')
    ->name('serve.mobile');

Route::options('getad/{zone}', fn () => response('', 204))->whereNumber('zone')->name('serve.script.options');
Route::options('getadmobile/{zone}', fn () => response('', 204))->whereNumber('zone')->name('serve.mobile.options');

/*
| Rewarded ads (liberty-ads-sdk/docs/PROTOCOL.md). Same paths as the Liberty
| network, so the SDKs can point at either server.
*/
Route::prefix('api/v1/rewarded')->name('rewarded.')->group(function () {
    Route::get('{zone}/ad', [RewardedApiController::class, 'ad'])
        ->where('zone', 'rz_[a-z0-9]{8,40}')->middleware('throttle:rewarded')->name('ad');
    Route::middleware('throttle:rewarded-track')->group(function () {
        Route::post('i/{token}/start', [RewardedApiController::class, 'start'])->name('start');
        Route::post('i/{token}/complete', [RewardedApiController::class, 'complete'])->name('complete');
        Route::get('i/{token}/click', [RewardedApiController::class, 'click'])->name('click');
    });
    Route::options('{any}', fn () => response('', 204))->where('any', '.*');
});
