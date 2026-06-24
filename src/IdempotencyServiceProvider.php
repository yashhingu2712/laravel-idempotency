<?php

declare(strict_types=1);

namespace Workflow\Idempotency;

use Illuminate\Support\ServiceProvider;
use Illuminate\Routing\Router;
use Workflow\Idempotency\Http\Middleware\IdempotencyMiddleware;

class IdempotencyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../config/idempotency.php', 'idempotency'
        );
    }

    /**
     * Bootstrap any package services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/idempotency.php' => config_path('idempotency.php'),
            ], 'idempotency-config');
        }

        /** @var Router $router */
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('idempotency', IdempotencyMiddleware::class);
    }
}
