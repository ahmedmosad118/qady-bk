<?php

declare(strict_types=1);

namespace App\Enums\Store;

enum StoreHomeSectionType: string
{
    case ProductCollection = 'product_collection';
    case PromoBanner = 'promo_banner';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
