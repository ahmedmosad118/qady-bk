<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Enums\Store\ShippingDeductionReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreShippingRemittanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'shipping_company_id' => ['required', 'integer', Rule::exists('shipping_companies', 'id')],
            'payment_method_id' => ['required', 'integer', Rule::exists('payment_methods', 'id')],
            'remittance_date' => ['required', 'date'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.store_order_id' => ['required', 'integer', 'distinct', Rule::exists('store_orders', 'id')],
            'items.*.received_amount' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'items.*.deducted_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'items.*.flag_reconciliation' => ['sometimes', 'boolean'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
            'deductions' => ['sometimes', 'array'],
            'deductions.*.store_order_id' => ['nullable', 'integer', Rule::exists('store_orders', 'id')],
            'deductions.*.reason' => ['required', 'string', Rule::in(ShippingDeductionReason::values())],
            'deductions.*.amount' => ['required', 'numeric', 'gt:0', 'max:9999999.99'],
            'deductions.*.expense_account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')],
            'deductions.*.description' => ['nullable', 'string', 'max:500'],
            'deductions.*.is_approved' => ['sometimes', 'boolean'],
        ];
    }
}
