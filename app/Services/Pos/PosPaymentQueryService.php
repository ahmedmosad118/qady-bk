<?php

declare(strict_types=1);

namespace App\Services\Pos;

use App\Models\PaymentSalesPayment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only query service for POS payment lines stored in payment_sales_payment.
 */
class PosPaymentQueryService
{
    /**
     * Paginate POS sale payment lines with server-side filtering and eager loading.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginatePayments(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $limit = min(100, max(1, $perPage));
        $search = trim((string) ($filters['search'] ?? ''));
        $normalizedSearch = $this->normalizeDigits($search);

        $paymentId = trim((string) ($filters['payment_id'] ?? ''));
        $normalizedPaymentId = ltrim($this->normalizeDigits($paymentId), '#');

        $invoiceNumber = trim((string) ($filters['invoice_number'] ?? ''));
        $normalizedInvoiceNumber = $this->normalizeDigits($invoiceNumber);

        return PaymentSalesPayment::query()
            ->with([
                'sale:id,invoice_number,customer_id,sold_at',
                'sale.customer:id,name,phone,mobile',
                'paymentMethod:id,name,type',
            ])
            ->when($search !== '', function (Builder $q) use ($search, $normalizedSearch): void {
                $q->where(function (Builder $sub) use ($search, $normalizedSearch): void {
                    $sub->where('reference', 'like', "%{$search}%")
                        ->orWhereHas('sale', function (Builder $saleQuery) use ($search, $normalizedSearch): void {
                            $saleQuery->where('invoice_number', 'like', "%{$search}%")
                                ->orWhereHas('customer', fn (Builder $customerQuery) => $customerQuery
                                    ->where('name', 'like', "%{$search}%")
                                    ->orWhere('phone', 'like', "%{$search}%")
                                    ->orWhere('mobile', 'like', "%{$search}%"));

                            if ($normalizedSearch !== $search) {
                                $saleQuery->orWhere('invoice_number', 'like', "%{$normalizedSearch}%");
                            }
                        });

                    $strippedId = ltrim($normalizedSearch, '#');
                    if ($strippedId !== '' && ctype_digit($strippedId)) {
                        $sub->orWhere('id', (int) $strippedId);
                    }
                });
            })
            ->when($normalizedPaymentId !== '', function (Builder $q) use ($normalizedPaymentId): void {
                if (ctype_digit($normalizedPaymentId)) {
                    $q->where('id', (int) $normalizedPaymentId);
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
            ->when($invoiceNumber !== '', function (Builder $q) use ($invoiceNumber, $normalizedInvoiceNumber): void {
                $q->whereHas('sale', function (Builder $saleQuery) use ($invoiceNumber, $normalizedInvoiceNumber): void {
                    $saleQuery->where('invoice_number', 'like', "%{$invoiceNumber}%");
                    if ($normalizedInvoiceNumber !== $invoiceNumber) {
                        $saleQuery->orWhere('invoice_number', 'like', "%{$normalizedInvoiceNumber}%");
                    }
                });
            })
            ->when($filters['customer_id'] ?? null, function (Builder $q, $customerId): void {
                $q->whereHas('sale', fn (Builder $saleQuery) => $saleQuery->where('customer_id', (int) $customerId));
            })
            ->when($filters['payment_method_id'] ?? null, fn (Builder $q, $methodId) => $q->where('payment_method_id', (int) $methodId))
            ->when($filters['date_from'] ?? null, fn (Builder $q, $from) => $q->whereDate('created_at', '>=', $from))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $to) => $q->whereDate('created_at', '<=', $to))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    private function normalizeDigits(string $value): string
    {
        return strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
    }
}
