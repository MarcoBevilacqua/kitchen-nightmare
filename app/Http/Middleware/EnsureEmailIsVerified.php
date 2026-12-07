<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Replaces the framework `verified` middleware: always answers with JSON, never a redirect.
 */
class EnsureEmailIsVerified
{
    /**
     * @param  Closure(Request): SymfonyResponse  $next
     */
    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        $user = $request->user();

        if ($user === null || $user->email_verified_at === null) {
            return response()->json([
                'message' => __('auth.unverified'),
                'code' => 'email_unverified',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
