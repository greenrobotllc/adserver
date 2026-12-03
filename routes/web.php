<?php

use App\Http\Controllers\Ads\AdsenseAdController;
use App\Http\Controllers\Ads\CustomAdController;
use App\Http\Controllers\Ads\LibertyAdController;
use App\Http\Controllers\Ads\LsmAdController;
use App\Http\Controllers\AdZoneController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GoogleApiConsoleController;
use App\Http\Controllers\GoogleOAuthController;
use App\Http\Controllers\ProviderAccountController;
use App\Http\Controllers\RefreshController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\Rewarded\AdmobController;
use App\Http\Controllers\Rewarded\GameSetupController;
use App\Http\Controllers\Rewarded\LibertyConnectionController;
use App\Http\Controllers\Rewarded\RewardedSourceController;
use App\Http\Controllers\Rewarded\RewardedZoneController;
use App\Http\Controllers\TimezoneController;
use App\Http\Controllers\WeightController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin UI. Everything except login requires authentication.
| Public ad serving lives in routes/serve.php.
|--------------------------------------------------------------------------
*/

Route::redirect('/', '/admin');

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::middleware(['auth', 'timezone'])->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('admin', DashboardController::class)->name('dashboard');
    Route::put('accounts/{provider}', [ProviderAccountController::class, 'update'])
        ->whereIn('provider', ProviderAccountController::PROVIDERS)
        ->name('accounts.update');

    // Ad zones
    Route::resource('adzone', AdZoneController::class)
        ->names('zones')
        ->parameters(['adzone' => 'zone']);

    // Provider ads (one resource per ProviderType)
    $providers = [
        'adsense' => AdsenseAdController::class,
        'lsm' => LsmAdController::class,
        'liberty' => LibertyAdController::class,
        'otherads' => CustomAdController::class,
    ];
    $names = ['adsense' => 'ads.adsense', 'lsm' => 'ads.lsm', 'liberty' => 'ads.liberty', 'otherads' => 'ads.custom'];

    foreach ($providers as $uri => $controller) {
        Route::resource($uri, $controller)
            ->names($names[$uri])
            ->parameters([$uri => 'ad'])
            ->except('create');
        Route::get("{$uri}/{ad}/frame", [$controller, 'frame'])->whereNumber('ad')->name($names[$uri].'.frame');
    }

    // Rewarded zones (waterfall of Liberty network, house ads, client SDK networks)
    Route::resource('rewarded-zones', RewardedZoneController::class)->except(['create', 'show']);
    Route::post('rewarded-zones/{rewarded_zone}/test', [RewardedZoneController::class, 'testFill'])->name('rewarded-zones.test');
    Route::post('rewarded-zones/{rewarded_zone}/secret', [RewardedZoneController::class, 'rotateSecret'])->name('rewarded-zones.secret');
    Route::post('rewarded-zones/{rewarded_zone}/sources', [RewardedSourceController::class, 'store'])->name('rewarded-sources.store');
    Route::put('rewarded-zones/{rewarded_zone}/sources/{source}', [RewardedSourceController::class, 'update'])->name('rewarded-sources.update');
    Route::delete('rewarded-zones/{rewarded_zone}/sources/{source}', [RewardedSourceController::class, 'destroy'])->name('rewarded-sources.destroy');

    Route::get('liberty-network', [LibertyConnectionController::class, 'edit'])->name('liberty-network.edit');
    Route::put('liberty-network', [LibertyConnectionController::class, 'update'])->name('liberty-network.update');
    Route::post('liberty-network/test', [LibertyConnectionController::class, 'test'])->name('liberty-network.test');
    Route::post('liberty-network/connect', [LibertyConnectionController::class, 'connect'])->name('liberty-network.connect');
    Route::get('liberty-network/callback', [LibertyConnectionController::class, 'callback'])->name('liberty-network.callback');
    Route::delete('liberty-network', [LibertyConnectionController::class, 'disconnect'])->name('liberty-network.disconnect');
    Route::get('admob', [AdmobController::class, 'edit'])->name('admob.edit');
    Route::post('admob/sources', [AdmobController::class, 'add'])->name('admob.add');
    Route::get('rewarded-zones/setup', [GameSetupController::class, 'create'])->name('games.create');
    Route::post('rewarded-zones/setup', [GameSetupController::class, 'store'])->name('games.store');

    // Weights / provider reports
    Route::post('weights/recalculate', [WeightController::class, 'store'])->name('weights.recalculate');
    Route::get('refresh', [RefreshController::class, 'show'])->name('refresh.show'); // also the Google OAuth redirect URI
    Route::post('refresh', [RefreshController::class, 'store'])->name('refresh.run');
    Route::post('google/connect', [GoogleOAuthController::class, 'connect'])->name('google.connect');
    Route::post('google/disconnect', [GoogleOAuthController::class, 'disconnect'])->name('google.disconnect');

    Route::get('report', ReportController::class)->name('reports.index');

    // Settings
    Route::get('googleapiconsole', [GoogleApiConsoleController::class, 'edit'])->name('google.console.edit');
    Route::put('googleapiconsole', [GoogleApiConsoleController::class, 'update'])->name('google.console.update');
    Route::delete('googleapiconsole', [GoogleApiConsoleController::class, 'destroy'])->name('google.console.destroy');

    Route::get('timezone', [TimezoneController::class, 'edit'])->name('timezone.edit');
    Route::put('timezone', [TimezoneController::class, 'update'])->name('timezone.update');

    Route::get('api-keys', [ApiTokenController::class, 'show'])->name('api-token.show');
    Route::post('api-keys', [ApiTokenController::class, 'store'])->name('api-token.store');
    Route::delete('api-keys', [ApiTokenController::class, 'destroy'])->name('api-token.destroy');

    Route::view('help', 'help')->name('help');
});
