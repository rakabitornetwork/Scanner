<?php

namespace Tests;

use App\Services\Scanner\Http\HostResolver;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Fakes\FakeHostResolver;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Sleep::fake();
        $this->app->instance(HostResolver::class, new FakeHostResolver);
        config(['scanner.lab_mode' => false, 'scanner.headless.binary' => null]);
    }
}
