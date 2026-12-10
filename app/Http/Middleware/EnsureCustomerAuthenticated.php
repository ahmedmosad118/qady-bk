<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Contact;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureCustomerAuthenticated
{
    /**
     * Ensure the authenticated Sanctum principal is an active customer Contact with customer token ability.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $contact = $request->user();

        if (! ($contact instanceof Contact) || ! $contact->is_customer || ! $contact->tokenCan('customer')) {
            return response()->json([
                'success' => false,
                'message' => __('auth.unauthorized'),
            ], 401);
        }

        if (! $contact->is_active) {
            $token = $contact->currentAccessToken();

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
