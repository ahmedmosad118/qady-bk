<?php

declare(strict_types=1);

namespace App\Enums;

enum PurchaseInvoicePaymentStatus: string
{
    case PAID = 'paid';
    case PARTIALLY_PAID = 'partially_paid';
    case UNPAID = 'unpaid';

    /**
     * Get array of all string values.
     *
     * @return array<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Human-readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::PAID => 'Fully Paid',
            self::PARTIALLY_PAID => 'Partially Paid',
            self::UNPAID => 'Unpaid',
        };
    }
}
