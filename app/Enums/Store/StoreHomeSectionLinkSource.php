<?php

declare(strict_types=1);

namespace App\Enums\Store;

enum StoreHomeSectionLinkSource: string
{
    case Category = 'category';
    case Catalog = 'catalog';
    case CustomUrl = 'custom_url';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
