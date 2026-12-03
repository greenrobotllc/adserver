<?php

namespace Tests;

use App\Support\PublicUrl;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Views use @vite; tests must not depend on a built manifest.
        $this->withoutVite();

        // No test may reach a real network; fake what you call.
        Http::preventStrayRequests();

        // No real DNS from tests: hosts containing "internal" resolve to a private
        // address, everything else to a public documentation-free address.
        PublicUrl::$resolver = fn (string $host) => str_contains($host, 'internal') ? ['10.0.0.5'] : ['93.184.215.14'];
    }

    protected function tearDown(): void
    {
        PublicUrl::$resolver = null;
        parent::tearDown();
    }
}
