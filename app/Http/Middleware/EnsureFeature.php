<?php

namespace App\Http\Middleware;

use App\Support\Package;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `feature:<key>`: routes of a feature outside the client's package do not exist (404), never a redirect. */
class EnsureFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless(Package::has($feature), 404);

        return $next($request);
    }
}
