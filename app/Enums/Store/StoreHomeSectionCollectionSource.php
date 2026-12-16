<?php

declare(strict_types=1);

namespace App\Enums\Store;

enum StoreHomeSectionCollectionSource: string
{
    case Manual = 'manual';
    case MostDemanded = 'most_demanded';
    case Newest = 'newest';
    case Discounted = 'discounted';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
