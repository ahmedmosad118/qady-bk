<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Enums\Mail\EmailType;
use App\Models\Contact;
use App\Services\Mail\EmailDeliveryService;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

class CustomerPasswordResetService
{
    public function __construct(
        private readonly EmailDeliveryService $emailDeliveryService,
    ) {}

    /**
     * Request a password reset email without ever revealing account existence
     * and without ever failing when SMTP or queue is unavailable.
     *
     * @return array{message: string}
     */
    public function requestReset(string $email): array
    {
        $normalized = strtolower(trim($email));

        /** @var Contact|null $contact */
        $contact = Contact::query()
            ->where('is_customer', true)
            ->where('is_active', true)
            ->where('email', $normalized)
            ->first();

        if ($contact && ! empty($contact->email)) {
            $rateKey = "customer-pwd-reset-send:{$contact->id}";
            if (! RateLimiter::tooManyAttempts($rateKey, 3)) {
                RateLimiter::hit($rateKey, 300);

                try {
                    $token = Password::broker('customers')->createToken($contact);

                    $this->emailDeliveryService->schedule(
                        type: EmailType::PasswordReset,
                        recipientEmail: $contact->email,
                        subject: 'استعادة كلمة المرور - مكتبة دار القاضي',
                        payload: [
                            'customer_name' => $contact->name,
                            'token' => $token,
                        ],
                        idempotencyKey: 'pwd_reset:'.$contact->id.':'.hash('sha256', $token),
                        source: $contact,
                    );
                } catch (Throwable) {
                    // Non-blocking side effect: never expose transport/broker errors or email existence.
                }
            }
        }

        return [
            'message' => (string) __('auth.password_reset_link_sent'),
        ];
    }

    /**
     * Validate reset token and update customer password using Laravel's secure password broker.
     *
     * @param  array<string, mixed>  $data
     */
    public function resetPassword(array $data): void
    {
        $credentials = [
            'email' => strtolower(trim((string) $data['email'])),
            'token' => (string) $data['token'],
            'password' => (string) $data['password'],
            'password_confirmation' => (string) ($data['password_confirmation'] ?? $data['password']),
        ];

        $status = Password::broker('customers')->reset(
            $credentials,
            static function (Contact $contact, string $password): void {
                $contact->forceFill(['password' => $password])->save();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [(string) __($status)],
            ]);
        }
    }
}
