<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SetTenantContext;
use App\Support\Routing\PortalRoutes;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function (): void {
            PortalRoutes::customer(base_path('routes/customer.php'));
            PortalRoutes::tenant(base_path('routes/tenant.php'));
            PortalRoutes::admin(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(
            at: ['127.0.0.1', '::1'],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        $middleware->trustHosts(
            at: static function (): array {
                $hosts = [];
                $appHost = parse_url((string) config('app.url', ''), PHP_URL_HOST);

                if (is_string($appHost) && $appHost !== '') {
                    $hosts[] = '^'.preg_quote($appHost, '/').'$';
                }

                $extra = trim((string) config('app.trusted_hosts', ''));

                if ($extra !== '') {
                    foreach (array_filter(array_map('trim', explode(',', $extra))) as $host) {
                        $hosts[] = '^'.preg_quote($host, '/').'$';
                    }
                }

                return $hosts;
            },
            subdomains: false,
        );

        $middleware->web(append: [
            AddSecurityHeaders::class,
        ]);

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'role' => EnsureUserHasRole::class,
            'tenant' => SetTenantContext::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
