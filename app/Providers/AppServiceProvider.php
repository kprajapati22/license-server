<?php

namespace App\Providers;

use App\Services\ErrorAlerter;
use App\Services\HealthCheck;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Behind Cloudflare: take the visitor's IP from X-Forwarded-For, but
        // only from Cloudflare's addresses (config/license.php).
        TrustProxies::at(config('license.trusted_proxies'));
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        // Errors in the log are emailed to ALERT_EMAIL (config/license.php).
        Event::listen(MessageLogged::class, [ErrorAlerter::class, 'handle']);

        // /up (for the uptime monitor) also fails when the database or the
        // release storage is down, not only when PHP is.
        Event::listen(DiagnosingHealth::class, fn () => app(HealthCheck::class)->run());
    }
}
