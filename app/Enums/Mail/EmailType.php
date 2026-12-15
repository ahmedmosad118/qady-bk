<?php

declare(strict_types=1);

namespace App\Enums\Mail;

enum EmailType: string
{
    case VerificationCode = 'verification_code';
    case PasswordReset = 'password_reset';
    case NewOrderNotification = 'new_order_notification';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
