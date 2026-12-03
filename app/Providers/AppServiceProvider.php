<?php

namespace App\Providers;

use App\Enums\ProviderType;
use App\Models\User;
use App\Services\Settings;
use App\Services\ZoneSelector;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Settings::class);
        $this->app->bind(ZoneSelector::class, fn () => new ZoneSelector);
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        Relation::enforceMorphMap([
            ...ProviderType::morphMap(),
            'user' => User::class,
        ]);

        // Never derive absolute URLs (embed codes, OAuth redirect URI) from
        // the Host header in production.
        if ($this->app->isProduction() && filled(config('app.url'))) {
            URL::forceRootUrl(config('app.url'));
            if (str_starts_with((string) config('app.url'), 'https://')) {
                URL::forceScheme('https');
            }
        }

        $proxies = config('adserver.trusted_proxies');
        if (filled($proxies)) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        // Rewarded ads: per device and per IP (a NAT can hide many players).
        RateLimiter::for('rewarded', fn (Request $request) => [
            Limit::perMinute(30)->by('rw-dev:'.$request->input('device_id').'|'.$request->route('zone')),
            Limit::perMinute(600)->by('rw-ip:'.$request->ip()),
        ]);
        RateLimiter::for('rewarded-track', fn (Request $request) => Limit::perMinute(120)->by('rw-t:'.$request->ip()));
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by($request->ip()),
        ]);
    }
}
