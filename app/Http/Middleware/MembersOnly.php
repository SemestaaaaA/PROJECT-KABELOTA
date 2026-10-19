<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Detail pages for signed-in users only. Guests land on the list page ($index) with the login popup open;
 * the requested URL is remembered so logging in brings them back to it.
 */
class MembersOnly
{
    public function handle(Request $request, Closure $next, string $index, string $reason = 'Masuk untuk melihat detailnya.'): Response
    {
        if ($request->user()) {
            return $next($request);
        }

        return redirect()->guest(route($index))->with(['open_auth' => 'masuk', 'auth_reason' => $reason]);
    }
}
