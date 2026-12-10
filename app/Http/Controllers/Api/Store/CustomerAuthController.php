<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\CustomerChangePasswordRequest;
use App\Http\Requests\Store\CustomerLoginRequest;
use App\Http\Requests\Store\CustomerRegisterRequest;
use App\Http\Requests\Store\UpdateCustomerProfileRequest;
use App\Models\Contact;
use App\Services\Store\CustomerAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerAuthController extends Controller
{
    public function __construct(
        protected CustomerAuthService $customerAuthService,
    ) {}

    /**
     * Register a new website customer account in the contacts table.
     */
    public function register(CustomerRegisterRequest $request): JsonResponse
    {
        $result = $this->customerAuthService->register($request->validated());

        return response()->json([
            'success' => true,
            'message' => __('store.customer_registered'),
            'data' => $result,
        ], 201);
    }

    /**
     * Authenticate a website customer and return unused active coupons.
     */
    public function login(CustomerLoginRequest $request): JsonResponse
    {
        $result = $this->customerAuthService->login($request->validated());

        return response()->json([
            'success' => true,
            'message' => __('auth.login_success'),
            'data' => $result,
        ]);
    }

    /**
     * Return the authenticated customer profile, addresses, and available coupons.
     */
    public function me(Request $request): JsonResponse
    {
        /** @var Contact $contact */
        $contact = $request->user();

        return response()->json([
            'success' => true,
            'data' => $this->customerAuthService->profile($contact),
        ]);
    }

    /**
     * Update the authenticated customer's profile details.
     */
    public function updateProfile(UpdateCustomerProfileRequest $request): JsonResponse
    {
        /** @var Contact $contact */
        $contact = $request->user();

        return response()->json([
            'success' => true,
            'message' => __('auth.profile_updated'),
            'data' => $this->customerAuthService->updateProfile($contact, $request->validated()),
        ]);
    }

    /**
     * Change the authenticated customer's password.
     */
    public function changePassword(CustomerChangePasswordRequest $request): JsonResponse
    {
        /** @var Contact $contact */
        $contact = $request->user();
        $validated = $request->validated();

        return response()->json([
            'success' => true,
            'message' => __('auth.password_changed'),
            'data' => $this->customerAuthService->changePassword(
                $contact,
                (string) $validated['current_password'],
                (string) $validated['password'],
            ),
        ]);
    }

    /**
     * Revoke the current customer access token.
     */
    public function logout(Request $request): JsonResponse
    {
        /** @var Contact $contact */
        $contact = $request->user();
        $this->customerAuthService->logout($contact);

        return response()->json([
            'success' => true,
            'message' => __('auth.logged_out'),
        ]);
    }
}
