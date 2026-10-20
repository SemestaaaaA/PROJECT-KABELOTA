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
        // Trust the HTTPS proxy in front of the app (Cloudflare Tunnel, VPS load balancer).
        $middleware->trustProxies(at: '*');
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
