<?php

declare(strict_types=1);

namespace App\Enums\Store;

enum ShippingCollectionStatus: string
{
    case NotApplicable = 'not_applicable';
    case PendingCollection = 'pending_collection';
    case PartiallyRemitted = 'partially_remitted';
    case FullyRemitted = 'fully_remitted';
    case ReconciliationRequired = 'reconciliation_required';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function isEligibleForRemittance(): bool
    {
        return in_array($this, [
            self::PendingCollection,
            self::PartiallyRemitted,
            self::ReconciliationRequired,
        ], true);
    }
}
