<?php

namespace Tests;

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
    }
}
