<?php

namespace App\Http\Middleware;

use App\Services\CompanyMembership;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The company a person is working in must be one they still belong to
 * (an admin may have removed them meanwhile). If not, move them to another
 * of their companies — tenancy scopes then follow automatically.
 */
class EnsureActiveMembership
{
    public function __construct(protected CompanyMembership $memberships) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($user = $request->user()) {
            $this->memberships->ensureActiveCompany($user);
        }

        return $next($request);
    }
}
