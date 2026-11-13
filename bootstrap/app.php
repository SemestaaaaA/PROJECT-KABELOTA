<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureCompany;
use App\Http\Middleware\EnsureFeature;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\MembersOnly;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['role' => EnsureRole::class, 'admin' => EnsureAdmin::class, 'feature' => EnsureFeature::class, 'members' => MembersOnly::class, 'company' => EnsureCompany::class]);
        // Trust the HTTPS proxy in front of the app (Cloudflare Tunnel, Railway, Hostinger) for the client IP and https, but
        // never for the host: X-Forwarded-Host from anyone could otherwise rewrite links and redirects (K-13).
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_AWS_ELB);
        // Outside local and tests, only APP_URL's host is served (Laravel skips this check in those environments).
        // Symfony does not anchor these patterns itself, so ^...$ keeps "kabelota.tech.evil.com" out.
        $middleware->trustHosts(at: fn () => array_map(fn (string $host) => '^'.preg_quote($host).'$', array_filter([parse_url((string) config('app.url'), PHP_URL_HOST)])), subdomains: false);
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
