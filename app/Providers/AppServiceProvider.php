<?php

namespace App\Providers;

use App\Services\PostgresSchemaService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PostgresSchemaService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(PostgresSchemaService $schemaService): void
    {
        if (app()->environment('production')) {
            URL::forceScheme('https');
        }

        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) use ($schemaService): void {
            $schemaService->ensureSchema($event->connection);
        });

        RateLimiter::for('login', function (Request $request): Limit {
            $email = strtolower((string) $request->input('email', ''));

            return Limit::perMinute(10)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('register', function (Request $request): Limit {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('jwt-login', function (Request $request): Limit {
            return Limit::perMinute(20)->by($request->ip());
        });

        RateLimiter::for('whatsapp-actions', function (Request $request): Limit {
            return Limit::perMinute(15)->by(($request->user()?->id ?? 'guest').'|'.$request->ip());
        });

        RateLimiter::for('email-send', function (Request $request): Limit {
            return Limit::perMinute(20)->by(($request->user()?->id ?? 'guest').'|'.$request->ip());
        });

        RateLimiter::for('ai-requests', function (Request $request): Limit {
            return Limit::perMinute(30)->by(($request->user()?->id ?? 'guest').'|'.$request->ip());
        });
    }
}
