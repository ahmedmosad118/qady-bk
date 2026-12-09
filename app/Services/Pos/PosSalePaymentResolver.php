<?php

declare(strict_types=1);

namespace App\Services\Pos;

use App\Models\PaymentMethod;
use App\Support\Decimal;
use Illuminate\Validation\ValidationException;

class PosSalePaymentResolver
{
    public const PAYMENT_SCALE = 6;

    /**
     * Validate and normalize one or multiple payment allocations against the sale grand total.
     *
     * @param  array<string, mixed>  $data
     * @return array{
     *     payments: list<array<string, mixed>>,
     *     primary_payment_method: PaymentMethod,
     *     cash_allocated_total: string
     * }
     */
    public function resolveAndValidate(array $data, string $grandTotal): array
    {
        $rawPayments = $data['payments'] ?? null;
        $isLegacyFallback = ! is_array($rawPayments) || $rawPayments === [];
        $errorKey = $isLegacyFallback ? 'payment_method_id' : 'payments';

        if ($isLegacyFallback) {
            $fallbackMethodId = (int) ($data['payment_method_id'] ?? 0);
            if ($fallbackMethodId <= 0) {
                throw ValidationException::withMessages([
                    $errorKey => [__('pos.errors.payments_required')],
                ]);
            }

            $rawPayments = [[
                'payment_method_id' => $fallbackMethodId,
                'amount' => $grandTotal,
                'tendered_amount' => $grandTotal,
                'change_amount' => '0.000000',
                'reference' => null,
            ]];
        }

        $methodIds = array_values(array_unique(array_map(
            static fn (mixed $p): int => is_array($p) ? (int) ($p['payment_method_id'] ?? 0) : 0,
            $rawPayments
        )));

        $methods = PaymentMethod::query()
            ->whereIn('id', $methodIds)
            ->get()
            ->keyBy('id');

        $normalizedPayments = [];
        $totalAllocated = Decimal::fromNumeric(0, self::PAYMENT_SCALE);
        $cashAllocatedTotal = Decimal::fromNumeric(0, self::PAYMENT_SCALE);
        $primaryMethod = null;

        foreach ($rawPayments as $raw) {
            if (! is_array($raw)) {
                throw ValidationException::withMessages([
                    'payments' => [__('pos.errors.payments_required')],
                ]);
            }

            $methodId = (int) ($raw['payment_method_id'] ?? 0);
            /** @var PaymentMethod|null $method */
            $method = $methods->get($methodId);

            if ($method === null) {
                throw ValidationException::withMessages([
                    $errorKey => [__('pos.errors.payment_method_not_found')],
                ]);
            }

            if (! $method->is_active) {
                throw ValidationException::withMessages([
                    $errorKey => [__('pos.errors.payment_method_inactive')],
                ]);
            }

            $primaryMethod ??= $method;

            $parsedAmount = Decimal::parse($raw['amount'] ?? null);
            $amount = $parsedAmount !== null ? Decimal::round($parsedAmount, self::PAYMENT_SCALE) : null;
            if ($amount === null || ! Decimal::isPositive($amount, self::PAYMENT_SCALE)) {
                throw ValidationException::withMessages([
                    'payments' => [__('pos.errors.invalid_payment_amount')],
                ]);
            }

            $rawTendered = $raw['tendered_amount'] ?? null;
            if ($rawTendered === null || $rawTendered === '') {
                $tendered = $amount;
            } else {
                $parsedTendered = Decimal::parse($rawTendered);
                if ($parsedTendered === null || Decimal::isNegative($parsedTendered, self::PAYMENT_SCALE)) {
                    throw ValidationException::withMessages([
                        'payments' => [__('pos.errors.invalid_tendered_amount')],
                    ]);
                }
                $tendered = Decimal::round($parsedTendered, self::PAYMENT_SCALE);
            }

            $rawChange = $raw['change_amount'] ?? null;
            if ($method->isCash()) {
                if (Decimal::comp($tendered, $amount, self::PAYMENT_SCALE) < 0) {
                    throw ValidationException::withMessages([
                        'payments' => [__('pos.errors.cash_tendered_less_than_amount')],
                    ]);
                }

                $expectedChange = Decimal::sub($tendered, $amount, self::PAYMENT_SCALE);
                if ($rawChange !== null && $rawChange !== '') {
                    $parsedChange = Decimal::parse($rawChange);
                    if ($parsedChange === null || Decimal::comp(Decimal::round($parsedChange, self::PAYMENT_SCALE), $expectedChange, self::PAYMENT_SCALE) !== 0) {
                        throw ValidationException::withMessages([
                            'payments' => [__('pos.errors.invalid_change_amount')],
                        ]);
                    }
                }

                $change = $expectedChange;
                $cashAllocatedTotal = Decimal::add($cashAllocatedTotal, $amount, self::PAYMENT_SCALE);
            } else {
                if (Decimal::comp($tendered, $amount, self::PAYMENT_SCALE) !== 0) {
                    throw ValidationException::withMessages([
                        'payments' => [__('pos.errors.non_cash_tendered_mismatch')],
                    ]);
                }

                if ($rawChange !== null && $rawChange !== '') {
                    $parsedChange = Decimal::parse($rawChange);
                    if ($parsedChange === null || Decimal::comp(Decimal::round($parsedChange, self::PAYMENT_SCALE), '0.000000', self::PAYMENT_SCALE) !== 0) {
                        throw ValidationException::withMessages([
                            'payments' => [__('pos.errors.non_cash_tendered_mismatch')],
                        ]);
                    }
                }

                $change = '0.000000';
            }

            $totalAllocated = Decimal::add($totalAllocated, $amount, self::PAYMENT_SCALE);

            $ref = isset($raw['reference']) ? trim((string) $raw['reference']) : null;
            $normalizedPayments[] = [
                'payment_method_id' => $method->id,
                'amount' => $amount,
                'tendered_amount' => $tendered,
                'change_amount' => $change,
                'reference' => $ref !== '' ? $ref : null,
            ];
        }

        $expectedTotal = Decimal::fromNumeric($grandTotal, self::PAYMENT_SCALE);
        $diff = Decimal::comp($totalAllocated, $expectedTotal, self::PAYMENT_SCALE);
        if ($diff < 0) {
            throw ValidationException::withMessages([
                'payments' => [__('pos.errors.payment_total_underpaid', [
                    'paid' => Decimal::round($totalAllocated, Decimal::MONEY_SCALE),
                    'total' => Decimal::round($expectedTotal, Decimal::MONEY_SCALE),
                ])],
            ]);
        }
        if ($diff > 0) {
            throw ValidationException::withMessages([
                'payments' => [__('pos.errors.payment_total_overpaid', [
                    'paid' => Decimal::round($totalAllocated, Decimal::MONEY_SCALE),
                    'total' => Decimal::round($expectedTotal, Decimal::MONEY_SCALE),
                ])],
            ]);
        }

        return [
            'payments' => $normalizedPayments,
            'primary_payment_method' => $primaryMethod,
            'cash_allocated_total' => $cashAllocatedTotal,
        ];
    }
}
