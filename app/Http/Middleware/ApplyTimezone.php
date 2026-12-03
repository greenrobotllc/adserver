<?php

namespace App\Http\Middleware;

use App\Services\Settings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Applies the admin-configured timezone (cached setting) so that "today"
 * means the same day for serving counters and reports. Never fails the
 * request: on any error the app default timezone is kept.
 */
class ApplyTimezone
{
    public function __construct(private Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $timezone = $this->settings->timezone();
            date_default_timezone_set($timezone);
            config(['app.timezone' => $timezone]);
        } catch (Throwable $e) {
            Log::warning('Unable to apply configured timezone', ['exception' => $e->getMessage()]);
        }

        return $next($request);
    }
}
