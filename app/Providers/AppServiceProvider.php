<?php

namespace App\Providers;

use DateTimeInterface;
use Illuminate\Database\Connection;
use Illuminate\Database\PostgresConnection;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Support Supabase/PgBouncer transaction poolers (port 6543) where
        // PDO::ATTR_EMULATE_PREPARES is required without breaking PostgreSQL booleans.
        Connection::resolverFor('pgsql', function ($connection, $database, $prefix, $config) {
            if (empty($config['emulate_prepares'])) {
                return new PostgresConnection($connection, $database, $prefix, $config);
            }

            return new class($connection, $database, $prefix, $config) extends PostgresConnection
            {
                public function prepareBindings(array $bindings)
                {
                    $grammar = $this->getQueryGrammar();

                    foreach ($bindings as $key => $value) {
                        if ($value instanceof DateTimeInterface) {
                            $bindings[$key] = $value->format($grammar->getDateFormat());
                        } elseif (is_bool($value)) {
                            $bindings[$key] = $value ? 'true' : 'false';
                        }
                    }

                    return $bindings;
                }
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Vercel terminates TLS before forwarding the request to the PHP
        // function. Ensure generated asset URLs retain the public HTTPS scheme.
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }
    }
}
