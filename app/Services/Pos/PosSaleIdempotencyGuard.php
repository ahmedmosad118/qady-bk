<?php

declare(strict_types=1);

namespace App\Services\Pos;

use App\Models\PaymentSalesPayment;
use App\Models\PosSale;
use App\Models\PosSaleItem;
use App\Support\Decimal;
use Illuminate\Validation\ValidationException;

class PosSaleIdempotencyGuard
{
    public const PAYMENT_SCALE = 6;

    public function __construct(
        protected PosSaleCalculator $calculator,
    ) {}

    public function findByClientUuid(string $clientUuid): ?PosSale
    {
        return PosSale::query()
            ->where('client_uuid', $clientUuid)
            ->with(PosSaleService::SALE_RELATIONS)
            ->first();
    }

    /**
     * Ensure a retried client_uuid carries the same logical business payload as the persisted sale.
     *
     * @param  array<string, mixed>  $data
     */
    public function assertPayloadMatches(PosSale $existing, array $data): void
    {
        $incomingCustomerId = isset($data['customer_id']) && $data['customer_id'] !== '' ? (int) $data['customer_id'] : null;
        $existingCustomerId = $existing->customer_id !== null ? (int) $existing->customer_id : null;

        if (
            (int) $existing->shift_id !== (int) ($data['shift_id'] ?? 0)
            || $existingCustomerId !== $incomingCustomerId
            || trim((string) ($existing->notes ?? '')) !== trim((string) ($data['notes'] ?? ''))
            || ! $this->discountMatches(
                $existing->invoice_discount_type,
                $existing->invoice_discount_value,
                $existing->invoice_discount_amount,
                $data['invoice_discount_type'] ?? null,
                $data['invoice_discount_value'] ?? null
            )
            || ! $this->paymentsMatch($existing, $data)
        ) {
            $this->throwMismatch();
        }

        $incomingLines = $this->calculator->consolidateItems(is_array($data['items'] ?? null) ? $data['items'] : []);
        $existingItems = $existing->items->keyBy('product_id');

        if (count($incomingLines) !== $existingItems->count()) {
            $this->throwMismatch();
        }

        foreach ($incomingLines as $productId => $line) {
            /** @var PosSaleItem|null $existingItem */
            $existingItem = $existingItems->get($productId);
            if ($existingItem === null) {
                $this->throwMismatch();
            }

            $incomingQty = Decimal::fromNumeric($line['quantity'], Decimal::QUANTITY_SCALE);
            $existingQty = Decimal::fromNumeric($existingItem->quantity, Decimal::QUANTITY_SCALE);
            if (Decimal::comp($incomingQty, $existingQty, Decimal::QUANTITY_SCALE) !== 0) {
                $this->throwMismatch();
            }

            $rawUnitPrice = $line['unit_price'] ?? null;
            if ($rawUnitPrice !== null && $rawUnitPrice !== '') {
                $parsedPrice = Decimal::parse($rawUnitPrice);
                if ($parsedPrice === null) {
                    $this->throwMismatch();
                }
                $incomingPrice = Decimal::round($parsedPrice, Decimal::MONEY_SCALE);
                $existingPrice = Decimal::fromNumeric($existingItem->unit_price, Decimal::MONEY_SCALE);
                if (Decimal::comp($incomingPrice, $existingPrice, Decimal::MONEY_SCALE) !== 0) {
                    $this->throwMismatch();
                }
            } else {
                $existingPrice = Decimal::fromNumeric($existingItem->unit_price, Decimal::MONEY_SCALE);
                $existingOrigPrice = Decimal::fromNumeric($existingItem->original_unit_price, Decimal::MONEY_SCALE);
                if (Decimal::comp($existingPrice, $existingOrigPrice, Decimal::MONEY_SCALE) !== 0) {
                    $this->throwMismatch();
                }
            }

            if (! $this->discountMatches(
                $existingItem->discount_type,
                $existingItem->discount_value,
                $existingItem->discount_amount,
                $line['discount_type'] ?? null,
                $line['discount_value'] ?? null
            )) {
                $this->throwMismatch();
            }
        }
    }

    protected function discountMatches(
        ?string $existingType,
        mixed $existingValue,
        mixed $existingAmount,
        mixed $rawIncomingType,
        mixed $rawIncomingValue
    ): bool {
        $incomingVal = Decimal::parse($rawIncomingValue);
        $incomingHasDiscount = $incomingVal !== null && Decimal::isPositive($incomingVal, Decimal::MONEY_SCALE);
        $existingHasDiscount = Decimal::isPositive(Decimal::fromNumeric($existingAmount ?? 0, Decimal::MONEY_SCALE), Decimal::MONEY_SCALE);

        if (! $incomingHasDiscount && ! $existingHasDiscount) {
            return true;
        }

        if ($incomingHasDiscount !== $existingHasDiscount) {
            return false;
        }

        $incomingType = is_string($rawIncomingType) && trim($rawIncomingType) !== '' ? trim($rawIncomingType) : null;
        if ($existingType !== $incomingType) {
            return false;
        }

        $roundedIncoming = Decimal::round((string) $incomingVal, Decimal::MONEY_SCALE);
        $roundedExisting = Decimal::fromNumeric($existingValue ?? 0, Decimal::MONEY_SCALE);

        return Decimal::comp($roundedIncoming, $roundedExisting, Decimal::MONEY_SCALE) === 0;
    }

    /**
     * Compare normalized incoming payment lines (or legacy single payment_method_id) against persisted payments.
     *
     * @param  array<string, mixed>  $data
     */
    protected function paymentsMatch(PosSale $existing, array $data): bool
    {
        $existingPayments = $existing->payments;

        if (is_array($data['payments'] ?? null) && $data['payments'] !== []) {
            $incomingRaw = $data['payments'];
        } elseif (! empty($data['payment_method_id'])) {
            $incomingRaw = [[
                'payment_method_id' => (int) $data['payment_method_id'],
                'amount' => $existing->grand_total,
                'tendered_amount' => $existing->grand_total,
                'change_amount' => '0.000000',
                'reference' => null,
            ]];
        } else {
            return false;
        }

        if (count($incomingRaw) !== $existingPayments->count()) {
            return false;
        }

        $normalizeRow = static function (int $methodId, string $amount, string $tendered, string $change, ?string $ref): string {
            return implode('|', [
                $methodId,
                Decimal::fromNumeric($amount, self::PAYMENT_SCALE),
                Decimal::fromNumeric($tendered, self::PAYMENT_SCALE),
                Decimal::fromNumeric($change, self::PAYMENT_SCALE),
                trim((string) ($ref ?? '')),
            ]);
        };

        $incomingNormalized = [];
        foreach ($incomingRaw as $raw) {
            if (! is_array($raw)) {
                return false;
            }
            $methodId = (int) ($raw['payment_method_id'] ?? 0);
            $parsedAmt = Decimal::parse($raw['amount'] ?? null);
            if ($methodId <= 0 || $parsedAmt === null) {
                return false;
            }
            $amt = Decimal::round($parsedAmt, self::PAYMENT_SCALE);
            $parsedTendered = isset($raw['tendered_amount']) && $raw['tendered_amount'] !== ''
                ? Decimal::parse($raw['tendered_amount'])
                : $amt;
            if ($parsedTendered === null) {
                return false;
            }
            $tendered = Decimal::round($parsedTendered, self::PAYMENT_SCALE);

            $parsedChange = isset($raw['change_amount']) && $raw['change_amount'] !== ''
                ? Decimal::parse($raw['change_amount'])
                : Decimal::max('0.000000', Decimal::sub($tendered, $amt, self::PAYMENT_SCALE), self::PAYMENT_SCALE);
            if ($parsedChange === null) {
                return false;
            }
            $change = Decimal::round($parsedChange, self::PAYMENT_SCALE);

            $incomingNormalized[] = $normalizeRow($methodId, $amt, $tendered, $change, $raw['reference'] ?? null);
        }

        $existingNormalized = $existingPayments
            ->map(static fn (PaymentSalesPayment $p): string => $normalizeRow(
                (int) $p->payment_method_id,
                (string) $p->amount,
                (string) $p->tendered_amount,
                (string) $p->change_amount,
                $p->reference
            ))
            ->all();

        sort($incomingNormalized);
        sort($existingNormalized);

        return $incomingNormalized === $existingNormalized;
    }

    protected function throwMismatch(): never
    {
        throw ValidationException::withMessages([
            'client_uuid' => [__('pos.errors.idempotency_payload_mismatch')],
        ]);
    }
}
