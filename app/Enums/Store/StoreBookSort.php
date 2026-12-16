<?php

declare(strict_types=1);

namespace App\Enums\Store;

enum StoreBookSort: string
{
    case MostDemanded = 'most_demanded';
    case Latest = 'latest';
    case Newest = 'newest';
    case Discounted = 'discounted';
    case PriceAsc = 'price-asc';
    case PriceDesc = 'price-desc';

    public static function fromQuery(?string $value): self
    {
        $normalized = strtolower(trim((string) $value));

        if ($normalized === '' || $normalized === 'featured') {
            return self::MostDemanded;
        }

        return self::tryFrom($normalized) ?? self::MostDemanded;
    }
}
