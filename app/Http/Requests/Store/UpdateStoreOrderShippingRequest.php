<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStoreOrderShippingRequest extends FormRequest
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
            'shipping_company_id' => ['nullable', 'integer', Rule::exists('shipping_companies', 'id')],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'actual_shipping_cost' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
        ];
    }
}
