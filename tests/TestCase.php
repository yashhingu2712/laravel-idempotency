<?php

namespace Workflow\Idempotency\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Workflow\Idempotency\IdempotencyServiceProvider;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    protected function getPackageProviders($app)
    {
        return [
            IdempotencyServiceProvider::class,
        ];
    }

    public function getEnvironmentSetUp($app)
    {
        config()->set('database.default', 'testing');
        config()->set('idempotency.cache_driver', 'array');
        config()->set('idempotency.ttl', 60);
    }
}
