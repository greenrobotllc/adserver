<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Calls a game backend's reward callback (PROTOCOL.md §7), retrying with
 * backoff for up to a day.
 */
class SendRewardCallback implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 10;

    public function __construct(public int $zoneId, public string $url) {}

    /** @return list<int> seconds: 10 s … ~12 h */
    public function backoff(): array
    {
        return [10, 60, 300, 900, 1800, 3600, 7200, 14400, 28800, 43200];
    }

    public function handle(): void
    {
        $response = Http::timeout(10)->connectTimeout(5)
            ->withUserAgent('GreenRobot-Adserver-SSV/1')
            ->withOptions(['allow_redirects' => false])
            ->get($this->url);

        if (! $response->successful()) {
            throw new RuntimeException("Reward callback for zone {$this->zoneId} answered HTTP {$response->status()}");
        }
    }
}
