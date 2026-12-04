<?php

namespace Lab\SqlsrvConnector;

use Illuminate\Support\ServiceProvider;

class SqlsrvConnectorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/sqlsrv-connector.php', 'sqlsrv-connector');
        $this->app->bind(Connector::class, fn () => new Connector());
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/sqlsrv-connector.php' => config_path('sqlsrv-connector.php')], 'sqlsrv-connector-config');

        if (config('sqlsrv-connector.query_log.enabled')) {
            QueryLog::register();
        }

        if (config('sqlsrv-connector.slow_log.enabled')) {
            SlowQueryStore::register();
        }
    }
}
