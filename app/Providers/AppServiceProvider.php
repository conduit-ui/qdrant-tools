<?php

declare(strict_types=1);

namespace App\Providers;

use App\Integrations\Qdrant\QdrantConnector;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind('qdrant.local', function () {
            $config = config('qdrant.connections.local');

            return new QdrantConnector(
                host: $config['host'],
                port: $config['port'],
                apiKey: $config['api_key'] ?? null,
                secure: $config['secure'] ?? false,
            );
        });

        $this->app->bind('qdrant.remote', function () {
            $config = config('qdrant.connections.remote');

            return new QdrantConnector(
                host: $config['host'],
                port: $config['port'],
                apiKey: $config['api_key'] ?? null,
                secure: $config['secure'] ?? false,
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
