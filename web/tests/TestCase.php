<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // PB-25: no test ever reaches a real risk service (CI doesn't run Flask). A test that
        // needs a score fakes it with Http::fake(); anywhere else the call fails like a service
        // that is down, and the score stays pending.
        Http::preventStrayRequests();
    }
}
