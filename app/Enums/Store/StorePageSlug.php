<?php

declare(strict_types=1);

namespace App\Enums\Store;

enum StorePageSlug: string
{
    case TermsAndConditions = 'terms-and-conditions';
    case DeliveryPolicy = 'delivery-policy';
    case RefundPolicy = 'refund-policy';
    case AboutUs = 'about-us';
    case ContactUs = 'contact-us';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $slug): string => $slug->value,
            self::cases()
        );
    }
}
