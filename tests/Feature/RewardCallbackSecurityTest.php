<?php

namespace Tests\Feature;

use App\Jobs\SendRewardCallback;
use App\Support\PublicUrl;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RewardCallbackSecurityTest extends TestCase
{
    public function test_callbacks_to_internal_addresses_are_never_requested_or_retried(): void
    {
        Http::fake();

        foreach (['https://10.0.0.1/cb', 'https://169.254.169.254/latest/meta-data/', 'https://db.internal/cb', 'http://game.example.com/cb'] as $url) {
            $job = (new SendRewardCallback(1, $url))->withFakeQueueInteractions();
            $job->handle();
            $job->assertFailed();
        }

        Http::assertNothingSent();
    }

    public function test_dns_failures_are_retried_not_failed(): void
    {
        Http::fake();
        PublicUrl::$resolver = fn () => [];

        $job = (new SendRewardCallback(1, 'https://game.example.com/cb'))->withFakeQueueInteractions();
        try {
            $job->handle();
            $this->fail('An unresolved host must throw so the queue retries it.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('will retry', $e->getMessage());
        }
        $job->assertNotFailed();
        Http::assertNothingSent();
    }

    public function test_public_callbacks_are_sent_without_following_redirects(): void
    {
        Http::fake(['game.example.com/*' => Http::response('', 302, ['Location' => 'https://10.0.0.1/'])]);

        $job = (new SendRewardCallback(1, 'https://game.example.com/cb?x=1'))->withFakeQueueInteractions();
        try {
            $job->handle();
            $this->fail('A redirect is not a successful callback.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('HTTP 302', $e->getMessage());
        }

        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://game.example.com/cb?x=1');
    }
}
