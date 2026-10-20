<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `company`: the account acts for a company (owner, or team member with company_members). `company:owner`: only
 * the owner (company profile, credits, team). Members get 403; run after role:perusahaan.
 */
class EnsureCompany
{
    public function handle(Request $request, Closure $next, ?string $level = null): Response
    {
        $user = $request->user();
        abort_unless($user?->currentCompany(), 403, 'Akun ini belum terhubung ke perusahaan.');
        abort_if($level === 'owner' && ! $user->isCompanyOwner(), 403, 'Halaman ini hanya untuk pemilik akun perusahaan.');

        return $next($request);
    }
}
