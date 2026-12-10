<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Reject non-User principals and deactivated ERP users, revoking their token if inactive.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! ($user instanceof User)) {
            return response()->json([
                'success' => false,
                'message' => __('auth.unauthorized'),
            ], 403);
        }

        if ($user && ! $user->isActive()) {
            $token = $user->currentAccessToken();

            if ($token instanceof PersonalAccessToken) {
                $token->delete();
            }

            return response()->json([
                'success' => false,
                'message' => __('auth.inactive'),
                'code' => 'account_inactive',
            ], 401);
        }

        return $next($request);
    }
}
