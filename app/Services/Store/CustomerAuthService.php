<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Enums\ContactType;
use App\Models\Contact;
use App\Services\CouponService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class CustomerAuthService
{
    public function __construct(
        protected CouponService $couponService,
    ) {}

    /**
     * Register a new website customer in the contacts table and issue a scoped Sanctum token.
     *
     * @param  array<string, mixed>  $data
     * @return array{customer: Contact, token: string, available_coupons: Collection}
     */
    public function register(array $data): array
    {
        $email = $this->normalizeEmail((string) $data['email']);
        $phone = $this->normalizePhone((string) $data['phone']);

        $contact = DB::transaction(function () use ($data, $email, $phone): Contact {
            return Contact::create([
                'type' => ContactType::INDIVIDUAL->value,
                'name' => trim((string) $data['name']),
                'email' => $email,
                'phone' => $phone,
                'password' => $data['password'],
                'is_customer' => true,
                'is_supplier' => false,
                'is_active' => true,
                'is_from_website' => true,
                'last_login_at' => now(),
            ]);
        });

        $token = $contact->createToken('customer-web', ['customer'], now()->addDays(30))->plainTextToken;

        return [
            'customer' => $contact,
            'token' => $token,
            'available_coupons' => $this->couponService->getAvailableForContact($contact->id),
        ];
    }

    /**
     * Authenticate an existing customer contact by email or phone and return unused active coupons.
     *
     * @param  array<string, mixed>  $credentials
     * @return array{customer: Contact, token: string, available_coupons: Collection}
     */
    public function login(array $credentials): array
    {
        $contact = $this->findByCredentials($credentials);

        if (! $contact || empty($contact->password) || ! Hash::check((string) $credentials['password'], $contact->password)) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        if (! $contact->is_active) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => __('auth.inactive'),
            ], 403));
        }

        // Prune excessively old tokens without invalidating active concurrent sessions.
        if ($contact->tokens()->where('name', 'customer-web')->count() > 10) {
            $contact->tokens()->where('name', 'customer-web')->oldest()->limit(5)->delete();
        }

        $contact->forceFill(['last_login_at' => now()])->save();

        $token = $contact->createToken('customer-web', ['customer'], now()->addDays(30))->plainTextToken;

        $contact->load([
            'addresses' => fn ($q) => $q->with('governorate:id,name,name_en,shipping_fee')->orderByDesc('is_default'),
        ]);

        return [
            'customer' => $contact,
            'token' => $token,
            'available_coupons' => $this->couponService->getAvailableForContact($contact->id),
        ];
    }

    /**
     * Return the customer's profile with addresses and currently available unused coupons.
     *
     * @return array{customer: Contact, available_coupons: Collection}
     */
    public function profile(Contact $contact): array
    {
        $contact->load([
            'addresses' => fn ($q) => $q->with('governorate:id,name,name_en,shipping_fee')->orderByDesc('is_default'),
        ]);

        return [
            'customer' => $contact,
            'available_coupons' => $this->couponService->getAvailableForContact($contact->id),
        ];
    }

    /**
     * Update the authenticated customer's profile details.
     *
     * @param  array<string, mixed>  $data
     * @return array{customer: Contact, available_coupons: Collection}
     */
    public function updateProfile(Contact $contact, array $data): array
    {
        $updated = DB::transaction(function () use ($contact, $data): Contact {
            $payload = [
                'name' => trim((string) ($data['name'] ?? $contact->name)),
            ];

            if (array_key_exists('email', $data)) {
                $payload['email'] = $data['email'] !== null ? $this->normalizeEmail((string) $data['email']) : null;
            }

            if (array_key_exists('phone', $data)) {
                $payload['phone'] = $data['phone'] !== null ? $this->normalizePhone((string) $data['phone']) : null;
            }

            if (! empty($data['password'])) {
                $payload['password'] = $data['password'];
            }

            $contact->update($payload);

            return $contact->fresh([
                'addresses' => fn ($q) => $q->with('governorate:id,name,name_en,shipping_fee')->orderByDesc('is_default'),
            ]);
        });

        return [
            'customer' => $updated,
            'available_coupons' => $this->couponService->getAvailableForContact($updated->id),
        ];
    }

    /**
     * Verify current password and update the customer's password.
     *
     * @return array{customer: Contact, available_coupons: Collection}
     */
    public function changePassword(Contact $contact, string $currentPassword, string $newPassword): array
    {
        if (empty($contact->password) || ! Hash::check($currentPassword, $contact->password)) {
            throw ValidationException::withMessages([
                'current_password' => [__('auth.password')],
            ]);
        }

        $updated = DB::transaction(function () use ($contact, $newPassword): Contact {
            $contact->update(['password' => $newPassword]);

            return $contact->fresh([
                'addresses' => fn ($q) => $q->with('governorate:id,name,name_en,shipping_fee')->orderByDesc('is_default'),
            ]);
        });

        return [
            'customer' => $updated,
            'available_coupons' => $this->couponService->getAvailableForContact($updated->id),
        ];
    }

    /**
     * Revoke the current Sanctum access token.
     */
    public function logout(Contact $contact): void
    {
        $contact->currentAccessToken()?->delete();
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function findByCredentials(array $credentials): ?Contact
    {
        $baseQuery = Contact::query()->where('is_customer', true);

        if (! empty($credentials['email'])) {
            return $baseQuery->where('email', $this->normalizeEmail((string) $credentials['email']))->first();
        }

        if (! empty($credentials['phone'])) {
            $phone = $this->normalizePhone((string) $credentials['phone']);

            return $baseQuery->where(function ($q) use ($phone): void {
                $q->where('phone', $phone)->orWhere('mobile', $phone);
            })->first();
        }

        return null;
    }

    private function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    private function normalizePhone(string $phone): string
    {
        $normalized = strtr(trim($phone), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);

        return preg_replace('/\s+/', '', $normalized) ?? $normalized;
    }
}
