<?php

namespace App\Http\Middleware;

use App\Services\CompanyBackup\CompanyRestoreService;
use App\Support\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While a company is being restored, its users get a 503 instead of
 * reading half-restored data or writing changes that would be lost.
 */
class BlockDuringCompanyRestore
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Tenancy::currentUser();

        if ($user && ! $user->isSuperAdmin() && CompanyRestoreService::isRestoring($user->company_id)) {
            $message = 'Your company workspace is being restored from a backup. Please try again in a few minutes.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 503, ['Retry-After' => '120']);
            }

            abort(503, $message);
        }

        return $next($request);
    }
}
