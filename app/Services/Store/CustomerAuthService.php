<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Enums\ContactType;
use App\Enums\Mail\EmailLogStatus;
use App\Enums\Mail\EmailType;
use App\Models\Contact;
use App\Models\EmailVerificationCode;
use App\Services\CouponService;
use App\Services\Mail\EmailDeliveryService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class CustomerAuthService
{
    private const VERIFICATION_CODE_TTL_MINUTES = 30;

    public function __construct(
        protected CouponService $couponService,
        protected EmailDeliveryService $emailDeliveryService,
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
        $emailVerification = $this->scheduleVerificationCode($contact, isResend: false);

        return [
            'customer' => $contact,
            'token' => $token,
            'available_coupons' => $this->couponService->getAvailableForContact($contact->id),
            'email_verification' => $emailVerification,
        ];
    }

    /**
     * Verify a customer's email address using their active 6-digit verification code.
     */
    public function verifyEmail(Contact $contact, string $code): Contact
    {
        if ($contact->email_verified_at !== null) {
            return $contact;
        }

        $trimmed = trim($code);
        /** @var EmailVerificationCode|null $codeRecord */
        $codeRecord = EmailVerificationCode::query()
            ->where('contact_id', $contact->id)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if (! $codeRecord || ! Hash::check($trimmed, $codeRecord->code_hash)) {
            throw ValidationException::withMessages([
                'code' => [(string) __('auth.verification_code_invalid')],
            ]);
        }

        return DB::transaction(function () use ($contact, $codeRecord): Contact {
            $codeRecord->update(['consumed_at' => now()]);
            $contact->update(['email_verified_at' => now()]);

            return $contact->fresh();
        });
    }

    /**
     * Resend the customer's verification code safely with rate limiting, without invalidating an active valid code.
     *
     * @return array<string, mixed>
     */
    public function resendVerificationCode(Contact $contact): array
    {
        if ($contact->email_verified_at !== null) {
            return [
                'already_verified' => true,
                'sent' => false,
                'status' => 'already_verified',
                'needs_resend' => false,
                'message' => __('auth.email_already_verified'),
            ];
        }

        $rateKey = "customer-verify-resend:{$contact->id}";
        if (RateLimiter::tooManyAttempts($rateKey, 1)) {
            $seconds = RateLimiter::availableIn($rateKey);
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => __('auth.verification_resend_throttled', ['seconds' => $seconds]),
            ], 429));
        }

        RateLimiter::hit($rateKey, 60);

        return $this->scheduleVerificationCode($contact, isResend: true);
    }

    /**
     * Create or reuse an active verification code and schedule delivery non-blockingly.
     *
     * @return array{sent: bool, status: string, needs_resend: bool, email_log_id: ?int, message: string}
     */
    private function scheduleVerificationCode(Contact $contact, bool $isResend): array
    {
        if (empty($contact->email)) {
            return [
                'sent' => false,
                'status' => 'skipped',
                'needs_resend' => false,
                'email_log_id' => null,
                'message' => __('auth.verification_email_missing'),
            ];
        }

        try {
            /** @var EmailVerificationCode|null $activeCode */
            $activeCode = EmailVerificationCode::query()
                ->where('contact_id', $contact->id)
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->latest('id')
                ->first();

            if (! $activeCode) {
                $plainCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $activeCode = EmailVerificationCode::query()->create([
                    'contact_id' => $contact->id,
                    'code_hash' => Hash::make($plainCode),
                    'encrypted_code' => Crypt::encryptString($plainCode),
                    'expires_at' => now()->addMinutes(self::VERIFICATION_CODE_TTL_MINUTES),
                ]);
            }

            $idempotencyKey = $isResend
                ? "verify_code:{$activeCode->id}:resend:".now()->format('YmdHis')
                : "verify_code:{$activeCode->id}";

            $emailLog = $this->emailDeliveryService->schedule(
                type: EmailType::VerificationCode,
                recipientEmail: $contact->email,
                subject: 'رمز التحقق من البريد الإلكتروني - مكتبة دار القاضي',
                payload: [
                    'verification_code_id' => $activeCode->id,
                    'customer_name' => $contact->name,
                    'expires_in_minutes' => self::VERIFICATION_CODE_TTL_MINUTES,
                ],
                idempotencyKey: $idempotencyKey,
                source: $contact,
            );

            $sent = $emailLog?->status === EmailLogStatus::Sent;
            $failed = $emailLog === null || $emailLog->status === EmailLogStatus::Failed;

            return [
                'sent' => $sent,
                'status' => $emailLog?->status?->value ?? EmailLogStatus::Failed->value,
                'needs_resend' => $failed,
                'email_log_id' => $emailLog?->id,
                'message' => $failed
                    ? __('auth.verification_send_deferred')
                    : __('auth.verification_code_scheduled'),
            ];
        } catch (\Throwable) {
            return [
                'sent' => false,
                'status' => EmailLogStatus::Failed->value,
                'needs_resend' => true,
                'email_log_id' => null,
                'message' => __('auth.verification_send_deferred'),
            ];
        }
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
